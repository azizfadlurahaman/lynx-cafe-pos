<?php

namespace App\Events;

use App\Models\CafeTable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TableStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $tableData;

    public function __construct(CafeTable $table)
    {
        $this->tableData = [
            'id' => $table->id,
            'table_number' => $table->table_number,
            'name' => $table->name,
            'status' => $table->status,
        ];
    }

    public function broadcastOn(): array
    {
        return [new Channel('pos-channel')];
    }

    public function broadcastAs(): string
    {
        return 'table.status.updated';
    }
}
