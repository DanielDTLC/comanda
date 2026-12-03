<?php

namespace Tests;

use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected Branch $branch;

    protected Product $product;

    protected User $customer;

    protected Address $address;

    /** La API usa tokens: por defecto se inicia sesion con ese guard. */
    public function actingAs(Authenticatable $user, $guard = 'sanctum')
    {
        return parent::actingAs($user, $guard);
    }

    /** Una sucursal abierta, un producto de $5.50 con un extra de $0.75, 10 unidades y un cliente cerca. */
    protected function setUpShop(int $stock = 10): void
    {
        $this->branch = $this->makeBranch();
        $category = Category::create(['name' => 'Hamburguesas']);
        $this->product = $category->products()->create(['name' => 'Clásica', 'price_cents' => 550]);
        $this->product->options()->create(['name' => 'Queso', 'price_cents' => 75]);
        BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->product->id, 'stock' => $stock]);
        $this->customer = User::factory()->create(['phone' => '0991112222']);
        $this->address = $this->customer->addresses()->create(['label' => 'Casa', 'line' => 'Calle 1', 'lat' => -0.20, 'lng' => -78.49]);
    }

    protected function makeBranch(array $attributes = []): Branch
    {
        return Branch::create($attributes + [
            'name' => 'Centro', 'address' => 'Av. 1', 'lat' => -0.20, 'lng' => -78.49, 'opens_at' => '00:00', 'closes_at' => '24:00',
            'delivery_radius_km' => 6, 'delivery_base_cents' => 150, 'delivery_per_km_cents' => 35,
        ])->refresh();
    }

    protected function staff(UserRole $role, ?Branch $branch = null): User
    {
        return User::factory()->create(['role' => $role, 'branch_id' => $role->isBranchStaff() ? ($branch ?? $this->branch)->id : null]);
    }

    protected function payload(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => $this->branch->id, 'type' => 'DELIVERY', 'address_id' => $this->address->id, 'payment_method' => 'CASH',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ];
    }

    protected function placeOrder(array $overrides = [], ?string $key = null): TestResponse
    {
        return $this->actingAs($this->customer)->postJson('/api/v1/orders', $this->payload($overrides), ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    protected function newOrder(array $overrides = []): Order
    {
        return Order::where('public_id', $this->placeOrder($overrides)->assertCreated()->json('data.id'))->sole();
    }

    protected function move(Order $order, string $status, User $actor, ?string $reason = 'motivo'): TestResponse
    {
        return $this->actingAs($actor)->postJson("/api/v1/orders/{$order->public_id}/status", compact('status', 'reason'));
    }

    protected function stock(): int
    {
        return BranchProduct::where('product_id', $this->product->id)->value('stock');
    }
}
