<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CafeTable extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'tables';

    protected $fillable = [
        'table_number',
        'name',
        'capacity',
        'zone',
        'status',
        'is_active',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function qrTokens(): HasMany
    {
        return $this->hasMany(TableQrToken::class, 'table_id');
    }

    public function activeQrToken(): HasOne
    {
        return $this->hasOne(TableQrToken::class, 'table_id')
            ->where('is_active', true)
            ->latestOfMany('id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'table_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'table_id');
    }

    public function activeOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'table_id')
            ->whereIn('status', ['new', 'accepted', 'processing', 'ready']);
    }
}
