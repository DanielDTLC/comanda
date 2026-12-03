<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['min_subtotal_cents' => 0, 'used_count' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function discountFor(int $subtotalCents): int
    {
        $discount = $this->type === 'PERCENT' ? (int) round($subtotalCents * $this->value / 100) : $this->value;

        return min($discount, $subtotalCents);
    }
}
