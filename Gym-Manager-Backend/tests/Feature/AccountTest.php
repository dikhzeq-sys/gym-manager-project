<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr01_registration_validates_and_assigns_member_on_server(): void
    {
        $this->postJson('/api/v1/register', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
        $payload = ['name' => 'عضو تجريبي', 'email' => 'MEMBER@example.test', 'password' => 'Example-pass-123'];
        $this->postJson('/api/v1/register', $payload + ['role' => 'admin', 'status' => 'suspended'])
            ->assertCreated()->assertJsonPath('data.role', 'member')->assertJsonMissingPath('data.password');
        $this->postJson('/api/v1/register', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $user = User::where('email', 'member@example.test')->sole();
        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertSame('active', $user->status);
    }

    public function test_fr01_sign_in_profile_and_suspension(): void
    {
        $user = User::factory()->create();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->patchJson('/api/v1/me', ['name' => 'اسم محدث', 'phone' => '0591234567', 'role' => 'admin'])
            ->assertOk()->assertJsonPath('data.name', 'اسم محدث')->assertJsonPath('data.role', 'member');
        $user->forceFill(['status' => 'suspended'])->save();
        $this->getJson('/api/v1/me')->assertForbidden();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
    }

    public function test_fr01_password_reset_is_generic_and_one_time(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $initial = $this->postJson('/api/v1/forgot-password', ['email' => 'unknown@example.test'])->assertAccepted()->json();
        $this->postJson('/api/v1/forgot-password', ['email' => $user->email])->assertAccepted()->assertExactJson($initial);
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'New-Example-pass-123', 'password_confirmation' => 'New-Example-pass-123'];
        $this->postJson('/api/v1/reset-password', $data)->assertNoContent();
        $this->postJson('/api/v1/reset-password', $data)->assertUnprocessable();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => $data['password']])->assertOk();
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }
}
