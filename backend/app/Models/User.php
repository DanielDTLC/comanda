<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'phone', 'role', 'branch_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    protected $attributes = ['role' => 'CUSTOMER', 'is_active' => true];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'role' => UserRole::class, 'is_active' => 'boolean'];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** Pedidos que reparte (solo rol DRIVER). */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Order::class, 'driver_id');
    }
}
