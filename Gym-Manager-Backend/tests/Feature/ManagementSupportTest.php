<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Notifications\TrainerInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManagementSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr14_fr15_trainer_access_requires_live_club_assignment(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $trainer = User::factory()->create();
        $club = Club::create(['owner_id' => $owner->id, 'name' => 'نادي', 'address' => 'العنوان', 'city' => 'غزة', 'timezone' => 'Asia/Gaza', 'status' => 'approved']);
        $otherClub = Club::create(['owner_id' => $owner->id, 'name' => 'نادٍ ثانٍ', 'address' => 'العنوان', 'city' => 'غزة', 'timezone' => 'Asia/Gaza', 'status' => 'approved']);
        $base = "/api/v1/owner/clubs/{$club->id}";
        $this->actingAs($owner)->postJson("$base/members", ['email' => $member->email])->assertCreated();
        $this->postJson("$base/trainer-invitations", ['email' => $trainer->email])->assertCreated();
        $token = null;
        Notification::assertSentOnDemand(TrainerInvitation::class, function (TrainerInvitation $message, array $channels, object $notifiable) use (&$token, $trainer): bool {
            $token = $message->token;

            return $channels === ['mail'] && $notifiable->routes['mail'] === $trainer->email;
        });
        $this->actingAs($member)->postJson('/api/v1/trainer/invitations/accept', ['token' => $token])->assertNotFound();
        $this->actingAs($trainer)->postJson('/api/v1/trainer/invitations/accept', ['token' => $token])->assertNoContent();
        $this->getJson('/api/v1/me')->assertJsonPath('data.club_roles.0.role', 'trainer')
            ->assertJsonPath('data.club_roles.0.club_id', $club->id);
        $this->postJson('/api/v1/trainer/invitations/accept', ['token' => $token])->assertConflict();
        $start = now()->subDay()->toIso8601String();
        $end = now()->addDays(3)->toIso8601String();
        $data = ['trainer_id' => $trainer->id, 'member_id' => $member->id, 'starts_at' => $start, 'ends_at' => $end, 'training_notes' => 'تمارين مرونة'];
        $this->actingAs($owner)->postJson("/api/v1/owner/clubs/{$otherClub->id}/assignments", $data)->assertUnprocessable();
        $assignment = $this->postJson("$base/assignments", $data)->assertCreated()->json('data.id');
        $this->postJson("$base/assignments/$assignment/sessions", [
            'scheduled_at' => now()->addDay()->toIso8601String(), 'topic' => 'جلسة مرونة',
        ])->assertCreated();

        $this->actingAs($trainer)->getJson('/api/v1/trainer/assignments')->assertJsonPath('data.0.training_notes', 'تمارين مرونة');
        $this->getJson('/api/v1/trainer/sessions')->assertJsonPath('data.0.topic', 'جلسة مرونة');
        $this->actingAs($owner)->patchJson("$base/trainers/{$trainer->id}", ['status' => 'suspended'])->assertOk();
        $this->actingAs($trainer)->getJson('/api/v1/trainer/assignments')->assertJsonCount(0, 'data');
        $this->actingAs($owner)->patchJson("$base/trainers/{$trainer->id}", ['status' => 'active'])->assertOk();
        $this->actingAs($member)->getJson('/api/v1/trainer/assignments')->assertJsonCount(0, 'data');
        $this->travel(4)->days();
        $this->actingAs($trainer)->getJson('/api/v1/trainer/assignments')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/trainer/sessions')->assertJsonCount(0, 'data');

        $clubTime = now('Asia/Gaza')->addDays(10)->setTime(10, 0);
        $mixedTime = [
            'starts_at' => $clubTime->toDateTimeString(),
            'ends_at' => $clubTime->copy()->utc()->addHour()->toIso8601String(),
        ] + $data;
        $this->actingAs($owner)->postJson("$base/assignments", $mixedTime)->assertCreated();
        $this->postJson("$base/assignments", [
            'ends_at' => $clubTime->copy()->utc()->toIso8601String(),
        ] + $mixedTime)->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    }

    public function test_fr16_admin_handle_account_status_and_fr17_fr18_support_tools(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($user)->getJson('/api/v1/admin/metrics')->assertForbidden();
        $this->postJson('/api/v1/tools/calories', ['age' => 12])->assertUnprocessable()->assertJsonValidationErrors('age');
        $this->postJson('/api/v1/tools/calories', [
            'age' => 28, 'height' => 178, 'weight' => 82, 'sex' => 'male', 'activity' => '1.55', 'goal' => 'lose',
        ])->assertOk()->assertJsonPath('data.maintenance_kcal', 2786)->assertJsonPath('data.goal', 'lose');
        $this->postJson('/api/v1/tools/calories', [
            'age' => 26, 'height' => 176, 'weight' => 74, 'sex' => 'male', 'activity' => '1.55', 'goal' => 'maintain',
        ])->assertOk()->assertJsonPath('data.maintenance_kcal', 2658);
        $this->postJson('/api/v1/tools/assistant', ['question' => 'كيف أحجز زيارة؟'])
            ->assertOk()->assertJsonPath('data.found', true);
        $this->postJson('/api/v1/tools/assistant', ['question' => 'موضوع فلكي مجهول'])
            ->assertOk()->assertJsonPath('data.found', false);
        $this->actingAs($admin)->getJson('/api/v1/admin/metrics')->assertOk()->assertJsonPath('data.users', 2);
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['status' => 'suspended'])->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'account.change_status', 'subject_id' => $user->id]);
        $this->actingAs($user)->getJson('/api/v1/me')->assertForbidden();
    }
}
