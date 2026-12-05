<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $paymentData;

    private ?string $orderNumber;

    public function __construct(Payment $payment)
    {
        $payment->loadMissing('transaction.order');
        $this->orderNumber = $payment->transaction?->order?->order_number;

        $this->paymentData = [
            'payment_id' => $payment->id,
            'payment_uuid' => $payment->payment_uuid,
            'transaction_id' => $payment->transaction_id,
            'transaction_number' => $payment->transaction?->transaction_number,
            'order_number' => $this->orderNumber,
            'payment_method' => $payment->payment_method,
            'status' => $payment->status,
            'amount' => (float) $payment->amount,
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        $channels = [
            new Channel('pos-channel'),
            new Channel('kitchen-channel'),
        ];

        if ($this->orderNumber) {
            $channels[] = new Channel('order.'.$this->orderNumber);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'payment.status.updated';
    }
}
