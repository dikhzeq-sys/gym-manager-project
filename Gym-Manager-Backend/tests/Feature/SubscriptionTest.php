<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Payments\Gateway;
use App\Payments\GatewayUnavailable;
use App\Payments\PaymentConfirmation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr07_to_fr10_snapshot_confirmation_and_renewal_are_consistent(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::create(['name' => 'نادي', 'owner_id' => $owner->id, 'address' => 'العنوان', 'city' => 'غزة', 'timezone' => 'Asia/Gaza', 'status' => 'approved']);
        $plan = $this->actingAs($owner)->postJson("/api/v1/owner/clubs/{$club->id}/plans", [
            'name' => 'شهري', 'amount_minor' => 12000, 'currency' => 'ILS', 'duration_days' => 30, 'published' => true,
        ])->assertCreated()->json('data.id');

        $gateway = new class implements Gateway
        {
            public ?PaymentConfirmation $event = null;

            public bool $unavailable = false;

            public function checkout(string $reference, int $amount, string $currency, string $email): string
            {
                if ($this->unavailable) {
                    throw new GatewayUnavailable;
                }

                return "https://checkout.example.test/$reference";
            }

            public function verify(Request $request): ?PaymentConfirmation
            {
                return $this->event;
            }
        };
        $this->app->instance(Gateway::class, $gateway);
        $subscription = $this->actingAs($member)->postJson('/api/v1/subscriptions', ['plan_id' => $plan], ['Idempotency-Key' => 'new-order'])
            ->assertCreated()->assertJsonPath('data.amount_minor', 12000)->json('data.id');
        $this->postJson('/api/v1/subscriptions', ['plan_id' => $plan], ['Idempotency-Key' => 'new-order'])
            ->assertOk()->assertJsonPath('data.id', $subscription);
        $this->actingAs($owner)->patchJson("/api/v1/owner/clubs/{$club->id}/plans/$plan", ['amount_minor' => 15000])->assertOk();
        $statusUrl = "/api/v1/subscriptions/$subscription/payment-status";
        $this->actingAs($member)->getJson($statusUrl)->assertOk()->assertJsonPath('data.payment', null);
        $gateway->unavailable = true;
        $this->postJson("/api/v1/subscriptions/$subscription/checkout")->assertServiceUnavailable()
            ->assertJsonPath('code', 'gateway_unavailable');
        $reference = $this->getJson($statusUrl)->assertOk()->assertJsonPath('data.payment.status', 'pending')
            ->json('data.payment.reference');
        $gateway->unavailable = false;
        $attempt = $this->actingAs($member)->postJson("/api/v1/subscriptions/$subscription/checkout")
            ->assertOk()->json('data.reference');
        $this->assertSame($reference, $attempt);
        $this->assertDatabaseCount('payments', 1);
        $this->postJson('/api/v1/payment-webhook')->assertUnauthorized();
        $gateway->event = new PaymentConfirmation('test', 'mismatch', $attempt, 15000, 'ILS', 'succeeded');
        $this->postJson('/api/v1/payment-webhook')->assertUnprocessable();
        $gateway->event = new PaymentConfirmation('test', 'failed', $attempt, 12000, 'ILS', 'failed');
        $this->postJson('/api/v1/payment-webhook')->assertNoContent();
        $this->getJson('/api/v1/subscriptions')->assertJsonPath('data.0.status', 'pending_payment');
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('data.payment.status', 'failed');
        $retry = $this->postJson("/api/v1/subscriptions/$subscription/checkout")->assertOk()->json('data.reference');
        $this->assertNotSame($attempt, $retry);
        $gateway->event = new PaymentConfirmation('test', 'confirmed', $retry, 12000, 'ILS', 'succeeded');
        $this->postJson('/api/v1/payment-webhook')->assertNoContent();
        $this->postJson('/api/v1/payment-webhook')->assertNoContent();
        $end = $this->getJson('/api/v1/subscriptions')->assertJsonPath('data.0.status', 'active')->json('data.0.ends_at');
        $this->assertSame(1, DB::table('payments')->whereNotNull('receipt_number')->count());
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.status', 'active')->assertJsonMissingPath('data.payment.checkout_url');
        $payment = DB::table('payments')->where('reference', $retry)->sole();
        $this->getJson("/api/v1/payments/{$payment->id}/receipt")->assertOk()->assertJsonPath('data.amount_minor', 12000);

        $renewal = $this->postJson('/api/v1/subscriptions', ['plan_id' => $plan], ['Idempotency-Key' => 'renewal'])->assertCreated()->json('data.id');
        $ref = $this->postJson("/api/v1/subscriptions/$renewal/checkout")->assertOk()->json('data.reference');
        $gateway->event = new PaymentConfirmation('test', 'renewed', $ref, 15000, 'ILS', 'succeeded');
        $this->postJson('/api/v1/payment-webhook')->assertNoContent();
        $this->getJson('/api/v1/subscriptions')
            ->assertJsonPath('data.0.status', 'scheduled')->assertJsonPath('data.0.starts_at', $end);
        $this->actingAs(User::factory()->create())->getJson("/api/v1/payments/{$payment->id}/receipt")->assertNotFound();
        $this->getJson($statusUrl)->assertNotFound();
        $this->getJson("/api/v1/owner/clubs/{$club->id}/payments")->assertForbidden();
    }
}
