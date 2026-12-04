<?php

namespace Tests\Feature;

use App\Models\BranchProduct;
use App\Models\CashClose;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_closes_load_once_and_leave_existing_data_alone(): void
    {
        $this->seed();
        $this->assertSame(9, CashClose::count());
        foreach (CashClose::all() as $close) {
            $this->assertSame((int) $close->payments()->sum('amount_cents'), $close->expected_cents);
            $this->assertSame($close->expected_cents + $close->difference_cents, $close->counted_cents);
        }
        $state = fn () => [Order::count(), (int) BranchProduct::sum('stock'), CashClose::count(), Payment::where('method', 'CASH')->whereNull('cash_close_id')->count()];
        $before = $state();
        $this->assertGreaterThan(0, $before[3]); // queda efectivo por cerrar

        $this->artisan('demo:seed')->assertSuccessful();
        $this->assertSame($before, $state());
    }
}
