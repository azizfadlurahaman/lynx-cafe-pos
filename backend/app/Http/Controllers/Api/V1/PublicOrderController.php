<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\TableQrToken;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class PublicOrderController extends Controller
{
    public function __construct(private readonly TransactionService $transactionService)
    {
    }

    public function resolveTable(string $token): JsonResponse
    {
        $qrToken = TableQrToken::with('table')
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $qrToken || ! $qrToken->table || ! $qrToken->table->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'QR Code meja tidak valid atau sudah tidak aktif.',
            ], 404);
        }

        if ($qrToken->expires_at && $qrToken->expires_at->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'QR Code meja sudah kedaluwarsa. Silakan minta QR terbaru ke kasir.',
            ], 410);
        }

        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'image_url' => $c->image_path ? asset('storage/'.$c->image_path) : null,
            ]);

        $products = Product::with(['category:id,name', 'variants' => fn ($q) => $q->where('is_available', true), 'addons.options' => fn ($q) => $q->where('is_available', true)])
            ->where('is_active', true)
            ->where('is_available', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'category_name' => $p->category?->name,
                'sku' => $p->sku,
                'name' => $p->name,
                'description' => $p->description,
                'selling_price' => (float) $p->selling_price,
                'image_url' => $p->image_path ? asset('storage/'.$p->image_path) : null,
                'variants' => $p->variants,
                'addons' => $p->addons,
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'table' => [
                    'id' => $qrToken->table->id,
                    'table_number' => $qrToken->table->table_number,
                    'name' => $qrToken->table->name,
                    'zone' => $qrToken->table->zone,
                    'status' => $qrToken->table->status,
                ],
                'business' => BusinessSetting::current(),
                'categories' => $categories,
                'products' => $products,
            ],
        ]);
    }

    public function checkout(Request $request, string $token): JsonResponse
    {
        $qrToken = TableQrToken::with('table')
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $qrToken || ! $qrToken->table || ! $qrToken->table->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'QR Code meja tidak valid atau tidak aktif.',
            ], 404);
        }

        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'in:qris'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.addon_option_ids' => ['nullable', 'array'],
            'items.*.addon_option_ids.*' => ['integer', 'exists:product_addon_options,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            // CRITICAL BUSINESS RULE: Always creates a brand-new independent transaction.
            $result = $this->transactionService->createTransaction([
                ...$validated,
                'table_id' => $qrToken->table->id,
                'order_type' => 'dine_in',
                'source' => 'qr_self_order',
                'payment_method' => 'qris',
            ], null);

            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil dibuat. Silakan selesaikan pembayaran QRIS.',
                'data' => [
                    'transaction' => $result['transaction'],
                    'order' => $result['order'],
                    'qris' => $result['qris'],
                ],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function trackOrder(string $orderNumber): JsonResponse
    {
        $order = Order::with(['table:id,table_number,name', 'items', 'transaction.latestPayment', 'statusHistories'])
            ->where('order_number', $orderNumber)
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor pesanan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'table' => $order->table,
                'notes' => $order->notes,
                'items' => $order->items,
                'transaction' => [
                    'transaction_number' => $order->transaction->transaction_number,
                    'subtotal' => (float) $order->transaction->subtotal,
                    'tax_amount' => (float) $order->transaction->tax_amount,
                    'grand_total' => (float) $order->transaction->grand_total,
                    'payment_method' => $order->transaction->payment_method,
                    'payment_status' => $order->transaction->payment_status,
                    'transacted_at' => $order->transaction->transacted_at?->toIso8601String(),
                    'paid_at' => $order->transaction->paid_at?->toIso8601String(),
                ],
                'payment' => $order->transaction->latestPayment ? [
                    'payment_uuid' => $order->transaction->latestPayment->payment_uuid,
                    'status' => $order->transaction->latestPayment->status,
                    'qris_string' => $order->transaction->latestPayment->qris_string,
                    'qris_url' => $order->transaction->latestPayment->qris_url,
                    'expires_at' => $order->transaction->latestPayment->expires_at?->toIso8601String(),
                ] : null,
                'status_histories' => $order->statusHistories,
            ],
        ]);
    }

    public function qrisImage(string $paymentUuid): Response
    {
        $payment = Payment::where('payment_uuid', $paymentUuid)->firstOrFail();
        $payload = $payment->qris_string ?: $payment->payment_uuid;
        $svg = QrCode::format('svg')->size(300)->margin(2)->errorCorrection('M')->generate($payload);

        return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
    }
}
