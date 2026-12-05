<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\OrderStatusUpdated;
use App\Events\TableStatusUpdated;
use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KitchenController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $settings = BusinessSetting::current();
        $includeCompleted = $request->boolean('include_completed', false);

        $query = Order::with(['table:id,table_number,name', 'transaction:id,transaction_number,payment_method,payment_status,source,customer_name,grand_total,transacted_at', 'items']);

        if ($includeCompleted) {
            $query->whereDate('created_at', today());
        } else {
            $query->whereIn('status', [
                Order::STATUS_NEW,
                Order::STATUS_ACCEPTED,
                Order::STATUS_PROCESSING,
                Order::STATUS_READY,
            ]);
        }

        if ($settings->kitchen_require_paid_qris) {
            $query->whereHas('transaction', function ($q) {
                $q->where('payment_status', 'paid')
                    ->orWhere('payment_method', 'cash');
            });
        }

        $orders = $query->orderBy('created_at')->get();

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:accepted,processing,ready,completed,cancelled'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $newStatus = $validated['status'];
        $previousStatus = $order->status;

        $allowedTransitions = [
            Order::STATUS_NEW => [Order::STATUS_ACCEPTED, Order::STATUS_PROCESSING, Order::STATUS_CANCELLED],
            Order::STATUS_ACCEPTED => [Order::STATUS_PROCESSING, Order::STATUS_READY, Order::STATUS_CANCELLED],
            Order::STATUS_PROCESSING => [Order::STATUS_READY, Order::STATUS_COMPLETED, Order::STATUS_CANCELLED],
            Order::STATUS_READY => [Order::STATUS_COMPLETED],
            Order::STATUS_COMPLETED => [],
            Order::STATUS_CANCELLED => [],
        ];

        if (! in_array($newStatus, $allowedTransitions[$previousStatus] ?? [], true)) {
            return response()->json([
                'success' => false,
                'message' => "Transisi status dari '{$previousStatus}' ke '{$newStatus}' tidak diizinkan.",
            ], 422);
        }

        $updatedTable = null;

        DB::transaction(function () use ($request, $order, $newStatus, $previousStatus, $validated, &$updatedTable) {
            $updates = ['status' => $newStatus];

            if ($newStatus === Order::STATUS_ACCEPTED) {
                $updates['accepted_by'] = $request->user()->id;
                $updates['accepted_at'] = now();
            } elseif ($newStatus === Order::STATUS_PROCESSING && ! $order->accepted_at) {
                $updates['accepted_by'] = $request->user()->id;
                $updates['accepted_at'] = now();
            } elseif ($newStatus === Order::STATUS_READY) {
                $updates['ready_at'] = now();
            } elseif ($newStatus === Order::STATUS_COMPLETED) {
                $updates['completed_at'] = now();
            }

            $order->update($updates);
            $order->transaction->update(['order_status' => $newStatus]);

            $itemStatus = match ($newStatus) {
                Order::STATUS_PROCESSING => 'preparing',
                Order::STATUS_READY => 'ready',
                Order::STATUS_COMPLETED => 'served',
                default => 'pending',
            };
            $order->items()->update(['status' => $itemStatus]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => $previousStatus,
                'to_status' => $newStatus,
                'changed_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($order->table_id && in_array($newStatus, [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED], true)) {
                $table = $order->table()->lockForUpdate()->first();
                if ($table && ! $table->activeOrders()->where('id', '!=', $order->id)->exists()) {
                    $table->update(['status' => 'available']);
                    $updatedTable = $table->fresh();
                }
            }
        });

        $order->refresh()->load(['table', 'transaction', 'items']);
        broadcast(new OrderStatusUpdated($order))->toOthers();

        if ($updatedTable) {
            broadcast(new TableStatusUpdated($updatedTable))->toOthers();
        }

        $this->activityLogger->log(
            'order_status_updated',
            'kitchen',
            "Mengubah status pesanan {$order->order_number} dari {$previousStatus} menjadi {$newStatus}.",
            $order
        );

        return response()->json([
            'success' => true,
            'message' => 'Status pesanan berhasil diperbarui.',
            'data' => $order,
        ]);
    }
}
