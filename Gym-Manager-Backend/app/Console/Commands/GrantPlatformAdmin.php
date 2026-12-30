<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GrantPlatformAdmin extends Command
{
    protected $signature = 'gym:grant-admin {email : Registered account email}';

    protected $description = 'Grant platform administrator access from the trusted server console';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $changed = DB::transaction(function () use ($email): bool {
            $user = User::where('email', $email)->where('status', 'active')->lockForUpdate()->first();
            if (! $user) {
                return false;
            }
            if ($user->role !== 'admin') {
                $user->forceFill(['role' => 'admin'])->save();
                Audit::record(null, 'account.change_role', 'user', $user->id, 'admin');
            }

            return true;
        });
        if (! $changed) {
            $this->error('An active account with this email was not found.');

            return self::FAILURE;
        }
        $this->info('Platform administrator access is active.');

        return self::SUCCESS;
    }
}
