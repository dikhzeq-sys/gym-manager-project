<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Club extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['facilities' => 'array', 'hours' => 'array', 'latitude' => 'float', 'longitude' => 'float'];
    }

    public function slots(): HasMany
    {
        return $this->hasMany(VisitSlot::class);
    }
}
