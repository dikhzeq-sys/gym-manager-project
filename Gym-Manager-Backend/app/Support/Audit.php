<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function record(?int $actor, string $action, string $type, int $id, string $outcome): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $actor, 'action' => $action, 'subject_type' => $type,
            'subject_id' => $id, 'outcome' => $outcome,
        ]);
    }
}
