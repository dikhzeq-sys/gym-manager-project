<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

class ReadinessController
{
    public function __invoke(): JsonResponse
    {
        try {
            $ready = Schema::hasTable('users');
        } catch (QueryException) {
            $ready = false;
        }

        return response()->json(['status' => $ready ? 'ready' : 'not_ready'], $ready ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
