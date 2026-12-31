<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\TrainerInvitation;
use App\Support\Audit;
use App\Support\ClubAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class TrainerController
{
    public function invite(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        abort_unless($club->status === 'approved', 409);
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $email = Str::lower($data['email']);
        $token = bin2hex(random_bytes(32));
        $now = now();
        $expires = $now->copy()->addHours(72);
        DB::table('trainer_invitations')->upsert([[
            'club_id' => $club->id, 'email' => $email, 'token_digest' => hash('sha256', $token),
            'expires_at' => $expires, 'accepted_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]], ['club_id', 'email'], ['token_digest', 'expires_at', 'accepted_at', 'updated_at']);
        try {
            Notification::route('mail', $email)->notify(new TrainerInvitation($token, $club->name));
        } catch (TransportExceptionInterface) {
            Log::warning('Trainer invitation mail transport unavailable.');

            return response()->json(['code' => 'mail_unavailable', 'message' => __('gym.mail_unavailable')], 503);
        }

        return response()->json(['data' => ['email' => $email, 'expires_at' => $expires->toISOString(), 'status' => 'pending']], 201);
    }

    public function accept(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/D']]);
        $user = $request->user();
        DB::transaction(function () use ($data, $user): void {
            $query = DB::table('trainer_invitations')->where('token_digest', hash('sha256', $data['token']))->where('email', $user->email);
            $invite = (clone $query)->lockForUpdate()->first();
            abort_if($invite === null, 404);
            abort_if($invite->accepted_at !== null || Carbon::parse($invite->expires_at, 'UTC')->isPast(), 409);
            abort_unless(Club::whereKey($invite->club_id)->where('status', 'approved')->exists(), 409);
            $now = now();
            DB::table('club_roles')->upsert([[
                'club_id' => $invite->club_id, 'user_id' => $user->id, 'role' => 'trainer',
                'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ]], ['club_id', 'user_id', 'role'], ['status', 'updated_at']);
            $query->update(['accepted_at' => $now, 'updated_at' => $now]);
            Audit::record($user->id, 'club.trainer_accept', 'club', $invite->club_id, 'active');
        }, 3);

        return response()->noContent();
    }

    public function index(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);

        return response()->json(DB::table('club_roles as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.club_id', $club->id)->where('r.role', 'trainer')
            ->select('r.user_id', 'u.name', 'u.email', 'r.status')->orderBy('u.name')->paginate(25));
    }

    public function status(Request $request, Club $club, User $trainer): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]]);
        DB::transaction(function () use ($request, $club, $trainer, $data): void {
            $query = DB::table('club_roles')->where('club_id', $club->id)->where('user_id', $trainer->id)->where('role', 'trainer');
            $membership = (clone $query)->lockForUpdate()->first();
            abort_if($membership === null, 404);
            if ($membership->status !== $data['status']) {
                $query->update(['status' => $data['status'], 'updated_at' => now()]);
                Audit::record($request->user()->id, 'club.trainer_status', 'club_role', $membership->id, $data['status']);
            }
        });

        return response()->json(['data' => ['user_id' => $trainer->id, 'club_id' => $club->id, 'status' => $data['status']]]);
    }

    public function assign(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate([
            'trainer_id' => ['required', 'integer', 'exists:users,id'],
            'member_id' => ['required', 'integer', 'different:trainer_id', 'exists:users,id'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date'],
            'training_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $startsAt = Carbon::parse($data['starts_at'], $club->timezone)->utc();
        $endsAt = Carbon::parse($data['ends_at'], $club->timezone)->utc();
        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages(['ends_at' => 'وقت انتهاء الإسناد يجب أن يكون بعد وقت بدايته.']);
        }
        $trainer = $this->role($club->id, $data['trainer_id'], 'trainer')->exists();
        $memberRole = $this->role($club->id, $data['member_id'], 'member')->first();
        $activeSubscription = Subscription::where('club_id', $club->id)->where('user_id', $data['member_id'])
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())->exists();
        abort_unless($trainer && ($memberRole ? $memberRole->status === 'active' : $activeSubscription), 422,
            'المدرّب والعضو لازم يكونوا مرتبطين بنفس النادي.');

        $id = DB::table('trainer_assignments')->insertGetId([
            'club_id' => $club->id, 'trainer_id' => $data['trainer_id'], 'member_id' => $data['member_id'],
            'starts_at' => $startsAt, 'ends_at' => $endsAt,
            'training_notes' => $data['training_notes'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['data' => DB::table('trainer_assignments')->find($id)], 201);
    }

    public function session(Request $request, Club $club, int $assignment): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $target = DB::table('trainer_assignments')->where('club_id', $club->id)->find($assignment);
        abort_if($target === null, 404);
        $data = $request->validate(['scheduled_at' => ['required', 'date'], 'topic' => ['required', 'string', 'max:160']]);
        $time = Carbon::parse($data['scheduled_at'], $club->timezone)->utc();
        abort_unless($time->gte(Carbon::parse($target->starts_at, 'UTC'))
            && $time->lt(Carbon::parse($target->ends_at, 'UTC')), 422, 'اختر موعدًا ضمن فترة الإسناد.');
        $created = DB::table('training_sessions')->insertOrIgnore([
            'trainer_assignment_id' => $assignment, 'scheduled_at' => $time, 'topic' => $data['topic'],
            'created_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($created, 409, 'يوجد تدريب في الموعد المحدد.');

        return response()->json(['data' => DB::table('training_sessions')->where('trainer_assignment_id', $assignment)->where('scheduled_at', $time)->first()], 201);
    }

    public function assignments(Request $request): JsonResponse
    {
        return response()->json($this->visibleAssignments($request)->select('a.id', 'a.club_id', 'a.member_id', 'm.name as member_name',
            'a.training_notes', 'a.starts_at', 'a.ends_at')->orderBy('a.id')->paginate(25));
    }

    public function sessions(Request $request): JsonResponse
    {
        return response()->json($this->visibleAssignments($request)->join('training_sessions as s', 's.trainer_assignment_id', '=', 'a.id')
            ->select('s.id', 'a.club_id', 'a.member_id', 'm.name as member_name', 's.scheduled_at', 's.topic')->orderBy('s.scheduled_at')->paginate(25));
    }

    private function visibleAssignments(Request $request): Builder
    {
        return DB::table('trainer_assignments as a')->join('users as m', 'm.id', '=', 'a.member_id')
            ->join('clubs as c', 'c.id', '=', 'a.club_id')->where('c.status', 'approved')
            ->where('a.trainer_id', $request->user()->id)->where('m.status', 'active')
            ->where('a.starts_at', '<=', now())->where('a.ends_at', '>', now())
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('club_roles as r')
                ->whereColumn('r.club_id', 'a.club_id')->whereColumn('r.user_id', 'a.trainer_id')
                ->where('r.role', 'trainer')->where('r.status', 'active'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('club_roles as r')
                ->whereColumn('r.club_id', 'a.club_id')->whereColumn('r.user_id', 'a.member_id')
                ->where('r.role', 'member')->where('r.status', 'suspended'));
    }

    private function role(int $club, int $user, string $role): Builder
    {
        return DB::table('club_roles')->where('club_id', $club)->where('user_id', $user)->where('role', $role)
            ->when($role === 'trainer', fn ($query) => $query->where('status', 'active'));
    }
}
