<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessAndAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    public function test_register_login_and_logout(): void
    {
        $new = ['name' => 'Ana', 'email' => 'ana@test.com', 'phone' => '099', 'password' => 'Clave1234', 'role' => 'ADMIN'];
        $this->postJson('/api/v1/auth/register', $new)->assertCreated()->assertJsonPath('user.role', 'CUSTOMER'); // no puede darse un rol

        $token = $this->postJson('/api/v1/auth/login', $new)->assertOk()->json('token');
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.email', 'ana@test.com');
        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer {$token}"])->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
    }

    public function test_login_is_rate_limited(): void
    {
        $bad = ['email' => $this->customer->email, 'password' => 'mala'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', $bad)->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/login', $bad)->assertStatus(429);
    }

    public function test_every_private_route_rejects_anonymous_users(): void
    {
        $public = ['health', 'auth.register', 'auth.login', 'payments.webhook', 'payments.payphone.return', 'branches.index', 'branches.menu'];
        foreach ($this->app['router']->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/') && ! in_array($route->getName(), $public, true)) {
                $this->json($route->methods()[0], '/'.preg_replace('/\{\w+\}/', '1', $route->uri()))
                    ->assertUnauthorized();
            }
        }
    }

    public function test_only_admin_manages_the_catalog(): void
    {
        $body = ['category_id' => $this->product->category_id, 'name' => 'Nueva', 'price_cents' => 300, 'options' => [['name' => 'Extra', 'price_cents' => 50]]];
        foreach ([$this->customer, $this->staff(UserRole::Cashier), $this->staff(UserRole::Auditor)] as $user) {
            $this->actingAs($user)->postJson('/api/v1/admin/products', $body)->assertForbidden();
        }
        $this->actingAs($this->staff(UserRole::Admin))->postJson('/api/v1/admin/products', $body)->assertCreated()->assertJsonPath('data.options.0.name', 'Extra');
    }

    public function test_deactivating_staff_closes_their_sessions(): void
    {
        $cashier = $this->staff(UserRole::Cashier);
        $cashier->createToken('api');
        $admin = $this->staff(UserRole::Admin);

        $this->actingAs($admin)->putJson("/api/v1/admin/staff/{$cashier->id}", ['is_active' => false])->assertOk();
        $this->assertSame(0, $cashier->tokens()->count());
        $this->putJson("/api/v1/admin/staff/{$admin->id}", ['is_active' => false])->assertStatus(409);
    }

    public function test_admin_creates_branch_category_coupon_and_staff(): void
    {
        $this->actingAs($this->staff(UserRole::Admin));
        $branch = $this->postJson('/api/v1/admin/branches', [
            'name' => 'Sur', 'address' => 'X', 'lat' => -0.3, 'lng' => -78.5, 'opens_at' => '09:00', 'closes_at' => '21:00',
            'delivery_radius_km' => 4, 'delivery_base_cents' => 100, 'delivery_per_km_cents' => 30,
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/categories', ['name' => 'Postres'])->assertCreated();
        $this->postJson('/api/v1/admin/coupons', ['code' => 'mega', 'type' => 'PERCENT', 'value' => 120])->assertStatus(422);
        $this->postJson('/api/v1/admin/coupons', ['code' => 'mega', 'type' => 'PERCENT', 'value' => 20])->assertCreated()->assertJsonPath('data.code', 'MEGA');
        $staff = ['name' => 'Leo', 'email' => 'leo@test.com', 'password' => 'Clave1234', 'role' => 'DRIVER'];
        $this->postJson('/api/v1/admin/staff', $staff)->assertStatus(422);
        $this->postJson('/api/v1/admin/staff', $staff + ['branch_id' => $branch])->assertCreated();
        $this->assertSame(UserRole::Driver, User::where('email', 'leo@test.com')->sole()->role);
        foreach (['products', 'categories', 'branches', 'coupons', 'staff', 'audit'] as $list) {
            $this->getJson("/api/v1/admin/{$list}")->assertOk();
        }
    }

    public function test_inventory_adjustments_stay_in_the_own_branch_and_never_go_negative(): void
    {
        $other = $this->makeBranch(['name' => 'Norte']);
        $this->actingAs($this->staff(UserRole::Kitchen));
        $url = '/api/v1/admin/inventory/adjust';
        $base = ['product_id' => $this->product->id, 'reason' => 'Compra', 'branch_id' => $other->id];

        $this->postJson($url, $base + ['quantity' => 5])->assertOk()->assertJsonPath('data.stock', 15)->assertJsonPath('data.branch_id', $this->branch->id);
        $this->postJson($url, $base + ['quantity' => -16])->assertStatus(409);
        $this->getJson('/api/v1/admin/inventory?low=1')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, StockMovement::count());
    }

    public function test_sales_report_adds_up(): void
    {
        $admin = $this->staff(UserRole::Admin);
        $order = $this->newOrder(['type' => 'PICKUP']);
        $this->newOrder(); // sin entregar: no cuenta
        foreach (['CONFIRMED', 'PREPARING', 'READY', 'DELIVERED'] as $status) {
            $this->move($order, $status, $admin);
        }
        $today = now(config('delivery.timezone'))->toDateString();

        $this->getJson("/api/v1/admin/reports/sales?from={$today}&to={$today}")->assertOk()
            ->assertJsonPath('data.orders', 1)->assertJsonPath('data.total_cents', $order->total_cents)
            ->assertJsonPath('data.top_products.0.name', 'Clásica');
    }

    public function test_changes_are_audited_without_their_content(): void
    {
        $this->actingAs($this->customer)->postJson('/api/v1/addresses', ['label' => 'Oficina', 'line' => 'Secreta 123', 'lat' => -0.2, 'lng' => -78.4])->assertCreated();

        $log = AuditLog::sole();
        $this->assertSame(['addresses.store', 201, $this->customer->id], [$log->action, $log->status_code, $log->user_id]);
        $this->assertStringNotContainsString('Secreta', $log->toJson());
    }
}
