<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr14_owner_can_manage_paid_members_without_changing_the_platform_account(): void
    {
        [$owner, $member, $club] = $this->fixture();
        [$otherOwner, , $otherClub] = $this->fixture();
        $base = "/api/v1/owner/clubs/{$club->id}/members";
        $this->actingAs($otherOwner)->patchJson("$base/{$member->id}", ['status' => 'suspended'])->assertForbidden();
        $this->patchJson("/api/v1/owner/clubs/{$otherClub->id}/members/{$member->id}", ['status' => 'suspended'])
            ->assertNotFound();
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('data.0.club_status', 'active');
        $this->patchJson("$base/{$member->id}", ['status' => 'suspended'])->assertOk()
            ->assertJsonPath('data.status', 'suspended');
        $this->getJson($base)->assertOk()->assertJsonPath('data.0.club_status', 'suspended')
            ->assertJsonPath('data.0.status', 'active');
        $this->actingAs($member)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.status', 'active');
        $this->actingAs($owner)->patchJson("$base/{$member->id}", ['status' => 'active'])->assertOk();
        $this->getJson($base)->assertOk()->assertJsonPath('data.0.club_status', 'active');
    }

    public function test_fr11_fr12_single_use_expiration_and_club_boundary(): void
    {
        [$owner, $member, $club, $subscription] = $this->fixture();
        [$otherOwner, , $otherClub] = $this->fixture();
        $memberRoute = "/api/v1/subscriptions/{$subscription->id}/attendance-token";
        $token = $this->actingAs($member)->postJson($memberRoute)->assertCreated()->json('data.token');
        $this->actingAs($otherOwner)->postJson("/api/v1/owner/clubs/{$otherClub->id}/attendance/scan", ['token' => $token])
            ->assertConflict()->assertJsonPath('code', 'different_club');
        $this->getJson("/api/v1/owner/clubs/{$otherClub->id}/attendance")
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.subscription_id', null);
        $scan = "/api/v1/owner/clubs/{$club->id}/attendance/scan";
        $this->actingAs($owner)->postJson($scan, ['token' => $token])->assertCreated()->assertJsonPath('data.result', 'accepted');
        $this->postJson($scan, ['token' => $token])->assertConflict()->assertJsonPath('code', 'duplicate_token');

        $token = $this->actingAs($member)->postJson($memberRoute)->assertCreated()->json('data.token');
        $this->travel(60)->seconds();
        $this->actingAs($owner)->postJson($scan, ['token' => $token])->assertConflict()->assertJsonPath('code', 'expired_token');
        $this->getJson("/api/v1/owner/clubs/{$club->id}/attendance")->assertJsonCount(3, 'data')
            ->assertJsonMissingPath('data.0.token');
        $this->actingAs($member)->getJson('/api/v1/attendance')->assertJsonCount(1, 'data');
        $subscription->update(['ends_at' => now()]);
        $this->postJson($memberRoute)->assertConflict()->assertJsonPath('code', 'inactive_subscription');
    }

    public function test_fr13_reminders_are_idempotent_and_skip_renewed_subscriptions(): void
    {
        $this->freezeSecond();
        [, $member, , $subscription] = $this->fixture();
        $subscription->update(['ends_at' => now()->addDays(7)]);
        [, , , $renewed] = $this->fixture();
        $renewed->update(['ends_at' => now()->addDays(7)]);
        $copy = $renewed->replicate();
        $copy->fill(['request_key' => 'renewal', 'starts_at' => $renewed->ends_at, 'ends_at' => $renewed->ends_at->addDays(30)])->save();
        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);
        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);
        $this->assertSame(1, DB::table('expiry_notifications')->count());
        $notification = $this->actingAs($member)->getJson('/api/v1/notifications')
            ->assertJsonPath('data.0.days_before', 7)->json('data.0.id');
        $this->patchJson("/api/v1/notifications/$notification/read")->assertOk()->assertJsonMissing(['read_at' => null]);
        $this->travel(6)->days();
        $this->artisan('gym:send-expiry-reminders')->assertExitCode(0);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.days_before', 1)->assertJsonCount(2, 'data');
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::create(['owner_id' => $owner->id, 'name' => 'نادي', 'address' => 'العنوان', 'city' => 'غزة', 'timezone' => 'Asia/Gaza', 'status' => 'approved']);
        $plan = Plan::create(['club_id' => $club->id, 'name' => 'شهري', 'amount_minor' => 5000, 'currency' => 'ILS', 'duration_days' => 30, 'published' => true]);
        $subscription = Subscription::create([
            'user_id' => $member->id, 'club_id' => $club->id, 'plan_id' => $plan->id, 'plan_name' => $plan->name,
            'amount_minor' => 5000, 'currency' => 'ILS', 'duration_days' => 30, 'request_key' => 'fixture',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(20),
        ]);

        return [$owner, $member, $club, $subscription];
    }
}
