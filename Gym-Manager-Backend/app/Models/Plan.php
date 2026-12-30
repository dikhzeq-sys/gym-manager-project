<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = ['club_id', 'name', 'amount_minor', 'currency', 'duration_days', 'features', 'published'];

    protected function casts(): array
    {
        return ['features' => 'array', 'published' => 'boolean', 'amount_minor' => 'integer'];
    }
}
