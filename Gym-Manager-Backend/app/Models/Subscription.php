<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $appends = ['status'];

    protected $hidden = ['request_key'];

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'amount_minor' => 'integer'];
    }

    protected function status(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            $this->starts_at === null => 'pending_payment',
            $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at->isFuture() => 'active',
            default => 'expired',
        });
    }
}
