<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitSlot extends Model
{
    protected $fillable = ['activity', 'starts_at', 'capacity'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'capacity' => 'integer'];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
