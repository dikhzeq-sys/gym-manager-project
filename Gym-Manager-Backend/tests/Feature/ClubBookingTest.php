<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClubBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr02_fr03_fr06_public_catalog_only_displays_approved_clubs(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($owner)->postJson('/api/v1/owner/club-requests', [
            'name' => 'نادي القمة', 'city' => 'غزة', 'address' => 'المدينة',
            'timezone' => 'Asia/Gaza', 'latitude' => 31.5, 'longitude' => 34.46,
        ])->assertCreated()->assertJsonPath('data.status', 'pending');
        $club = Club::sole();
        $this->getJson('/api/v1/me')->assertJsonPath('data.club_roles.0.role', 'owner')
            ->assertJsonPath('data.club_roles.0.club_status', 'pending');
        $this->getJson('/api/v1/clubs')->assertJsonCount(0, 'data');
        $this->patchJson("/api/v1/admin/clubs/{$club->id}", ['status' => 'approved'])->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/v1/admin/clubs/{$club->id}", ['status' => 'approved'])->assertOk();
        $this->getJson('/api/v1/clubs?'.http_build_query(['city' => 'غزة', 'q' => 'القمة']))
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/clubs?latitude=31.4&longitude=34.5')
            ->assertOk()->assertJsonStructure(['data' => [['id', 'distance_km']]]);
        $this->patchJson("/api/v1/admin/clubs/{$club->id}", ['status' => 'suspended', 'reason' => 'مراجعة'])
            ->assertOk();
        $this->getJson("/api/v1/clubs/{$club->id}")->assertNotFound();
    }

    public function test_fr04_fr05_booking_capacity_alternatives_and_club_boundary(): void
    {
        $owner = User::factory()->create();
        $club = Club::create([
            'owner_id' => $owner->id, 'name' => 'نادي', 'city' => 'غزة', 'address' => 'العنوان',
            'timezone' => 'Asia/Gaza', 'status' => 'approved',
        ]);
        $slot1 = $this->actingAs($owner)->postJson("/api/v1/owner/clubs/{$club->id}/slots", [
            'activity' => 'زيارة', 'starts_at' => now()->addDays(2)->toIso8601String(), 'capacity' => 1,
        ])->assertCreated()->json('data.id');
        $slot2 = $this->postJson("/api/v1/owner/clubs/{$club->id}/slots", [
            'activity' => 'زيارة', 'starts_at' => now()->addDays(3)->toIso8601String(), 'capacity' => 1,
        ])->assertCreated()->json('data.id');

        $member = User::factory()->create();
        $other = User::factory()->create();
        $a = $this->actingAs($member)->postJson('/api/v1/bookings', ['slot_id' => $slot1])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $b = $this->actingAs($other)->postJson('/api/v1/bookings', ['slot_id' => $slot1])
            ->assertCreated()->json('data.id');
        $decision = "/api/v1/owner/clubs/{$club->id}/bookings";
        $this->patchJson("$decision/$a", ['status' => 'confirmed'])->assertForbidden();
        $this->actingAs($owner)->patchJson("$decision/$a", ['status' => 'confirmed'])->assertOk();
        $this->patchJson("$decision/$b", ['status' => 'confirmed'])->assertConflict()
            ->assertJsonPath('alternatives.0.id', $slot2);

        $this->actingAs($other)->postJson("/api/v1/bookings/$a/cancel")->assertNotFound();
        $this->actingAs($member)->postJson("/api/v1/bookings/$a/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($owner)->patchJson("$decision/$b", ['status' => 'confirmed'])->assertOk();
    }
}
