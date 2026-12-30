<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Subscription;
use App\Support\Audit;
use App\Support\ClubAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceController
{
    public function issue(Request $request, Subscription $subscription): JsonResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);
        if ($subscription->status !== 'active' || ! Club::whereKey($subscription->club_id)->where('status', 'approved')->exists()) {
            return $this->rejected('inactive_subscription');
        }

        $token = bin2hex(random_bytes(32));
        $expires = now()->startOfSecond()->addSeconds(60);
        DB::table('attendance_tokens')->insert([
            'subscription_id' => $subscription->id, 'token_digest' => hash('sha256', $token), 'expires_at' => $expires,
        ]);

        return response()->json(['data' => ['token' => $token, 'expires_at' => $expires->toISOString()]], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function scan(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate(['token' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/D']]);
        $scan = DB::transaction(function () use ($request, $club, $data): array {
            $lockedClub = Club::lockForUpdate()->findOrFail($club->id);
            $token = DB::table('attendance_tokens')->where('token_digest', hash('sha256', $data['token']))->lockForUpdate()->first();
            $subscription = $token ? Subscription::lockForUpdate()->find($token->subscription_id) : null;
            $now = now()->startOfSecond();
            $result = match (true) {
                $subscription === null => 'invalid_token',
                $subscription->club_id !== $lockedClub->id => 'different_club',
                $token->used_at !== null => 'duplicate_token',
                Carbon::parse($token->expires_at, 'UTC')->lte($now) => 'expired_token',
                $lockedClub->status !== 'approved' || $subscription->status !== 'active' => 'inactive_subscription',
                default => 'accepted',
            };
            if ($result === 'accepted') {
                DB::table('attendance_tokens')->where('id', $token->id)->update(['used_at' => $now]);
            }
            $record = [
                'club_id' => $club->id,
                'subscription_id' => $subscription?->club_id === $club->id ? $subscription->id : null,
                'attendance_token_id' => $result === 'accepted' ? $token->id : null,
                'operator_id' => $request->user()->id, 'result' => $result, 'scanned_at' => $now,
            ];
            $id = DB::table('attendance_records')->insertGetId($record);
            Audit::record($request->user()->id, 'attendance.scan', 'attendance_record', $id, $result);

            return ['result' => $result, 'id' => $id, 'scanned_at' => $now->toISOString()];
        }, 3);

        return $scan['result'] === 'accepted' ? response()->json(['data' => $scan], 201) : $this->rejected($scan['result']);
    }

    public function memberHistory(Request $request): JsonResponse
    {
        return response()->json(DB::table('attendance_records as a')
            ->join('subscriptions as s', 'a.subscription_id', '=', 's.id')
            ->where('s.user_id', $request->user()->id)->where('a.result', 'accepted')
            ->select('a.id', 'a.club_id', 'a.subscription_id', 'a.result', 'a.scanned_at')->orderByDesc('a.id')->paginate(25));
    }

    public function clubHistory(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);

        return response()->json(DB::table('attendance_records')->where('club_id', $club->id)
            ->select('id', 'subscription_id', 'operator_id', 'result', 'scanned_at')->orderByDesc('id')->paginate(25));
    }

    private function rejected(string $reason): JsonResponse
    {
        return response()->json(['code' => $reason, 'message' => __("gym.attendance.$reason")], 409);
    }
}
