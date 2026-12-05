<?php

namespace App\Events;

use App\Models\Ingredient;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LowStockAlert implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $ingredientData;

    public function __construct(Ingredient $ingredient)
    {
        $this->ingredientData = [
            'id' => $ingredient->id,
            'sku' => $ingredient->sku,
            'name' => $ingredient->name,
            'unit' => $ingredient->unit,
            'current_stock' => (float) $ingredient->current_stock,
            'min_stock' => (float) $ingredient->min_stock,
        ];
    }

    public function broadcastOn(): array
    {
        return [new Channel('pos-channel')];
    }

    public function broadcastAs(): string
    {
        return 'inventory.low_stock';
    }
}
