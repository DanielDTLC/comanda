<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\BranchProduct;
use App\Models\CashClose;
use App\Models\Order;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    /** Una ruta que olvida filtrar por sucursal: el aislamiento no puede depender de que cada consulta se acuerde. */
    private function unfilteredRoute(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant'])->group(function () {
            Route::get('api/probe', fn () => ['stock' => BranchProduct::pluck('branch_id'), 'closes' => CashClose::count(), 'orders' => Order::count()]);
            Route::post('api/probe/{branch}', fn (int $branch) => CashClose::create([
                'branch_id' => $branch, 'user_id' => auth()->id(), 'counted_cents' => 0, 'expected_cents' => 0, 'difference_cents' => 0,
            ]));
        });
    }

    private function closeIn(int $branchId): CashClose
    {
        return CashClose::create([
            'branch_id' => $branchId, 'user_id' => $this->staff(UserRole::Admin)->id, 'counted_cents' => 0, 'expected_cents' => 0, 'difference_cents' => 0,
        ]);
    }

    public function test_staff_only_reach_rows_of_their_branch_even_without_a_filter(): void
    {
        $this->unfilteredRoute();
        $other = $this->makeBranch(['name' => 'Otra']);
        BranchProduct::create(['branch_id' => $other->id, 'product_id' => $this->product->id, 'stock' => 3]);
        $this->closeIn($this->branch->id);
        $this->newOrder();

        $this->actingAs($this->staff(UserRole::Cashier))->getJson('/api/probe')
            ->assertExactJson(['stock' => [$this->branch->id], 'closes' => 1, 'orders' => 1]);
        $this->actingAs($this->staff(UserRole::Cashier, $other))->getJson('/api/probe')
            ->assertExactJson(['stock' => [$other->id], 'closes' => 0, 'orders' => 0]);
        $this->actingAs($this->staff(UserRole::Admin))->getJson('/api/probe')->assertJsonCount(2, 'stock');
        $this->assertNull(app(Tenant::class)->branchId); // no pasa a la siguiente petición
    }

    public function test_staff_cannot_write_in_another_branch(): void
    {
        $this->unfilteredRoute();
        $other = $this->makeBranch(['name' => 'Otra']);
        $this->actingAs($this->staff(UserRole::Cashier));

        $this->postJson("/api/probe/{$other->id}")->assertForbidden()->assertJsonPath('code', 'OTHER_BRANCH');
        $this->postJson("/api/probe/{$this->branch->id}")->assertCreated();
        $this->assertSame(1, CashClose::count());
    }

    public function test_route_models_of_another_branch_are_not_found(): void
    {
        $close = $this->closeIn($this->makeBranch(['name' => 'Otra'])->id);

        $this->actingAs($this->staff(UserRole::Cashier))->get("/api/v1/admin/cash-closes/{$close->id}/pdf")->assertNotFound();
        $this->actingAs($this->staff(UserRole::Admin))->get("/api/v1/admin/cash-closes/{$close->id}/pdf")->assertOk();
    }

    public function test_staff_without_a_branch_are_rejected(): void
    {
        $user = $this->staff(UserRole::Cashier);
        User::whereKey($user->id)->update(['branch_id' => null]);

        $this->actingAs($user->fresh())->getJson('/api/v1/orders')->assertForbidden()->assertJsonPath('code', 'NO_BRANCH');
    }
}
