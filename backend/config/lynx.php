<?php

return [
    'brand_name' => 'LYNX.id Cafe POS',
    'currency' => 'IDR',
    'currency_symbol' => 'Rp',
    'timezone' => 'Asia/Jakarta',
    'date_format' => 'd/m/Y',
    'datetime_format' => 'd/m/Y H:i',
    'customer_order_url' => env('CUSTOMER_ORDER_URL', env('APP_URL', 'http://localhost:8000').'/order'),
    'default_tax_rate' => (float) env('LYNX_DEFAULT_TAX_RATE', 10.0),
    'kitchen_require_paid_for_qris' => (bool) env('LYNX_KITCHEN_REQUIRE_PAID_QRIS', true),
    'auto_deduct_inventory_on_paid' => (bool) env('LYNX_AUTO_DEDUCT_INVENTORY', true),
];
