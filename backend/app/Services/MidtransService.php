<?php

namespace App\Services;

use App\Events\OrderCreated;
use App\Events\PaymentStatusUpdated;
use App\Models\BusinessSetting;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class MidtransService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {
    }

    public function createQrisCharge(Transaction $transaction, Payment $payment): array
    {
        $midtransOrderId = $transaction->transaction_number.'-'.strtoupper(substr(str_replace('-', '', $payment->payment_uuid), 0, 6));
        $expiresAt = now()->addMinutes((int) config('midtrans.qris_expiry_minutes', 15));
        $serverKey = (string) config('midtrans.server_key');

        if ($serverKey !== '') {
            $payload = [
                'payment_type' => 'qris',
                'transaction_details' => [
                    'order_id' => $midtransOrderId,
                    'gross_amount' => (int) round((float) $payment->amount),
                ],
                'qris' => [
                    'acquirer' => 'gopay',
                ],
                'custom_expiry' => [
                    'order_time' => now()->format('Y-m-d H:i:s O'),
                    'expiry_duration' => (int) config('midtrans.qris_expiry_minutes', 15),
                    'unit' => 'minute',
                ],
                'customer_details' => [
                    'first_name' => $transaction->customer_name ?: 'Pelanggan Meja '.($transaction->table?->table_number ?? 'Takeaway'),
                ],
            ];

            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post(config('midtrans.api_base_url').'/v2/charge', $payload);

            if (! $response->successful()) {
                Log::error('Midtrans QRIS charge failed', [
                    'order_id' => $midtransOrderId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                throw new RuntimeException('Gagal membuat tagihan QRIS Midtrans: '.$response->body());
            }

            $body = $response->json();
            $qrUrl = collect($body['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;

            $payment->update([
                'midtrans_order_id' => $midtransOrderId,
                'midtrans_transaction_id' => $body['transaction_id'] ?? null,
                'qris_string' => $body['qr_string'] ?? null,
                'qris_url' => $qrUrl,
                'expires_at' => $expiresAt,
                'raw_response' => $body,
            ]);

            return [
                'mode' => config('midtrans.is_production') ? 'production' : 'sandbox',
                'midtrans_order_id' => $midtransOrderId,
                'qris_string' => $payment->qris_string,
                'qris_url' => $payment->qris_url,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        }

        // Sandbox simulation payload when MIDTRANS_SERVER_KEY is not yet configured.
        // Payment ALWAYS stays 'pending' until verified by webhook/sandbox callback.
        $orderCode = substr($midtransOrderId, 0, 15);
        $amountInt = (int) round((float) $payment->amount);
        $refCode = substr($midtransOrderId, 0, 16);
        $sandboxQrString = "00020101021226590014ID.CO.LYNX.WWW01189360000000000000010215{$orderCode}0303UME520458125303360540{$amountInt}5802ID5914LYNX.id%20Cafe6007Jakarta62200116{$refCode}6304ABCD";

        $sandboxResponse = [
            'status_code' => '201',
            'status_message' => 'Sandbox QRIS dibuat (MIDTRANS_SERVER_KEY belum diisi). Menunggu pembayaran.',
            'transaction_id' => 'sbx-'.$payment->payment_uuid,
            'order_id' => $midtransOrderId,
            'gross_amount' => number_format((float) $payment->amount, 2, '.', ''),
            'payment_type' => 'qris',
            'transaction_status' => 'pending',
            'qr_string' => $sandboxQrString,
            'is_sandbox_simulated' => true,
        ];

        $payment->update([
            'midtrans_order_id' => $midtransOrderId,
            'midtrans_transaction_id' => $sandboxResponse['transaction_id'],
            'qris_string' => $sandboxQrString,
            'qris_url' => url("/api/v1/public/payments/{$payment->payment_uuid}/qris-image"),
            'expires_at' => $expiresAt,
            'raw_response' => $sandboxResponse,
        ]);

        return [
            'mode' => 'sandbox_unconfigured',
            'midtrans_order_id' => $midtransOrderId,
            'qris_string' => $sandboxQrString,
            'qris_url' => $payment->qris_url,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function verifySignature(array $payload): bool
    {
        $serverKey = (string) config('midtrans.server_key');
        if ($serverKey === '') {
            return false;
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }

    public function handleNotification(array $payload, bool $allowUnsignedSandbox = false): array
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $midtransTxId = (string) ($payload['transaction_id'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        $idempotencyHash = hash('sha256', implode('|', [
            $orderId,
            $statusCode,
            $transactionStatus,
            $midtransTxId,
            $grossAmount,
        ]));

        $existingProcessed = PaymentNotification::where('idempotency_hash', $idempotencyHash)
            ->where('processed', true)
            ->first();

        if ($existingProcessed) {
            return [
                'duplicate' => true,
                'status' => $existingProcessed->payment?->status ?? 'unknown',
                'payment' => $existingProcessed->payment,
            ];
        }

        $serverKeyConfigured = (string) config('midtrans.server_key') !== '';
        $isValidSignature = $serverKeyConfigured
            ? $this->verifySignature($payload)
            : ($allowUnsignedSandbox && ! config('midtrans.is_production'));

        $notification = PaymentNotification::firstOrCreate(
            ['idempotency_hash' => $idempotencyHash],
            [
                'provider' => 'midtrans',
                'midtrans_order_id' => $orderId,
                'midtrans_transaction_id' => $midtransTxId,
                'transaction_status' => $transactionStatus,
                'status_code' => $statusCode,
                'gross_amount' => $grossAmount,
                'signature_key' => $payload['signature_key'] ?? null,
                'is_valid_signature' => $isValidSignature,
                'processed' => false,
                'payload' => $payload,
            ]
        );

        if (! $isValidSignature) {
            Log::warning('Invalid Midtrans webhook signature rejected', ['order_id' => $orderId]);
            throw new RuntimeException('Signature Midtrans tidak valid.', 403);
        }

        $updatedPayment = null;
        $becamePaid = false;

        DB::transaction(function () use ($notification, $orderId, $transactionStatus, $fraudStatus, $midtransTxId, $grossAmount, $payload, &$updatedPayment, &$becamePaid) {
            $payment = Payment::where('midtrans_order_id', $orderId)->lockForUpdate()->first();
            if (! $payment) {
                throw new RuntimeException("Pembayaran untuk order_id {$orderId} tidak ditemukan.", 404);
            }

            if ($grossAmount !== '' && abs((float) $grossAmount - (float) $payment->amount) > 1.0) {
                throw new RuntimeException('Nominal pembayaran tidak sesuai dengan tagihan.', 422);
            }

            $mappedStatus = $this->mapMidtransStatus($transactionStatus, $fraudStatus);
            $previousStatus = $payment->status;

            // Do not regress an already paid/refunded payment back to pending/expired
            if ($previousStatus === Payment::STATUS_PAID && in_array($mappedStatus, [Payment::STATUS_PENDING, Payment::STATUS_EXPIRED], true)) {
                $mappedStatus = Payment::STATUS_PAID;
            }

            $payment->update([
                'status' => $mappedStatus,
                'midtrans_transaction_id' => $midtransTxId ?: $payment->midtrans_transaction_id,
                'paid_at' => $mappedStatus === Payment::STATUS_PAID ? ($payment->paid_at ?? now()) : $payment->paid_at,
                'raw_response' => $payload,
            ]);

            $transaction = Transaction::whereKey($payment->transaction_id)->lockForUpdate()->firstOrFail();
            $transaction->update([
                'payment_status' => $mappedStatus,
                'paid_at' => $mappedStatus === Payment::STATUS_PAID ? ($transaction->paid_at ?? now()) : $transaction->paid_at,
            ]);

            if ($mappedStatus === Payment::STATUS_PAID && $previousStatus !== Payment::STATUS_PAID) {
                $becamePaid = true;
                if (BusinessSetting::current()->auto_deduct_inventory) {
                    $this->inventoryService->deductForTransaction($transaction);
                }
            }

            $notification->update([
                'payment_id' => $payment->id,
                'is_valid_signature' => true,
                'processed' => true,
                'processed_at' => now(),
            ]);

            $updatedPayment = $payment->fresh(['transaction.order.items', 'transaction.order.table']);
        });

        if ($updatedPayment) {
            broadcast(new PaymentStatusUpdated($updatedPayment))->toOthers();

            if ($becamePaid && $updatedPayment->transaction?->order) {
                broadcast(new OrderCreated($updatedPayment->transaction->order))->toOthers();
            }
        }

        return [
            'duplicate' => false,
            'status' => $updatedPayment?->status,
            'payment' => $updatedPayment,
        ];
    }

    private function mapMidtransStatus(string $transactionStatus, string $fraudStatus): string
    {
        return match ($transactionStatus) {
            'capture' => $fraudStatus === 'challenge' ? Payment::STATUS_PENDING : Payment::STATUS_PAID,
            'settlement' => Payment::STATUS_PAID,
            'pending' => Payment::STATUS_PENDING,
            'expire' => Payment::STATUS_EXPIRED,
            'deny', 'cancel', 'failure' => Payment::STATUS_FAILED,
            'refund', 'partial_refund' => Payment::STATUS_REFUNDED,
            default => Payment::STATUS_PENDING,
        };
    }
}
