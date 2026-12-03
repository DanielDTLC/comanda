<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['xml', 'numeric_code'];

    protected function casts(): array
    {
        return ['status' => InvoiceStatus::class, 'issued_at' => 'datetime', 'authorized_at' => 'datetime'];
    }

    public function number(): string
    {
        return "{$this->establishment}-{$this->emission_point}-".$this->paddedSequential();
    }

    public function paddedSequential(): string
    {
        return str_pad((string) $this->sequential, 9, '0', STR_PAD_LEFT);
    }

    /** Datos que muestra la interfaz. */
    public function summary(): array
    {
        return ['number' => $this->number()] + $this->only(['mode', 'status', 'access_key', 'message', 'issued_at', 'authorized_at']);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
