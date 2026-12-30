<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpiryNotificationController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(DB::table('expiry_notifications')->where('user_id', $request->user()->id)
            ->orderByDesc('id')->paginate(25));
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        $query = DB::table('expiry_notifications')->where('user_id', $request->user()->id)->where('id', $notification);
        abort_unless((clone $query)->exists(), 404);
        (clone $query)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['data' => $query->first()]);
    }
}
