<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'LYNX.id Cafe POS Backend',
        'version' => '1.0.0',
        'api_base' => url('/api/v1'),
        'customer_ordering' => url('/order'),
    ]);
});

// Serve mobile-first Customer QR Self-Ordering SPA from monorepo ../customer-ordering
Route::get('/order/{token?}', function (?string $token = null) {
    $indexPath = base_path('../customer-ordering/index.html');
    if (! File::exists($indexPath)) {
        abort(404, 'Customer ordering frontend tidak ditemukan.');
    }

    return response(File::get($indexPath), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
});

Route::get('/customer-ordering/{asset}', function (string $asset) {
    $allowed = ['app.js', 'styles.css'];
    if (! in_array($asset, $allowed, true)) {
        abort(404);
    }

    $path = base_path('../customer-ordering/'.$asset);
    if (! File::exists($path)) {
        abort(404);
    }

    $mime = str_ends_with($asset, '.css') ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8';

    return response(File::get($path), 200, ['Content-Type' => $mime]);
});
