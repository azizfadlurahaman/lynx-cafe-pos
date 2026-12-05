<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected string $uuidColumn = 'client_uuid';

    protected $fillable = [
        'client_uuid',
        'transaction_number',
        'table_id',
        'user_id',
        'device_id',
        'source',
        'order_type',
        'customer_name',
        'notes',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'tax_rate',
        'tax_amount',
        'service_charge_amount',
        'grand_total',
        'payment_method',
        'payment_status',
        'order_status',
        'is_offline',
        'synced_at',
        'transacted_at',
        'paid_at',
        'inventory_deducted_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_value' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'service_charge_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'is_offline' => 'boolean',
        'synced_at' => 'datetime',
        'transacted_at' => 'datetime',
        'paid_at' => 'datetime',
        'inventory_deducted_at' => 'datetime',
    ];

    public function table(): BelongsTo
    {
        return $this->belongsTo(CafeTable::class, 'table_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
