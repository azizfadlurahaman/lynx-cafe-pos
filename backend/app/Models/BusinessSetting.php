<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'cafe_name',
        'tagline',
        'address',
        'phone',
        'email',
        'logo_path',
        'tax_rate',
        'service_charge_rate',
        'currency',
        'timezone',
        'receipt_header',
        'receipt_footer',
        'kitchen_require_paid_qris',
        'auto_deduct_inventory',
    ];

    protected $casts = [
        'tax_rate' => 'decimal:2',
        'service_charge_rate' => 'decimal:2',
        'kitchen_require_paid_qris' => 'boolean',
        'auto_deduct_inventory' => 'boolean',
    ];

    public static function current(): self
    {
        return self::query()->firstOrCreate([], [
            'cafe_name' => 'LYNX.id Cafe & Roastery',
            'tagline' => 'Kopi Spesialti & Ruang Kerja Modern',
            'address' => 'Jl. Jend. Sudirman No. 88, Jakarta Selatan',
            'phone' => '021-5550-1234',
            'email' => 'hello@lynx.id',
            'tax_rate' => config('lynx.default_tax_rate', 10.0),
            'service_charge_rate' => 0.0,
            'currency' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'receipt_header' => "LYNX.id Cafe & Roastery\nTerima kasih atas kunjungan Anda",
            'receipt_footer' => "WiFi: LYNX-Guest | Pass: kopinikmat\nHarga sudah termasuk pajak sesuai ketentuan",
            'kitchen_require_paid_qris' => true,
            'auto_deduct_inventory' => true,
        ]);
    }
}
