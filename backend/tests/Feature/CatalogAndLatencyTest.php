<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\BranchProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogAndLatencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    public function test_menu_is_cached_but_availability_is_live(): void
    {
        $url = "/api/v1/branches/{$this->branch->id}/menu";
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.products.0.available', true);

        BranchProduct::query()->update(['stock' => 0]);
        DB::enableQueryLog();
        $this->getJson($url)->assertJsonPath('data.0.products.0.available', false);
        $this->assertCount(2, DB::getQueryLog(), 'con la cache caliente solo se consulta la sucursal y su disponibilidad');
    }

    public function test_editing_a_product_refreshes_the_menu(): void
    {
        $url = "/api/v1/branches/{$this->branch->id}/menu";
        $this->getJson($url);
        $this->actingAs($this->staff(UserRole::Admin))->putJson("/api/v1/admin/products/{$this->product->id}", ['price_cents' => 600])->assertOk();

        $this->getJson($url)->assertJsonPath('data.0.products.0.price_cents', 600);
    }

    public function test_unchanged_menu_answers_304(): void
    {
        $url = "/api/v1/branches/{$this->branch->id}/menu";
        $etag = $this->getJson($url)->headers->get('ETag');

        $this->getJson($url, ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_order_list_uses_the_same_queries_for_one_or_many(): void
    {
        $this->newOrder();
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->customer)->getJson('/api/v1/orders')->assertOk();

            return count(DB::getQueryLog());
        };
        $one = $count();
        $this->newOrder();
        $this->newOrder();

        $this->assertSame($one, $count());
    }

    public function test_health_and_timing_header(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ready')->assertHeader('Server-Timing');
        $this->artisan('app:warm')->assertSuccessful();
    }
}
