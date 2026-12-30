<?php

namespace App\Support;

use App\Models\Club;
use App\Models\User;

final class ClubAccess
{
    public static function owner(User $user, Club $club): void
    {
        abort_unless($club->owner_id === $user->id && $user->status === 'active', 403, __('gym.forbidden'));
    }

    public static function admin(User $user): void
    {
        abort_unless($user->role === 'admin' && $user->status === 'active', 403, __('gym.forbidden'));
    }

    public static function member(User $user): void
    {
        abort_unless($user->role === 'member' && $user->status === 'active', 403, __('gym.forbidden'));
    }
}
