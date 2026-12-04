<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** La demostración queda con una sola sucursal. Si la segunda llegó a usarse, se oculta para conservar su historial. */
return new class extends Migration
{
    public function up(): void
    {
        $id = DB::table('branches')->where(['name' => 'Sucursal Norte', 'address' => 'Av. De los Shyris'])->value('id');
        if (! $id) {
            return;
        }

        foreach (['users', 'orders', 'payments', 'invoices', 'cash_closes', 'stock_movements'] as $table) {
            if (DB::table($table)->where('branch_id', $id)->exists()) {
                DB::table('branches')->where('id', $id)->update(['is_active' => false]);

                return;
            }
        }

        DB::table('branch_products')->where('branch_id', $id)->delete();
        DB::table('branches')->where('id', $id)->delete();
    }

    public function down(): void {}
};
