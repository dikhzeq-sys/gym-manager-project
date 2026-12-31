<?php

namespace App\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class LahzaGateway implements Gateway
{
    public function configured(): bool
    {
        return preg_match('/\Ask_test_[a-zA-Z0-9_-]+\z/', (string) config('services.lahza.test_key')) === 1;
    }

    public function checkout(string $reference, int $amount, string $currency, string $email): string
    {
        if ($currency !== 'ILS') {
            throw new GatewayUnavailable;
        }
        $data = [
            'reference' => $reference,
            'amount' => (string) $amount,
            'currency' => $currency,
            'email' => $email,
            'channels' => ['card'],
        ];
        if ($callback = config('services.lahza.callback_url')) {
            $data['callback_url'] = $callback;
        }
        try {
            $response = $this->client()->post('transaction/initialize', $data);
        } catch (ConnectionException) {
            throw new GatewayUnavailable;
        }
        $url = $response->json('data.authorization_url');
        if (! $response->successful() || $response->json('status') !== true
            || $response->json('data.reference') !== $reference
            || ! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'checkout.lahza.io'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PORT) !== null) {
            throw new GatewayUnavailable;
        }

        return $url;
    }

    public function verify(Request $request): PaymentConfirmation|false|null
    {
        $signature = $request->header('X-Lahza-Signature');
        $body = $request->getContent();
        if (! $this->configured() || ! is_string($signature)
            || ! hash_equals(hash_hmac('sha256', $body, config('services.lahza.test_key')), $signature)) {
            return null;
        }

        $event = json_decode($body, true);
        if (! is_string($event['event'] ?? null)) {
            return null;
        }
        if ($event['event'] !== 'charge.success') {
            return false;
        }
        $reference = $event['data']['reference'] ?? null;
        if (! is_string($reference) || ! Str::isUuid($reference)) {
            return false;
        }

        $confirmed = $this->reconcile($reference);
        if ($confirmed !== null && $confirmed->status !== 'succeeded') {
            throw new GatewayUnavailable;
        }

        return $confirmed;
    }

    public function reconcile(string $reference): ?PaymentConfirmation
    {
        try {
            $response = $this->client()->get('transaction/verify/'.rawurlencode($reference));
        } catch (ConnectionException) {
            throw new GatewayUnavailable;
        }
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful() || $response->json('status') !== true) {
            throw new GatewayUnavailable;
        }
        $data = $response->json('data');
        if (($data['domain'] ?? null) !== 'test' || ($data['reference'] ?? null) !== $reference
            || ($data['currency'] ?? null) !== 'ILS' || ! is_int($data['amount'] ?? null)) {
            return null;
        }

        $status = match ($data['status'] ?? null) {
            'success' => 'succeeded',
            'failed', 'abandoned' => 'failed',
            default => 'pending',
        };

        return new PaymentConfirmation('lahza', $reference.':'.$status, $reference, $data['amount'], 'ILS', $status);
    }

    private function client(): PendingRequest
    {
        if (! $this->configured()) {
            throw new GatewayUnavailable;
        }

        return Http::baseUrl('https://api.lahza.io')->withToken(config('services.lahza.test_key'))
            ->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8);
    }
}
