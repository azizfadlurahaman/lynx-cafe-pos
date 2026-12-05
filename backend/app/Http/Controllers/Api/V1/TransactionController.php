<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Transaction;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use App\Services\TransactionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TransactionController extends Controller
{
    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly InventoryService $inventoryService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Transaction::with(['table', 'user:id,name', 'order', 'latestPayment']);

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('transacted_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('transacted_at', '<=', $dateTo);
        }

        if ($status = $request->input('payment_status')) {
            $query->where('payment_status', $status);
        }

        if ($method = $request->input('payment_method')) {
            $query->where('payment_method', $method);
        }

        if ($source = $request->input('source')) {
            $query->where('source', $source);
        }

        if ($tableId = $request->input('table_id')) {
            $query->where('table_id', $tableId);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', "%{$search}%"));
            });
        }

        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $transactions = $query->orderByDesc('transacted_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $transactions,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'table_id' => ['nullable', 'exists:tables,id'],
            'device_id' => ['nullable', 'exists:devices,id'],
            'order_type' => ['required', 'in:dine_in,takeaway'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'discount_type' => ['nullable', 'in:none,fixed,percentage'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['required', 'in:cash,qris'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.addon_option_ids' => ['nullable', 'array'],
            'items.*.addon_option_ids.*' => ['integer', 'exists:product_addon_options,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $validated['source'] = 'pos_cashier';
            $result = $this->transactionService->createTransaction($validated, $request->user()?->id);

            $this->activityLogger->log(
                'transaction_created',
                'pos',
                "Membuat transaksi POS {$result['transaction']->transaction_number} (Rp".number_format((float) $result['transaction']->grand_total, 0, ',', '.').').',
                $result['transaction']
            );

            return response()->json([
                'success' => true,
                'message' => $result['duplicate_ignored']
                    ? 'Transaksi duplikat terdeteksi, mengembalikan data transaksi yang sudah tersimpan.'
                    : 'Transaksi berhasil dibuat.',
                'data' => $result,
            ], $result['duplicate_ignored'] ? 200 : 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function show(Transaction $transaction): JsonResponse
    {
        $transaction->load(['table', 'user:id,name', 'device', 'items', 'order.items', 'payments', 'refunds']);

        return response()->json([
            'success' => true,
            'data' => [
                'transaction' => $transaction,
                'business' => BusinessSetting::current(),
            ],
        ]);
    }

    public function receiptPdf(Request $request, Transaction $transaction): Response
    {
        $width = $request->input('width', '80') === '58' ? '58' : '80';
        $transaction->load(['table', 'user:id,name', 'items', 'order', 'latestPayment']);
        $business = BusinessSetting::current();

        $paperWidthPt = $width === '58' ? 164.41 : 226.77;
        $pdf = Pdf::loadView('pdf.receipt', [
            'transaction' => $transaction,
            'business' => $business,
            'width' => $width,
        ])->setPaper([0, 0, $paperWidthPt, 600], 'portrait');

        return $pdf->stream("Struk-{$transaction->transaction_number}.pdf");
    }

    public function refund(Request $request, Transaction $transaction): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'amount' => ['nullable', 'numeric', 'gt:0'],
        ]);

        if ($transaction->payment_status !== Payment::STATUS_PAID) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya transaksi berstatus Lunas (Paid) yang dapat di-refund.',
            ], 422);
        }

        $refund = DB::transaction(function () use ($request, $transaction, $validated) {
            $payment = $transaction->payments()->where('status', Payment::STATUS_PAID)->latest('id')->firstOrFail();
            $amount = min((float) $transaction->grand_total, (float) ($validated['amount'] ?? $transaction->grand_total));

            $refund = Refund::create([
                'refund_number' => 'RFD-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'transaction_id' => $transaction->id,
                'payment_id' => $payment->id,
                'user_id' => $request->user()->id,
                'amount' => $amount,
                'reason' => $validated['reason'],
                'status' => 'completed',
                'refunded_at' => now(),
            ]);

            $payment->update(['status' => Payment::STATUS_REFUNDED]);
            $transaction->update(['payment_status' => Payment::STATUS_REFUNDED]);

            $this->inventoryService->restoreForRefund($transaction, $request->user()->id);

            return $refund;
        });

        $this->activityLogger->log(
            'transaction_refunded',
            'payments',
            "Melakukan refund transaksi {$transaction->transaction_number}: {$validated['reason']}",
            $refund
        );

        return response()->json([
            'success' => true,
            'message' => 'Refund berhasil diproses.',
            'data' => $refund,
        ]);
    }
}
