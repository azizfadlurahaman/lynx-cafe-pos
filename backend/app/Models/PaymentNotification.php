<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentNotification extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'provider',
        'midtrans_order_id',
        'midtrans_transaction_id',
        'transaction_status',
        'status_code',
        'gross_amount',
        'signature_key',
        'idempotency_hash',
        'is_valid_signature',
        'processed',
        'processed_at',
        'payload',
    ];

    protected $casts = [
        'is_valid_signature' => 'boolean',
        'processed' => 'boolean',
        'processed_at' => 'datetime',
        'payload' => 'array',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
