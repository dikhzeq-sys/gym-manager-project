<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['reference', 'amount_minor', 'currency', 'status', 'receipt_number'];

    protected $hidden = ['checkout_url'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
