<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin\BranchController;
use App\Http\Controllers\Api\Admin\CashCloseController;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\CouponController;
use App\Http\Controllers\Api\Admin\InventoryController;
use App\Http\Controllers\Api\Admin\ProductController;
use App\Http\Controllers\Api\Admin\ReportController;
use App\Http\Controllers\Api\Admin\StaffController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CardPaymentController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

// ---------- Publicas ----------
Route::get('health', HealthController::class)->name('health');
Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:login')->name('auth.register');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
Route::post('payments/webhook', PaymentWebhookController::class)->name('payments.webhook');
Route::get('payments/payphone/return', [CardPaymentController::class, 'return'])->name('payments.payphone.return');

Route::middleware('cache.headers:public;max_age=15;etag')->group(function () {
    Route::get('branches', [CatalogController::class, 'branches'])->name('branches.index');
    Route::get('branches/{branch}/menu', [CatalogController::class, 'menu'])->whereNumber('branch')->name('branches.menu');
});

// Autenticación y, enseguida, aislamiento por sucursal. El rol se comprueba en cada ruta.
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // ---------- Cliente ----------
    Route::middleware('role:CUSTOMER')->group(function () {
        Route::apiResource('addresses', AddressController::class)->only(['index', 'store', 'destroy']);
        Route::post('orders/quote', [OrderController::class, 'quote'])->name('orders.quote');
        Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:orders')->name('orders.store');
    });

    // ---------- Pedidos: cada rol ve y cambia solo lo que le corresponde ----------
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{order}/status', [OrderController::class, 'transition'])->name('orders.status');
    // Mismas acciones con los nombres que usa la guía de la asignatura
    Route::post('pedidos', [OrderController::class, 'store'])->middleware(['role:CUSTOMER', 'throttle:orders'])->name('pedidos.store');
    Route::put('pedidos/{order}/estado', [OrderController::class, 'transition'])->name('pedidos.estado');

    Route::post('orders/{order}/claim', [OrderController::class, 'claim'])->middleware('role:DRIVER')->name('orders.claim');
    Route::get('orders/{order}/drivers', [OrderController::class, 'drivers'])->middleware('role:ADMIN,CASHIER')->name('orders.drivers');
    Route::post('orders/{order}/assign', [OrderController::class, 'assign'])->middleware('role:ADMIN,CASHIER')->name('orders.assign');
    Route::post('orders/{order}/transfer', [OrderController::class, 'confirmTransfer'])->middleware('role:ADMIN,CASHIER')->name('orders.transfer');
    Route::post('orders/{order}/refund', [OrderController::class, 'refund'])->middleware('role:ADMIN')->name('orders.refund');

    Route::post('orders/{order}/pay', [CardPaymentController::class, 'start'])->middleware(['role:CUSTOMER', 'throttle:orders'])->name('orders.pay');
    Route::get('orders/{order}/invoice', [InvoiceController::class, 'show'])->name('orders.invoice');

    if (app()->environment('local', 'testing')) {
        Route::post('orders/{order}/simulate-payment', [OrderController::class, 'simulatePayment'])->middleware('role:CUSTOMER')->name('orders.simulate-payment');
    }

    // ---------- Gestion ----------
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('role:ADMIN')->group(function () {
            Route::apiResource('products', ProductController::class)->except('show');
            Route::apiResource('categories', CategoryController::class)->only(['index', 'store', 'update']);
            Route::apiResource('branches', BranchController::class)->only(['index', 'store', 'update']);
            Route::apiResource('coupons', CouponController::class)->only(['index', 'store', 'update']);
            Route::apiResource('staff', StaffController::class)->only(['index', 'store', 'update'])->parameters(['staff' => 'user']);
        });

        Route::get('inventory', [InventoryController::class, 'index'])->middleware('role:ADMIN,AUDITOR,CASHIER,KITCHEN')->name('inventory.index');
        Route::get('inventory/movements', [InventoryController::class, 'movements'])->middleware('role:ADMIN,AUDITOR')->name('inventory.movements');
        Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->middleware('role:ADMIN,KITCHEN')->name('inventory.adjust');

        Route::post('cash-closes', [CashCloseController::class, 'store'])->middleware('role:ADMIN,CASHIER')->name('cash.store');
        Route::get('cash-closes', [CashCloseController::class, 'index'])->middleware('role:ADMIN,AUDITOR,CASHIER')->name('cash.index');
        Route::get('cash-closes/{close}/pdf', [CashCloseController::class, 'pdf'])->middleware('role:ADMIN,AUDITOR,CASHIER')->name('cash.pdf');

        Route::get('invoices', [InvoiceController::class, 'index'])->middleware('role:ADMIN,AUDITOR,CASHIER')->name('invoices.index');
        Route::post('invoices/{invoice}/retry', [InvoiceController::class, 'retry'])->middleware('role:ADMIN')->name('invoices.retry');

        Route::get('reports/sales', [ReportController::class, 'sales'])->middleware('role:ADMIN,AUDITOR')->name('reports.sales');
        Route::get('audit', [ReportController::class, 'audit'])->middleware('role:ADMIN,AUDITOR')->name('audit.index');
    });
});
