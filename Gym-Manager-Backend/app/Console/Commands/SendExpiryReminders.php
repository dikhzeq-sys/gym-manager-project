<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendExpiryReminders extends Command
{
    protected $signature = 'gym:send-expiry-reminders';

    protected $description = 'Record due Gym Manager expiry reminders';

    public function handle(): int
    {
        $now = now()->startOfSecond();
        Subscription::where('starts_at', '<=', $now)->whereBetween('ends_at', [$now, $now->copy()->addDays(7)])
            ->chunkById(200, function ($subscriptions) use ($now): void {
                foreach ($subscriptions as $candidate) {
                    DB::transaction(function () use ($candidate, $now): void {
                        $member = User::lockForUpdate()->findOrFail($candidate->user_id);
                        $subscription = Subscription::lockForUpdate()->findOrFail($candidate->id);
                        if ($member->status !== 'active' || $subscription->ends_at->lte($now)) {
                            return;
                        }

                        $days = $subscription->ends_at->subDay()->lte($now) ? 1 : 7;
                        $due = $subscription->ends_at->subDays($days);
                        $hasRenewal = Subscription::where('user_id', $member->id)->where('club_id', $subscription->club_id)
                            ->where('starts_at', '>=', $subscription->ends_at)->exists();
                        if ($due->gt($now) || $hasRenewal) {
                            return;
                        }

                        DB::table('expiry_notifications')->insertOrIgnore([
                            'subscription_id' => $subscription->id, 'user_id' => $member->id, 'days_before' => $days,
                            'due_at' => $due, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }, 3);
                }
            });

        return self::SUCCESS;
    }
}
