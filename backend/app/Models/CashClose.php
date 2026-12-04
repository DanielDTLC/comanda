<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashClose extends Model
{
    protected $guarded = ['id'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Cobros en efectivo que este cierre incluyó. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function number(): string
    {
        return 'CIE-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function summary(): array
    {
        return $this->only(['id', 'counted_cents', 'expected_cents', 'difference_cents', 'notes', 'created_at'])
            + ['number' => $this->number(), 'user_name' => $this->user->name, 'payments_count' => $this->payments_count];
    }
}
