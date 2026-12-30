<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Plan;
use App\Support\ClubAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController
{
    public function published(Club $club): JsonResponse
    {
        abort_unless($club->status === 'approved', 404);

        return response()->json(Plan::where('club_id', $club->id)->where('published', true)->orderBy('id')->paginate(25));
    }

    public function owned(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);

        return response()->json(Plan::where('club_id', $club->id)->orderBy('id')->paginate(25));
    }

    public function store(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $plan = Plan::create($this->validated($request) + ['club_id' => $club->id]);

        return response()->json(['data' => $plan->refresh()], 201);
    }

    public function update(Request $request, Club $club, Plan $plan): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        abort_unless($plan->club_id === $club->id, 404);
        $plan->update($this->validated($request, true));

        return response()->json(['data' => $plan]);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'name' => [...$required, 'string', 'max:140'],
            'amount_minor' => [...$required, 'integer', 'min:1', 'max:100000000'],
            'currency' => [...$required, 'regex:/^[A-Z]{3}$/D'],
            'duration_days' => [...$required, 'integer', 'min:1', 'max:3650'],
            'features' => ['sometimes', 'array', 'max:30'], 'features.*' => ['string', 'max:140'],
            'published' => ['sometimes', 'boolean'],
        ]);
    }
}
