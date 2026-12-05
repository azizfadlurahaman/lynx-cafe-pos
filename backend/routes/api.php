<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardAndReportController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\KitchenController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PublicOrderController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\TableController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Health check untuk indikator online/offline Flutter & monitoring
    Route::get('/health', fn () => response()->json([
        'success' => true,
        'app' => 'LYNX.id Cafe POS API',
        'server_time' => now()->toIso8601String(),
        'timezone' => config('app.timezone'),
    ]));

    // Autentikasi
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');

    // Public Customer QR Self-Ordering (Tanpa Login)
    Route::prefix('public')->group(function () {
        Route::get('/tables/{token}', [PublicOrderController::class, 'resolveTable']);
        Route::post('/tables/{token}/checkout', [PublicOrderController::class, 'checkout']);
        Route::get('/orders/{orderNumber}', [PublicOrderController::class, 'trackOrder']);
        Route::get('/payments/{paymentUuid}/status', [PaymentWebhookController::class, 'checkStatus']);
        Route::get('/payments/{paymentUuid}/qris-image', [PublicOrderController::class, 'qrisImage']);
        Route::post('/payments/{paymentUuid}/sandbox-simulate', [PaymentWebhookController::class, 'sandboxSimulate']);
    });

    // Midtrans Server-to-Server Webhook (Idempotent & Signature Verified)
    Route::post('/webhooks/midtrans', [PaymentWebhookController::class, 'midtransNotification']);

    // Rute Terautentikasi (Sanctum + RBAC)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Dashboard
        Route::get('/dashboard', [DashboardAndReportController::class, 'dashboard'])
            ->middleware('permission:dashboard.view');

        // Katalog (Dibaca oleh semua role staf, dikelola oleh Admin/Super Admin)
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/categories/{category}', [CategoryController::class, 'show']);
        Route::middleware('permission:categories.manage')->group(function () {
            Route::post('/categories', [CategoryController::class, 'store']);
            Route::match(['put', 'patch', 'post'], '/categories/{category}', [CategoryController::class, 'update']);
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);
        });

        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::middleware('permission:products.manage')->group(function () {
            Route::post('/products', [ProductController::class, 'store']);
            Route::match(['put', 'patch', 'post'], '/products/{product}', [ProductController::class, 'update']);
            Route::post('/products/{product}/toggle-availability', [ProductController::class, 'toggleAvailability']);
            Route::delete('/products/{product}', [ProductController::class, 'destroy']);
        });

        // Manajemen Meja & QR Code
        Route::get('/tables', [TableController::class, 'index']);
        Route::get('/tables/{table}', [TableController::class, 'show']);
        Route::get('/tables/{table}/qr-image', [TableController::class, 'qrImage']);
        Route::get('/tables/{table}/qr-pdf', [TableController::class, 'qrPdf']);
        Route::middleware('permission:tables.manage')->group(function () {
            Route::post('/tables', [TableController::class, 'store']);
            Route::match(['put', 'patch'], '/tables/{table}', [TableController::class, 'update']);
            Route::post('/tables/{table}/regenerate-qr', [TableController::class, 'regenerateQr']);
            Route::delete('/tables/{table}', [TableController::class, 'destroy']);
        });

        // POS Kasir & Transaksi
        Route::get('/transactions', [TransactionController::class, 'index'])
            ->middleware('permission:orders.manage');
        Route::post('/transactions', [TransactionController::class, 'store'])
            ->middleware('permission:pos.operate');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])
            ->middleware('permission:orders.manage');
        Route::get('/transactions/{transaction}/receipt-pdf', [TransactionController::class, 'receiptPdf'])
            ->middleware('permission:orders.manage');
        Route::post('/transactions/{transaction}/refund', [TransactionController::class, 'refund'])
            ->middleware('permission:payments.manage');

        // Kitchen Display System (KDS)
        Route::get('/kitchen/orders', [KitchenController::class, 'index'])
            ->middleware('permission:kitchen.operate');
        Route::patch('/kitchen/orders/{order}/status', [KitchenController::class, 'updateStatus'])
            ->middleware('permission:kitchen.operate');

        // Offline-First Sinkronisasi
        Route::middleware('permission:sync.operate')->group(function () {
            Route::get('/sync/catalog', [SyncController::class, 'pullCatalog']);
            Route::post('/sync/upload', [SyncController::class, 'uploadBatch']);
            Route::get('/sync/logs', [SyncController::class, 'logs']);
            Route::post('/sync/conflicts/{movement}/resolve', [SyncController::class, 'resolveConflict'])
                ->middleware('permission:inventory.manage');
        });

        // Inventori & Bahan Baku
        Route::middleware('permission:inventory.manage')->group(function () {
            Route::get('/inventory/ingredients', [InventoryController::class, 'indexIngredients']);
            Route::post('/inventory/ingredients', [InventoryController::class, 'storeIngredient']);
            Route::match(['put', 'patch'], '/inventory/ingredients/{ingredient}', [InventoryController::class, 'updateIngredient']);
            Route::delete('/inventory/ingredients/{ingredient}', [InventoryController::class, 'destroyIngredient']);
            Route::post('/inventory/ingredients/{ingredient}/adjust', [InventoryController::class, 'adjustStock']);
            Route::get('/inventory/movements', [InventoryController::class, 'movements']);
            Route::get('/inventory/purchases', [InventoryController::class, 'purchases']);
            Route::post('/inventory/purchases', [InventoryController::class, 'storePurchase']);
            Route::get('/inventory/suppliers', [InventoryController::class, 'suppliers']);
            Route::post('/inventory/suppliers', [InventoryController::class, 'storeSupplier']);
        });

        // Laporan & Analitik
        Route::middleware('permission:reports.view')->group(function () {
            Route::get('/reports/sales', [DashboardAndReportController::class, 'salesReport']);
            Route::get('/reports/sales/pdf', [DashboardAndReportController::class, 'exportPdf']);
            Route::get('/reports/sales/excel', [DashboardAndReportController::class, 'exportExcel']);
        });

        // Super Admin: Manajemen Pengguna & Pengaturan Bisnis
        Route::middleware('permission:users.manage')->group(function () {
            Route::get('/users', [UserManagementController::class, 'index']);
            Route::post('/users', [UserManagementController::class, 'store']);
            Route::match(['put', 'patch'], '/users/{user}', [UserManagementController::class, 'update']);
            Route::delete('/users/{user}', [UserManagementController::class, 'destroy']);
            Route::get('/roles', [UserManagementController::class, 'roles']);
            Route::get('/permissions', [UserManagementController::class, 'permissions']);
        });

        Route::get('/settings', [SettingsController::class, 'show']);
        Route::match(['put', 'patch'], '/settings', [SettingsController::class, 'update'])
            ->middleware('permission:settings.manage');
    });
});
