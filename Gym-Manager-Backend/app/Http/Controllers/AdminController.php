<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\User;
use App\Support\Audit;
use App\Support\ClubAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController
{
    public function index(Request $request): JsonResponse
    {
        ClubAccess::admin($request->user());

        return response()->json(User::select('id', 'name', 'email', 'role', 'status')->latest('id')->paginate(25));
    }

    public function status(Request $request, User $user): JsonResponse
    {
        ClubAccess::admin($request->user());
        abort_if($request->user()->id === $user->id, 409, 'لا يمكن تغيير حالة حسابك من لوحة الإشراف.');
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]]);
        DB::transaction(function () use ($request, $user, $data): void {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if ($locked->status === $data['status']) {
                return;
            }
            $locked->forceFill($data)->save();
            if ($locked->status === 'suspended' && config('session.driver') === 'database') {
                DB::table(config('session.table'))->where('user_id', $locked->id)->delete();
            }
            Audit::record($request->user()->id, 'account.change_status', 'user', $locked->id, $locked->status);
        });

        return response()->json(['data' => $user->refresh()->only(['id', 'name', 'email', 'role', 'status'])]);
    }

    public function metrics(Request $request): JsonResponse
    {
        ClubAccess::admin($request->user());

        return response()->json(['data' => [
            'users' => User::count(),
            'active_users' => User::where('status', 'active')->count(),
            'clubs' => Club::count(),
            'approved_clubs' => Club::where('status', 'approved')->count(),
            'pending_clubs' => Club::where('status', 'pending')->count(),
        ]]);
    }
}
