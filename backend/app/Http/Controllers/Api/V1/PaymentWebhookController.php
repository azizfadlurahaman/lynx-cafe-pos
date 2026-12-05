<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PaymentWebhookController extends Controller
{
    public function __construct(private readonly MidtransService $midtransService)
    {
    }

    public function midtransNotification(Request $request): JsonResponse
    {
        try {
            $result = $this->midtransService->handleNotification($request->all(), false);

            return response()->json([
                'success' => true,
                'duplicate' => $result['duplicate'],
                'status' => $result['status'],
                'message' => $result['duplicate']
                    ? 'Notifikasi duplikat diabaikan (idempotent).'
                    : 'Notifikasi pembayaran berhasil diproses.',
            ]);
        } catch (RuntimeException $e) {
            $code = $e->getCode();
            $httpCode = in_array($code, [403, 404, 422], true) ? $code : 400;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $httpCode);
        }
    }

    /**
     * Sandbox testing endpoint ONLY active when APP_ENV !== production and MIDTRANS_SERVER_KEY is unset.
     * Simulates a Midtrans server-to-server webhook callback locally during sandbox development.
     */
    public function sandboxSimulate(Request $request, string $paymentUuid): JsonResponse
    {
        if (app()->isProduction() || config('midtrans.is_production') || ! empty(config('midtrans.server_key'))) {
            return response()->json([
                'success' => false,
                'message' => 'Simulasi sandbox dinonaktifkan ketika kunci produksi/live Midtrans aktif.',
            ], 403);
        }

        $validated = $request->validate([
            'transaction_status' => ['required', 'in:settlement,expire,deny,cancel'],
        ]);

        $payment = Payment::where('payment_uuid', $paymentUuid)->firstOrFail();

        $payload = [
            'order_id' => $payment->midtrans_order_id,
            'status_code' => $validated['transaction_status'] === 'settlement' ? '200' : '202',
            'transaction_status' => $validated['transaction_status'],
            'transaction_id' => $payment->midtrans_transaction_id ?: 'sbx-tx-'.$payment->payment_uuid,
            'gross_amount' => number_format((float) $payment->amount, 2, '.', ''),
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
        ];

        $result = $this->midtransService->handleNotification($payload, true);

        return response()->json([
            'success' => true,
            'message' => 'Simulasi webhook Midtrans sandbox berhasil diproses.',
            'data' => [
                'status' => $result['status'],
                'duplicate' => $result['duplicate'],
            ],
        ]);
    }

    public function checkStatus(string $paymentUuid): JsonResponse
    {
        $payment = Payment::with('transaction:id,transaction_number,payment_status,order_status,paid_at')
            ->where('payment_uuid', $paymentUuid)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'payment_uuid' => $payment->payment_uuid,
                'status' => $payment->status,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'expires_at' => $payment->expires_at?->toIso8601String(),
                'transaction' => $payment->transaction,
            ],
        ]);
    }
}
