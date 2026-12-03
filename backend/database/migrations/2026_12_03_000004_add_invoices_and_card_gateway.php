<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('sri_establishment', 3)->nullable(); // 001, 002... como consta en el RUC
            $table->string('sri_emission_point', 3)->default('001');
            $table->unique(['sri_establishment', 'sri_emission_point']);
        });
        foreach (DB::table('branches')->pluck('id') as $id) {
            DB::table('branches')->where('id', $id)->update(['sri_establishment' => str_pad((string) $id, 3, '0', STR_PAD_LEFT)]);
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->json('billing')->nullable(); // null = consumidor final
            $table->unsignedTinyInteger('tax_rate')->default(15); // la tarifa con que se calculo, aunque despues cambie
        });

        Schema::table('payments', fn (Blueprint $table) => $table->string('card_type', 10)->nullable()); // Credit | Debit

        // Cada intento de pago en la pasarela. Un pedido puede tener varios, pero solo un cobro en "payments".
        Schema::create('card_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->string('client_tx_id', 20)->unique();
            $table->string('transaction_id', 30)->nullable();
            $table->string('status', 10)->default('PREPARED'); // PREPARED | APPROVED | DECLINED
            $table->timestamps();
            $table->index('order_id');
        });

        Schema::table('notification_logs', fn (Blueprint $table) => $table->string('error')->nullable());

        // Numeracion sin saltos por punto de emision y ambiente
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('establishment', 3);
            $table->string('emission_point', 3);
            $table->string('mode', 10);
            $table->unsignedInteger('last')->default(0);
            $table->unique(['establishment', 'emission_point', 'mode']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained(); // una factura por pedido
            $table->foreignId('branch_id')->constrained();
            $table->string('mode', 10); // demo | pruebas | produccion
            $table->string('establishment', 3);
            $table->string('emission_point', 3);
            $table->unsignedInteger('sequential');
            $table->string('numeric_code', 8);
            $table->string('access_key', 49)->nullable()->unique();
            $table->string('buyer_id_type', 2);
            $table->string('buyer_id', 20);
            $table->string('buyer_name', 300);
            $table->string('buyer_email')->nullable();
            $table->string('status', 10); // ver InvoiceStatus
            $table->text('xml')->nullable(); // firmado
            $table->text('message')->nullable(); // ultima respuesta o error
            $table->timestamp('issued_at');
            $table->timestamp('authorized_at')->nullable();
            $table->timestamps();
            $table->unique(['establishment', 'emission_point', 'mode', 'sequential']);
            $table->index(['status', 'updated_at']);
            $table->index(['branch_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('card_attempts');
        Schema::table('notification_logs', fn (Blueprint $table) => $table->dropColumn('error'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('card_type'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['billing', 'tax_rate']));
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique(['sri_establishment', 'sri_emission_point']);
            $table->dropColumn(['sri_establishment', 'sri_emission_point']);
        });
    }
};
