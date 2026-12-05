<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableQrToken extends Model
{
    use HasFactory;

    protected $fillable = [
        'table_id',
        'token',
        'is_active',
        'generated_at',
        'expires_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'generated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function table(): BelongsTo
    {
        return $this->belongsTo(CafeTable::class, 'table_id');
    }

    public function getOrderUrlAttribute(): string
    {
        return rtrim(config('lynx.customer_order_url'), '/').'/'.$this->token;
    }
}
