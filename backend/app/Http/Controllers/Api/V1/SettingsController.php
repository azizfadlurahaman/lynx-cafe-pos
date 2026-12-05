<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function show(): JsonResponse
    {
        $business = BusinessSetting::current();

        return response()->json([
            'success' => true,
            'data' => [
                'business' => $business,
                'midtrans' => [
                    'is_production' => (bool) config('midtrans.is_production'),
                    'merchant_id_configured' => ! empty(config('midtrans.merchant_id')),
                    'client_key_configured' => ! empty(config('midtrans.client_key')),
                    'server_key_configured' => ! empty(config('midtrans.server_key')),
                    'qris_expiry_minutes' => (int) config('midtrans.qris_expiry_minutes'),
                    'mode_label' => config('midtrans.is_production') ? 'Production' : 'Sandbox',
                ],
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cafe_name' => ['sometimes', 'required', 'string', 'max:150'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'service_charge_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'kitchen_require_paid_qris' => ['sometimes', 'boolean'],
            'auto_deduct_inventory' => ['sometimes', 'boolean'],
        ]);

        $business = BusinessSetting::current();
        $business->update($validated);

        $this->activityLogger->log(
            'settings_updated',
            'settings',
            'Memperbarui pengaturan bisnis & operasional kafe.',
            $business,
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan bisnis berhasil diperbarui.',
            'data' => $business->fresh(),
        ]);
    }
}
