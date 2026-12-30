<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Support\Audit;
use App\Support\ClubAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClubController
{
    private const PUBLIC_FIELDS = ['id', 'name', 'city', 'district', 'address', 'description', 'facilities', 'hours', 'latitude', 'longitude', 'timezone'];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'], 'city' => ['sometimes', 'string', 'max:120'],
            'district' => ['sometimes', 'string', 'max:120'],
            'latitude' => ['required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'numeric', 'between:-180,180'],
        ]);
        $clubs = Club::query()->where('status', 'approved')->select(self::PUBLIC_FIELDS);
        foreach (['city', 'district'] as $field) {
            if (isset($filters[$field])) {
                $clubs->where($field, $filters[$field]);
            }
        }
        if (isset($filters['q'])) {
            $clubs->where('name', 'like', '%'.$filters['q'].'%');
        }
        if (isset($filters['latitude'], $filters['longitude'])) {
            $clubs->whereNotNull('latitude')->whereNotNull('longitude')->orderBy('distance_km');
            if (DB::connection()->getDriverName() === 'sqlite') {
                DB::connection()->getPdo()->sqliteCreateFunction('gym_distance', function (float $lat, float $lon, float $targetLat, float $targetLon): float {
                    $haversine = sin(deg2rad($lat - $targetLat) / 2) ** 2
                        + cos(deg2rad($lat)) * cos(deg2rad($targetLat)) * sin(deg2rad($lon - $targetLon) / 2) ** 2;

                    return 12742 * asin(sqrt(min(1, $haversine)));
                }, 4);
                $clubs->selectRaw('gym_distance(latitude, longitude, ?, ?) AS distance_km', [$filters['latitude'], $filters['longitude']]);
            } else {
                $clubs->selectRaw(
                    '12742 * ASIN(SQRT(LEAST(1, POWER(SIN(RADIANS(latitude - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(latitude)) * POWER(SIN(RADIANS(longitude - ?) / 2), 2)))) AS distance_km',
                    [$filters['latitude'], $filters['latitude'], $filters['longitude']]
                );
            }
        }

        return response()->json($clubs->orderBy('name')->orderBy('id')->paginate(25));
    }

    public function show(Club $club): JsonResponse
    {
        abort_unless($club->status === 'approved', 404);

        return response()->json(['data' => $club->only(self::PUBLIC_FIELDS)]);
    }

    public function requestPublication(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['member', 'owner'], true), 403);
        $data = $this->validateDetails($request);
        $club = Club::create($data + ['owner_id' => $request->user()->id]);

        return response()->json(['data' => $club->refresh()], 201);
    }

    public function owned(Request $request): JsonResponse
    {
        return response()->json(Club::where('owner_id', $request->user()->id)->latest('id')->paginate(25));
    }

    public function update(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $club->update($this->validateDetails($request, true));

        return response()->json(['data' => $club]);
    }

    public function moderationQueue(Request $request): JsonResponse
    {
        ClubAccess::admin($request->user());

        return response()->json(Club::query()->latest('id')->paginate(25));
    }

    public function moderate(Request $request, Club $club): JsonResponse
    {
        ClubAccess::admin($request->user());
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])],
            'reason' => ['required_if:status,rejected,suspended', 'nullable', 'string', 'max:500'],
        ]);
        $club = DB::transaction(function () use ($request, $club, $data): Club {
            $locked = Club::lockForUpdate()->findOrFail($club->id);
            $transitions = ['pending' => ['approved', 'rejected'], 'approved' => ['suspended'], 'suspended' => ['approved']];
            abort_unless(in_array($data['status'], $transitions[$locked->status] ?? [], true), 409);
            $locked->update(['status' => $data['status'], 'decision_reason' => $data['reason'] ?? null]);
            Audit::record($request->user()->id, 'club.moderate', 'club', $locked->id, $locked->status);

            return $locked;
        });

        return response()->json(['data' => $club]);
    }

    private function validateDetails(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'name' => [...$required, 'string', 'max:150'], 'city' => [...$required, 'string', 'max:120'],
            'address' => [...$required, 'string', 'max:255'], 'timezone' => [...$required, 'timezone'],
            'district' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'facilities' => ['sometimes', 'array', 'max:30'], 'facilities.*' => ['string', 'max:120'],
            'hours' => ['sometimes', 'array', 'max:7'], 'hours.*' => ['string', 'max:100'],
            'latitude' => ['required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'numeric', 'between:-180,180'],
        ]);
    }
}
