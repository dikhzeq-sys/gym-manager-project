<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AccountController
{
    public function register(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'max:72', PasswordRule::min(8), $this->passwordByteLimit(...)],
        ]);
        try {
            $user = User::create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('gym.email_taken')]);
        }

        return $this->profileResponse($user->refresh(), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72', $this->passwordByteLimit(...)],
        ]);

        if (! Auth::attempt($data + ['status' => 'active'])) {
            throw ValidationException::withMessages(['email' => __('gym.invalid_credentials')]);
        }

        $request->session()->regenerate();

        return $this->profileResponse($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function show(Request $request): JsonResponse
    {
        return $this->profileResponse($request->user());
    }

    public function update(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:254', Rule::unique('users')->ignore($user->id)],
            'current_password' => [Rule::requiredIf(fn () => $request->filled('email') && $request->input('email') !== $user->email), 'current_password'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        unset($data['current_password']);

        try {
            if (isset($data['email']) && $data['email'] !== $user->email) {
                $user->email_verified_at = null;
            }
            $user->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('gym.email_taken')]);
        }

        return $this->profileResponse($user);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);
        Password::sendResetLink($data + ['status' => 'active'], function (User $user, string $token): void {
            try {
                $user->sendPasswordResetNotification($token);
            } catch (TransportExceptionInterface) {
                if (Password::tokenExists($user, $token)) {
                    Password::deleteToken($user);
                }
                Log::warning('Password recovery mail transport unavailable.');

                return;
            }

            event(new PasswordResetLinkSent($user));
        });

        return response()->json(['message' => __('gym.reset_requested')], 202);
    }

    public function resetPassword(Request $request): Response
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:72', 'confirmed', PasswordRule::min(8), $this->passwordByteLimit(...)],
        ]);
        $status = DB::transaction(function () use ($data): string {
            User::where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data + ['status' => 'active'], function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table'))->where('user_id', $user->id)->delete();
                }
                DB::afterCommit(fn () => event(new PasswordReset($user)));
            });
        }, 3);
        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['token' => __('gym.invalid_reset')]);
        }
        if ($request->user()?->email === $data['email']) {
            return $this->logout($request);
        }

        return response()->noContent();
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }

    private function passwordByteLimit(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && strlen($value) > 72) {
            $fail('كلمة المرور طويلة جدًا. استخدم كلمة مرور أقصر.');
        }
    }

    private function profileResponse(User $user, int $status = 200): JsonResponse
    {
        $ownerRoles = Club::where('owner_id', $user->id)->orderBy('id')->get(['id', 'name', 'status'])
            ->map(fn (Club $club): array => [
                'club_id' => $club->id, 'club_name' => $club->name, 'role' => 'owner', 'club_status' => $club->status,
            ])->all();
        $clubRoles = DB::table('club_roles as r')->join('clubs as c', 'c.id', '=', 'r.club_id')
            ->where('r.user_id', $user->id)->where('r.status', 'active')->where('c.status', 'approved')
            ->orderBy('r.id')->get(['r.club_id', 'c.name as club_name', 'r.role', 'c.status as club_status'])->all();
        $profile = $user->only(['id', 'name', 'email', 'role', 'status', 'phone', 'city']);

        return response()->json(['data' => $profile + ['club_roles' => [...$ownerRoles, ...$clubRoles]]], $status);
    }
}
