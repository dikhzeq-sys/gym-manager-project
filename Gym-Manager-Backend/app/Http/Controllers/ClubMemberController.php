<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Audit;
use App\Support\ClubAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClubMemberController
{
    public function index(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $registered = DB::table('club_roles')->where('club_id', $club->id)->where('role', 'member')->select('user_id');
        $subscribers = Subscription::where('club_id', $club->id)->whereNotNull('starts_at')->select('user_id');
        $clubRoles = DB::table('club_roles')->where('club_id', $club->id)->where('role', 'member')->select('user_id', 'status');
        $users = User::query()->leftJoinSub($clubRoles, 'membership', 'membership.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.email', 'users.phone', 'users.status')
            ->selectRaw('COALESCE(membership.status, ?) as club_status', ['active'])
            ->whereIn('users.id', $registered->union($subscribers));

        return response()->json($users->orderBy('users.name')->orderBy('users.id')->paginate(25));
    }

    public function add(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $user = User::where('email', Str::lower($data['email']))->where('role', 'member')->where('status', 'active')->first();
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'يجب أن يكون البريد مرتبطًا بحساب عضو نشط.']);
        }
        $now = now();
        $created = DB::table('club_roles')->insertOrIgnore([
            'club_id' => $club->id, 'user_id' => $user->id, 'role' => 'member', 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return response()->json(['data' => $user->only(['id', 'name', 'email'])], $created ? 201 : 200);
    }

    public function status(Request $request, Club $club, User $member): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]]);
        DB::transaction(function () use ($request, $club, $member, $data): void {
            $query = DB::table('club_roles')->where('club_id', $club->id)->where('user_id', $member->id)->where('role', 'member');
            $current = (clone $query)->lockForUpdate()->first();
            if ($current === null) {
                abort_unless(Subscription::where('club_id', $club->id)->where('user_id', $member->id)
                    ->whereNotNull('starts_at')->exists(), 404);
                DB::table('club_roles')->insertOrIgnore([
                    'club_id' => $club->id, 'user_id' => $member->id, 'role' => 'member', 'status' => 'active',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $current = (clone $query)->lockForUpdate()->first();
            }
            if ($current->status !== $data['status']) {
                $query->update(['status' => $data['status'], 'updated_at' => now()]);
                Audit::record($request->user()->id, 'club.member_status', 'club_role', $current->id, $data['status']);
            }
        }, 3);

        return response()->json(['data' => ['user_id' => $member->id, 'club_id' => $club->id, 'status' => $data['status']]]);
    }

    public function subscriptions(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);

        return response()->json(Subscription::where('club_id', $club->id)->latest('id')->paginate(25));
    }
}
