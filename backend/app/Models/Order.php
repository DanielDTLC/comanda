<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => OrderType::class,
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'delivery_address' => 'array',
            'billing' => 'array',
            'tax_rate' => 'integer',
            'distance_km' => 'float',
            'expires_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function number(): string
    {
        return 'PED-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /** Pedidos que cada usuario puede ver. Lo usan el listado y la politica, asi no pueden discrepar. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        match ($user->role) {
            UserRole::Admin, UserRole::Auditor => null,
            UserRole::Cashier, UserRole::Kitchen => $q->where('branch_id', $user->branch_id),
            UserRole::Driver => $q->where(fn (Builder $w) => $w
                ->where('driver_id', $user->id)
                ->orWhere(fn (Builder $free) => $free->availableForDrivers($user->branch_id))),
            UserRole::Customer => $q->where('customer_id', $user->id),
        };
    }

    /** Pedidos listos que ningun repartidor ha tomado. */
    public function scopeAvailableForDrivers(Builder $q, ?int $branchId): void
    {
        $q->where('branch_id', $branchId)
            ->whereNull('driver_id')
            ->where('type', OrderType::Delivery)
            ->where('status', OrderStatus::Ready);
    }
}
