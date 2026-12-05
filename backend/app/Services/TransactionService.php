<?php

namespace App\Services;

use App\Events\OrderCreated;
use App\Events\TableStatusUpdated;
use App\Models\BusinessSetting;
use App\Models\CafeTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductAddonOption;
use App\Models\ProductVariant;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TransactionService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly MidtransService $midtransService,
    ) {
    }

    /**
     * Create a brand-new independent transaction + order + payment.
     * NEVER merges separate checkouts, even on the same table.
     */
    public function createTransaction(array $payload, ?int $userId = null): array
    {
        $clientUuid = $payload['client_uuid'] ?? (string) Str::uuid();

        // Idempotent duplicate check (for offline sync & double submission prevention)
        $existing = Transaction::with(['items', 'order.items', 'payments', 'table'])
            ->where('client_uuid', $clientUuid)
            ->first();

        if ($existing) {
            return [
                'duplicate_ignored' => true,
                'transaction' => $existing,
                'qris' => null,
                'inventory_conflicts' => [],
            ];
        }

        $settings = BusinessSetting::current();
        $isOffline = (bool) ($payload['is_offline'] ?? false);
        $paymentMethod = $payload['payment_method'];

        if ($isOffline && $paymentMethod === 'qris') {
            throw new InvalidArgumentException('Pembayaran QRIS tidak dapat diselesaikan saat offline.');
        }

        $result = DB::transaction(function () use ($payload, $clientUuid, $userId, $settings, $isOffline, $paymentMethod) {
            $table = null;
            if (! empty($payload['table_id'])) {
                $table = CafeTable::whereKey($payload['table_id'])->lockForUpdate()->first();
            }

            $orderType = $payload['order_type'] ?? ($table ? 'dine_in' : 'takeaway');
            if ($orderType === 'dine_in' && ! $table) {
                throw new InvalidArgumentException('Nomor meja wajib dipilih untuk pesanan Dine-in.');
            }

            $preparedItems = [];
            $subtotal = 0.0;

            foreach ($payload['items'] as $itemInput) {
                $product = Product::whereKey($itemInput['product_id'])->firstOrFail();

                if (! $isOffline && (! $product->is_active || ! $product->is_available)) {
                    throw new InvalidArgumentException("Produk {$product->name} sedang tidak tersedia.");
                }

                $qty = (int) $itemInput['quantity'];
                $unitPrice = (float) $product->selling_price;
                $variantName = null;
                $variantId = $itemInput['product_variant_id'] ?? null;

                if ($variantId) {
                    $variant = ProductVariant::where('product_id', $product->id)->whereKey($variantId)->firstOrFail();
                    $variantName = $variant->name;
                    $unitPrice += (float) $variant->price_adjustment;
                }

                $addonsSnapshot = [];
                $addonsPrice = 0.0;
                foreach ($itemInput['addon_option_ids'] ?? [] as $optionId) {
                    $option = ProductAddonOption::whereKey($optionId)->first();
                    if ($option) {
                        $addonsPrice += (float) $option->price;
                        $addonsSnapshot[] = [
                            'id' => $option->id,
                            'name' => $option->name,
                            'price' => (float) $option->price,
                        ];
                    }
                }

                $lineSubtotal = round(($unitPrice + $addonsPrice) * $qty, 2);
                $subtotal += $lineSubtotal;

                $preparedItems[] = [
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'product_name' => $product->name,
                    'variant_name' => $variantName,
                    'addons_json' => $addonsSnapshot ?: null,
                    'unit_price' => $unitPrice,
                    'addons_price' => $addonsPrice,
                    'quantity' => $qty,
                    'subtotal' => $lineSubtotal,
                    'notes' => $itemInput['notes'] ?? null,
                ];
            }

            $discountType = $payload['discount_type'] ?? 'none';
            $discountValue = (float) ($payload['discount_value'] ?? 0);
            $discountAmount = match ($discountType) {
                'fixed' => min($subtotal, max(0, $discountValue)),
                'percentage' => round($subtotal * min(100, max(0, $discountValue)) / 100, 2),
                default => 0.0,
            };

            $taxableBase = max(0, $subtotal - $discountAmount);
            $taxRate = isset($payload['tax_rate']) ? (float) $payload['tax_rate'] : (float) $settings->tax_rate;
            $taxAmount = round($taxableBase * $taxRate / 100, 2);
            $serviceCharge = round($taxableBase * ((float) $settings->service_charge_rate) / 100, 2);
            $grandTotal = round($taxableBase + $taxAmount + $serviceCharge, 2);

            $receivedAmount = isset($payload['received_amount']) ? (float) $payload['received_amount'] : null;
            if ($paymentMethod === 'cash') {
                if ($receivedAmount === null) {
                    $receivedAmount = $grandTotal;
                }
                if ($receivedAmount < $grandTotal) {
                    throw new InvalidArgumentException('Jumlah uang tunai diterima kurang dari total tagihan.');
                }
            }

            $isCashPaid = $paymentMethod === 'cash';
            $transactedAt = ! empty($payload['transacted_at']) ? now()->parse($payload['transacted_at']) : now();

            $transactionNumber = $this->generateUniqueNumber('TRX', Transaction::class, 'transaction_number');
            $orderNumber = $this->generateUniqueNumber('ORD', Order::class, 'order_number');

            $transaction = Transaction::create([
                'client_uuid' => $clientUuid,
                'transaction_number' => $transactionNumber,
                'table_id' => $table?->id,
                'user_id' => $userId,
                'device_id' => $payload['device_id'] ?? null,
                'source' => $payload['source'] ?? ($userId ? 'pos_cashier' : 'qr_self_order'),
                'order_type' => $orderType,
                'customer_name' => $payload['customer_name'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'subtotal' => $subtotal,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'service_charge_amount' => $serviceCharge,
                'grand_total' => $grandTotal,
                'payment_method' => $paymentMethod,
                'payment_status' => $isCashPaid ? Payment::STATUS_PAID : Payment::STATUS_PENDING,
                'order_status' => Order::STATUS_NEW,
                'is_offline' => $isOffline,
                'synced_at' => $isOffline ? now() : null,
                'transacted_at' => $transactedAt,
                'paid_at' => $isCashPaid ? $transactedAt : null,
            ]);

            $order = Order::create([
                'order_number' => $orderNumber,
                'transaction_id' => $transaction->id,
                'table_id' => $table?->id,
                'order_type' => $orderType,
                'status' => Order::STATUS_NEW,
                'notes' => $payload['notes'] ?? null,
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => Order::STATUS_NEW,
                'changed_by' => $userId,
                'notes' => $isOffline ? 'Transaksi dibuat offline dan disinkronkan.' : 'Pesanan baru dibuat.',
            ]);

            foreach ($preparedItems as $itemRow) {
                $txItem = TransactionItem::create([
                    'transaction_id' => $transaction->id,
                    ...$itemRow,
                ]);

                OrderItem::create([
                    'order_id' => $order->id,
                    'transaction_item_id' => $txItem->id,
                    'product_id' => $itemRow['product_id'],
                    'product_name' => $itemRow['product_name'],
                    'variant_name' => $itemRow['variant_name'],
                    'addons_json' => $itemRow['addons_json'],
                    'quantity' => $itemRow['quantity'],
                    'notes' => $itemRow['notes'],
                    'status' => 'pending',
                ]);
            }

            $payment = Payment::create([
                'transaction_id' => $transaction->id,
                'payment_method' => $paymentMethod,
                'amount' => $grandTotal,
                'received_amount' => $isCashPaid ? $receivedAmount : null,
                'change_amount' => $isCashPaid ? round($receivedAmount - $grandTotal, 2) : 0,
                'status' => $isCashPaid ? Payment::STATUS_PAID : Payment::STATUS_PENDING,
                'paid_at' => $isCashPaid ? $transactedAt : null,
            ]);

            if ($table && $table->status === 'available') {
                $table->update(['status' => $payload['source'] === 'qr_self_order' ? 'ordering' : 'occupied']);
                broadcast(new TableStatusUpdated($table->fresh()))->toOthers();
            }

            $inventoryConflicts = [];
            if ($isCashPaid && $settings->auto_deduct_inventory) {
                $deduction = $this->inventoryService->deductForTransaction($transaction, $userId);
                $inventoryConflicts = $deduction['conflicts'];
            }

            $qrisData = null;
            if ($paymentMethod === 'qris') {
                $qrisData = $this->midtransService->createQrisCharge($transaction->load('table'), $payment);
            }

            return [
                'duplicate_ignored' => false,
                'transaction' => $transaction->fresh(['items', 'order.items', 'payments', 'table']),
                'order' => $order->fresh(['table', 'transaction', 'items']),
                'qris' => $qrisData,
                'inventory_conflicts' => $inventoryConflicts,
            ];
        });

        // Broadcast realtime notification after transaction commits
        if (! $result['duplicate_ignored'] && isset($result['order'])) {
            if ($paymentMethod === 'cash' || ! $settings->kitchen_require_paid_qris) {
                broadcast(new OrderCreated($result['order']))->toOthers();
            }
        }

        return $result;
    }

    private function generateUniqueNumber(string $prefix, string $modelClass, string $column): string
    {
        $datePart = now()->format('Ymd');
        $basePrefix = "{$prefix}-{$datePart}-";

        $latest = $modelClass::query()
            ->where($column, 'like', $basePrefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value($column);

        $seq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $basePrefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
