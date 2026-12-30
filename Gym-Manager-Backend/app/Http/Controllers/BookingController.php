<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Club;
use App\Models\VisitSlot;
use App\Support\ClubAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController
{
    public function slots(Club $club): JsonResponse
    {
        abort_unless($club->status === 'approved', 404);

        return response()->json($club->slots()->where('starts_at', '>', now())->withCount($this->confirmedCount())
            ->orderBy('starts_at')->paginate(25));
    }

    public function addSlot(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate([
            'activity' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'capacity' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);
        $data['starts_at'] = Carbon::parse($data['starts_at'], $club->timezone)->utc();
        if ($data['starts_at']->isPast()) {
            throw ValidationException::withMessages(['starts_at' => 'وقت الزيارة يجب أن يكون في المستقبل.']);
        }
        try {
            $slot = $club->slots()->create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['starts_at' => 'يوجد موعد لنفس النشاط في هذا الوقت.']);
        }

        return response()->json(['data' => $slot], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(Booking::where('user_id', $request->user()->id)
            ->with('slot.club:id,name,timezone')->latest('id')->paginate(25));
    }

    public function ownerIndex(Request $request, Club $club): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);

        return response()->json(Booking::whereHas('slot', fn ($query) => $query->where('club_id', $club->id))
            ->with('slot')->latest('id')->paginate(25));
    }

    public function create(Request $request): JsonResponse
    {
        ClubAccess::member($request->user());
        $data = $request->validate(['slot_id' => ['required', 'integer', 'exists:visit_slots,id']]);
        $clubId = VisitSlot::whereKey($data['slot_id'])->value('club_id');
        $booking = DB::transaction(function () use ($request, $data, $clubId): Booking {
            $club = Club::lockForUpdate()->findOrFail($clubId);
            abort_unless($club->status === 'approved', 404);
            $slot = VisitSlot::lockForUpdate()->findOrFail($data['slot_id']);
            abort_if($slot->bookings()->where('user_id', $request->user()->id)
                ->whereIn('status', ['pending', 'confirmed'])->exists(), 409, 'لديك طلب لهذا الموعد بالفعل.');
            $this->ensureAvailable($slot);

            return $slot->bookings()->create(['user_id' => $request->user()->id, 'status' => 'pending']);
        }, 3);

        return response()->json(['data' => $booking], 201);
    }

    public function decide(Request $request, Club $club, Booking $booking): JsonResponse
    {
        ClubAccess::owner($request->user(), $club);
        $data = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'rejected', 'completed'])],
            'reason' => ['required_if:status,rejected', 'nullable', 'string', 'max:500'],
        ]);
        $booking = DB::transaction(function () use ($club, $booking, $data): Booking {
            $lockedClub = Club::lockForUpdate()->findOrFail($club->id);
            $slot = VisitSlot::where('club_id', $club->id)->lockForUpdate()->findOrFail($booking->visit_slot_id);
            $current = Booking::lockForUpdate()->findOrFail($booking->id);
            if ($data['status'] === 'completed') {
                abort_unless($current->status === 'confirmed' && $slot->starts_at->isPast(), 409);
            } else {
                abort_unless($current->status === 'pending', 409);
            }
            if ($data['status'] === 'confirmed') {
                abort_unless($lockedClub->status === 'approved', 409);
                $this->ensureAvailable($slot);
            }
            $current->update(['status' => $data['status'], 'decision_reason' => $data['reason'] ?? null]);

            return $current;
        }, 3);

        return response()->json(['data' => $booking]);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 404);
        $booking = DB::transaction(function () use ($booking): Booking {
            $slot = VisitSlot::lockForUpdate()->findOrFail($booking->visit_slot_id);
            $current = Booking::lockForUpdate()->findOrFail($booking->id);
            abort_unless($slot->starts_at->isFuture() && in_array($current->status, ['pending', 'confirmed'], true), 409);
            $current->update(['status' => 'cancelled']);

            return $current;
        }, 3);

        return response()->json(['data' => $booking]);
    }

    private function confirmedCount(): array
    {
        return ['bookings as confirmed_count' => fn ($query) => $query->where('status', 'confirmed')];
    }

    private function ensureAvailable(VisitSlot $slot): void
    {
        $confirmed = $slot->bookings()->where('status', 'confirmed')->count();
        if ($slot->starts_at->isFuture() && $confirmed < $slot->capacity) {
            return;
        }

        $alternatives = VisitSlot::where('club_id', $slot->club_id)->where('activity', $slot->activity)
            ->where('starts_at', '>', now())->whereKeyNot($slot->id)
            ->whereRaw('(SELECT COUNT(*) FROM bookings WHERE visit_slot_id = visit_slots.id AND status = ?) < capacity', ['confirmed'])
            ->orderBy('starts_at')->limit(10)->get();
        throw new HttpResponseException(response()->json([
            'message' => __('gym.visit_unavailable'), 'code' => 'slot_unavailable', 'alternatives' => $alternatives,
        ], 409));
    }
}
