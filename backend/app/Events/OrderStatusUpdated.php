<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $orderData;

    private string $orderNumber;

    public function __construct(Order $order)
    {
        $order->loadMissing(['table', 'transaction']);
        $this->orderNumber = $order->order_number;

        $this->orderData = [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'transaction_id' => $order->transaction_id,
            'transaction_number' => $order->transaction?->transaction_number,
            'table_number' => $order->table?->table_number,
            'status' => $order->status,
            'payment_status' => $order->transaction?->payment_status,
            'accepted_at' => $order->accepted_at?->toIso8601String(),
            'ready_at' => $order->ready_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('pos-channel'),
            new Channel('kitchen-channel'),
            new Channel('order.'.$this->orderNumber),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.status.updated';
    }
}
