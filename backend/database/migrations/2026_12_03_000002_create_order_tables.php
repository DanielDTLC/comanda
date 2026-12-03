<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique(); // identificador en la API: no se puede adivinar
            $table->foreignId('customer_id')->constrained('users');
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('driver_id')->nullable()->constrained('users');
            $table->foreignId('coupon_id')->nullable()->constrained();
            $table->string('type', 10);           // DELIVERY | PICKUP
            $table->string('status', 15);
            $table->string('payment_method', 10); // CASH | CARD | TRANSFER
            $table->string('payment_status', 15);
            $table->json('delivery_address')->nullable(); // copia: no cambia si el cliente edita su direccion
            $table->decimal('distance_km', 6, 2)->nullable();
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('delivery_fee_cents')->default(0);
            $table->unsignedInteger('tax_cents');
            $table->unsignedInteger('total_cents');
            $table->string('notes', 500)->nullable();
            $table->string('idempotency_key', 100);
            $table->string('request_hash', 64);
            $table->timestamp('expires_at')->nullable(); // limite para pagar en linea
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'idempotency_key']);   // RN-02
            $table->index(['branch_id', 'status', 'created_at']); // tablero de cocina y caja
            $table->index(['customer_id', 'created_at']);         // mis pedidos
            $table->index(['driver_id', 'status']);               // mis entregas
            $table->index(['status', 'expires_at']);              // expiracion automatica
            $table->index(['status', 'delivered_at']);             // reportes
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->string('name');                      // copia del nombre y precio al comprar
            $table->unsignedInteger('unit_price_cents'); // incluye extras
            $table->unsignedInteger('quantity');
            $table->json('options')->nullable();
            $table->unsignedInteger('total_cents');
            $table->index('order_id');
            $table->index('product_id');
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained(); // null = sistema
            $table->string('from_status', 15)->nullable();
            $table->string('to_status', 15);
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('cash_closes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('counted_cents');
            $table->unsignedInteger('expected_cents')->default(0);
            $table->integer('difference_cents')->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained(); // un solo cobro, total, por pedido
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained(); // quien cobro; null = pasarela
            $table->foreignId('cash_close_id')->nullable()->constrained();
            $table->string('method', 10);
            $table->unsignedInteger('amount_cents');
            $table->string('reference', 100)->nullable()->unique(); // un comprobante no sirve para dos pedidos
            $table->timestamps();
            $table->index(['branch_id', 'method', 'cash_close_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('order_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->integer('quantity'); // negativo = salida
            $table->string('reason');
            $table->timestamp('created_at');
            $table->index(['branch_id', 'product_id', 'created_at']);
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->string('event', 15);
            $table->string('channel', 10);
            $table->string('recipient');
            $table->text('body');
            $table->string('status', 10);
            $table->timestamps();
            $table->unique(['order_id', 'event', 'channel']); // un reintento no duplica el mensaje
        });
    }

    public function down(): void
    {
        foreach (['notification_logs', 'stock_movements', 'payments', 'cash_closes', 'order_status_histories', 'order_items', 'orders'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
