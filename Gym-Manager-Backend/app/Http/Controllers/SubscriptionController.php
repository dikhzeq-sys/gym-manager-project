<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Payments\Gateway;
use App\Payments\GatewayUnavailable;
use App\Payments\LahzaGateway;
use App\Payments\PaymentConfirmation;
use App\Support\Audit;
use App\Support\ClubAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionController
{
    public function order(Request $request): JsonResponse
    {
        ClubAccess::member($request->user());
        $data = $request->validate(['plan_id' => ['required', 'integer', 'exists:plans,id']]);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 1 && strlen($key) <= 100, 422, 'معرّف الطلب مطلوب لتجنّب التكرار.');
        $requestKey = hash('sha256', $key);
        $subscription = DB::transaction(function () use ($request, $data, $requestKey): Subscription {
            User::lockForUpdate()->findOrFail($request->user()->id);
            $previous = Subscription::where('user_id', $request->user()->id)->where('request_key', $requestKey)->first();
            if ($previous) {
                abort_unless($previous->plan_id === (int) $data['plan_id'], 409);

                return $previous;
            }

            $clubId = Plan::whereKey($data['plan_id'])->value('club_id');
            $club = Club::lockForUpdate()->findOrFail($clubId);
            $plan = Plan::lockForUpdate()->findOrFail($data['plan_id']);
            abort_unless($club->status === 'approved' && $plan->published, 409, 'الباقة غير متاحة للطلبات الجديدة.');

            return Subscription::create([
                'user_id' => $request->user()->id, 'club_id' => $club->id, 'plan_id' => $plan->id,
                'plan_name' => $plan->name, 'amount_minor' => $plan->amount_minor, 'currency' => $plan->currency,
                'duration_days' => $plan->duration_days, 'request_key' => $requestKey,
            ]);
        }, 3);

        return response()->json(['data' => $subscription], $subscription->wasRecentlyCreated ? 201 : 200);
    }

    public function checkout(Request $request, Subscription $subscription): JsonResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);
        $gateway = $this->gateway();
        $payment = DB::transaction(function () use ($subscription): Payment {
            $locked = Subscription::lockForUpdate()->findOrFail($subscription->id);
            abort_if($locked->starts_at !== null, 409);
            $existing = $locked->payments()->where('status', 'pending')->first();

            return $existing ?? $locked->payments()->create([
                'reference' => (string) Str::uuid(), 'amount_minor' => $locked->amount_minor,
                'currency' => $locked->currency, 'status' => 'pending',
            ]);
        }, 3);
        try {
            $checkoutUrl = $payment->checkout_url;
            if ($checkoutUrl === null) {
                $checkoutUrl = $gateway->checkout($payment->reference, $payment->amount_minor, $payment->currency, $request->user()->email);
                $payment->forceFill(['checkout_url' => $checkoutUrl])->save();
            }
        } catch (GatewayUnavailable) {
            return response()->json([
                'code' => 'gateway_unavailable', 'message' => __('gym.gateway_unavailable'),
            ], 503);
        }

        return response()->json(['data' => $payment->toArray() + ['checkout_url' => $checkoutUrl]])
            ->header('Cache-Control', 'no-store');
    }

    public function webhook(Request $request): Response
    {
        try {
            $confirmation = $this->gateway()->verify($request);
        } catch (GatewayUnavailable) {
            abort(503, __('gym.gateway_unavailable'));
        }
        if ($confirmation === false) {
            return response()->make();
        }
        abort_if($confirmation === null, 401);
        $this->settle($confirmation);

        return $confirmation->provider === 'lahza' ? response()->make() : response()->noContent();
    }

    public function reconcile(Request $request, Subscription $subscription): JsonResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);
        $gateway = $this->gateway();
        abort_unless($gateway instanceof LahzaGateway, 503, __('gym.gateway_unavailable'));
        $payment = $subscription->payments()->where('status', 'pending')->latest('id')->first();

        if ($payment !== null) {
            try {
                $confirmation = $gateway->reconcile($payment->reference);
            } catch (GatewayUnavailable) {
                abort(503, __('gym.gateway_unavailable'));
            }
            if ($confirmation !== null && $confirmation->status !== 'pending') {
                $this->settle($confirmation);
            }
        }

        return $this->paymentStatus($request, $subscription->refresh());
    }

    private function settle(PaymentConfirmation $confirmation): void
    {
        abort_unless(in_array($confirmation->status, ['succeeded', 'failed', 'pending'], true), 422);
        $payment = Payment::where('reference', $confirmation->reference)->firstOrFail();
        $userId = $payment->subscription->user_id;

        DB::transaction(function () use ($payment, $confirmation, $userId): void {
            User::lockForUpdate()->findOrFail($userId);
            $subscription = Subscription::lockForUpdate()->findOrFail($payment->subscription_id);
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);
            abort_unless($locked->amount_minor === $confirmation->amountMinor && $locked->currency === $confirmation->currency, 422);

            $existing = DB::table('payment_events')->where('provider', $confirmation->provider)
                ->where('provider_event_id', $confirmation->eventId)->lockForUpdate()->first();
            if ($existing) {
                abort_unless((int) $existing->payment_id === $locked->id && $existing->outcome === $confirmation->status, 409);

                return;
            }
            DB::table('payment_events')->insert([
                'payment_id' => $locked->id, 'provider' => $confirmation->provider,
                'provider_event_id' => $confirmation->eventId, 'outcome' => $confirmation->status,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->applyConfirmation($locked, $subscription, $confirmation);
        }, 3);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(Subscription::where('user_id', $request->user()->id)->latest('id')->paginate(25));
    }

    public function paymentStatus(Request $request, Subscription $subscription): JsonResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);
        $attempts = $subscription->payments();
        $payment = $subscription->starts_at
            ? $attempts->where('status', 'succeeded')->latest('id')->first()
            : $attempts->latest('id')->first();

        return response()->json(['data' => [
            'status' => $subscription->status,
            'payment' => $payment?->only(['id', 'reference', 'status', 'amount_minor', 'currency', 'receipt_number']),
        ]])->header('Cache-Control', 'no-store');
    }

    public function payments(Request $request): JsonResponse
    {
        return response()->json(Payment::whereHas('subscription', fn ($query) => $query->where('user_id', $request->user()->id))
            ->latest('id')->paginate(25));
    }

    public function clubPayments(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);

        return response()->json(Payment::whereHas('subscription', fn ($query) => $query->where('club_id', $club->id))
            ->latest('id')->paginate(25));
    }

    public function receipt(Request $request, Payment $payment): JsonResponse
    {
        abort_unless(
            $payment->receipt_number !== null && $payment->subscription->user_id === $request->user()->id,
            404,
        );

        return response()->json(['data' => $payment->load('subscription')]);
    }

    private function gateway(): Gateway
    {
        if (app()->bound(Gateway::class)) {
            return app(Gateway::class);
        }
        $gateway = app(LahzaGateway::class);
        abort_unless($gateway->configured(), 503, 'بوابة الدفع غير مهيّأة.');

        return $gateway;
    }

    private function applyConfirmation(Payment $payment, Subscription $subscription, PaymentConfirmation $event): void
    {
        if (in_array($payment->status, ['succeeded', 'duplicate_paid'], true) || $event->status === 'pending') {
            return;
        }
        if ($event->status === 'failed') {
            $payment->update(['status' => 'failed']);
            Audit::record(null, 'payment.confirm', 'payment', $payment->id, 'failed');

            return;
        }
        if ($subscription->starts_at !== null) {
            $payment->update(['status' => 'duplicate_paid']);
            Audit::record(null, 'payment.confirm', 'payment', $payment->id, 'duplicate_paid');

            return;
        }

        $now = now()->startOfSecond();
        $priorEnd = Subscription::where('user_id', $subscription->user_id)->where('club_id', $subscription->club_id)
            ->where('ends_at', '>', $now)->orderByDesc('ends_at')->lockForUpdate()->value('ends_at');
        $start = $priorEnd === null ? $now : Carbon::parse($priorEnd, 'UTC');
        $end = $start->copy()->addDays($subscription->duration_days);
        $subscription->update(['starts_at' => $start, 'ends_at' => $end]);
        $payment->update(['status' => 'succeeded', 'receipt_number' => (string) Str::uuid()]);
        Audit::record(null, 'payment.confirm', 'payment', $payment->id, 'succeeded');
    }
}
