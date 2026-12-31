<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LahzaPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk_test_fixture';

    public function test_sandbox_checkout_settles_only_after_provider_verification(): void
    {
        config(['services.lahza.test_key' => self::KEY]);
        $member = User::factory()->create(['email' => 'buyer@example.test']);
        $club = Club::create([
            'name' => 'Gym', 'owner_id' => User::factory()->create()->id,
            'address' => 'Address', 'city' => 'Gaza', 'timezone' => 'Asia/Gaza', 'status' => 'approved',
        ]);
        $plan = Plan::create([
            'club_id' => $club->id, 'name' => 'Monthly', 'amount_minor' => 12000,
            'currency' => 'ILS', 'duration_days' => 30, 'published' => true,
        ]);
        $result = ['domain' => 'test', 'id' => 41, 'status' => 'success', 'amount' => 12000, 'currency' => 'ILS'];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.lahza.io/transaction/initialize' => fn ($request) => Http::response([
                'status' => true,
                'data' => ['reference' => $request['reference'], 'authorization_url' => 'https://checkout.lahza.io/example'],
            ]),
            'https://api.lahza.io/transaction/verify/*' => function ($request) use (&$result) {
                return Http::response(['status' => true, 'data' => $result + ['reference' => basename($request->url())]]);
            },
        ]);

        $id = $this->actingAs($member)->postJson('/api/v1/subscriptions', ['plan_id' => $plan->id], ['Idempotency-Key' => 'sandbox-order'])
            ->assertCreated()->json('data.id');
        $checkout = "/api/v1/subscriptions/$id/checkout";
        config(['services.lahza.test_key' => 'sk_live_fixture']);
        $this->postJson($checkout)->assertServiceUnavailable();
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
        config(['services.lahza.test_key' => self::KEY]);
        $reference = $this->postJson($checkout)->assertOk()->assertJsonPath('data.checkout_url', 'https://checkout.lahza.io/example')
            ->json('data.reference');
        $this->postJson($checkout)->assertOk()->assertJsonPath('data.reference', $reference);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $request['email'] === 'buyer@example.test' && $request['currency'] === 'ILS'
            && $request['amount'] === '12000' && $request['reference'] === $reference);

        $this->postJson('/api/v1/payment-webhook', ['event' => 'charge.success'])->assertUnauthorized();
        $this->webhook('refund.processed', $reference)->assertOk();
        Http::assertSentCount(1);
        $result['domain'] = 'live';
        $this->webhook('charge.success', $reference)->assertUnauthorized();
        $result['domain'] = 'test';
        $result['amount'] = 11900;
        $this->webhook('charge.success', $reference)->assertUnprocessable();
        $this->assertNull(Subscription::findOrFail($id)->starts_at);

        $result['status'] = 'failed';
        $result['amount'] = 12000;
        $this->actingAs(User::factory()->create())->postJson("/api/v1/subscriptions/$id/payment-reconcile")->assertNotFound();
        $this->actingAs($member)->postJson("/api/v1/subscriptions/$id/payment-reconcile")->assertOk();
        $this->getJson("/api/v1/subscriptions/$id/payment-status")->assertJsonPath('data.payment.status', 'failed');

        $retry = $this->postJson($checkout)->assertOk()->json('data.reference');
        $this->assertNotSame($reference, $retry);
        $result['id'] = 42;
        $result['status'] = 'success';
        $this->webhook('charge.success', $retry)->assertOk();
        $end = Subscription::findOrFail($id)->ends_at;
        $this->webhook('charge.success', $retry)->assertOk();
        $this->assertDatabaseCount('payment_events', 2);
        $this->assertTrue(Subscription::findOrFail($id)->ends_at->equalTo($end));
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonMissingPath('data.0.checkout_url');
    }

    private function webhook(string $event, string $reference): TestResponse
    {
        $body = ['event' => $event, 'data' => ['reference' => $reference]];

        return $this->postJson('/api/v1/payment-webhook', $body, [
            'X-Lahza-Signature' => hash_hmac('sha256', json_encode($body), self::KEY),
        ]);
    }
}
