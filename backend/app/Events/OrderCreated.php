<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $orderData;

    public function __construct(Order $order)
    {
        $order->loadMissing(['table', 'transaction', 'items']);

        $this->orderData = [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'transaction_id' => $order->transaction_id,
            'transaction_number' => $order->transaction?->transaction_number,
            'table_id' => $order->table_id,
            'table_number' => $order->table?->table_number,
            'table_name' => $order->table?->name,
            'order_type' => $order->order_type,
            'status' => $order->status,
            'payment_status' => $order->transaction?->payment_status,
            'payment_method' => $order->transaction?->payment_method,
            'grand_total' => (float) ($order->transaction?->grand_total ?? 0),
            'notes' => $order->notes,
            'items' => $order->items->toArray(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('pos-channel'),
            new Channel('kitchen-channel'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.created';
    }
}
