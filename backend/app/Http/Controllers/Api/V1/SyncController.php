<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\CafeTable;
use App\Models\Category;
use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\SyncLog;
use App\Services\ActivityLogger;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SyncController extends Controller
{
    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function pullCatalog(Request $request): JsonResponse
    {
        if ($deviceUuid = $request->input('device_uuid')) {
            Device::where('device_uuid', $deviceUuid)->update(['last_sync_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'synced_at' => now()->toIso8601String(),
                'business' => BusinessSetting::current(),
                'categories' => Category::where('is_active', true)->orderBy('sort_order')->get(),
                'products' => Product::with(['variants', 'addons.options'])
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get(),
                'tables' => CafeTable::with('activeQrToken')->where('is_active', true)->orderBy('table_number')->get(),
            ],
        ]);
    }

    public function uploadBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uuid' => ['required', 'uuid'],
            'transactions' => ['required', 'array', 'min:1', 'max:100'],
            'transactions.*.client_uuid' => ['required', 'uuid'],
            'transactions.*.table_id' => ['nullable', 'exists:tables,id'],
            'transactions.*.order_type' => ['required', 'in:dine_in,takeaway'],
            'transactions.*.customer_name' => ['nullable', 'string', 'max:120'],
            'transactions.*.notes' => ['nullable', 'string', 'max:500'],
            'transactions.*.discount_type' => ['nullable', 'in:none,fixed,percentage'],
            'transactions.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'transactions.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'transactions.*.payment_method' => ['required', 'in:cash'],
            'transactions.*.received_amount' => ['required', 'numeric', 'min:0'],
            'transactions.*.transacted_at' => ['required', 'date'],
            'transactions.*.items' => ['required', 'array', 'min:1'],
            'transactions.*.items.*.product_id' => ['required', 'exists:products,id'],
            'transactions.*.items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'transactions.*.items.*.addon_option_ids' => ['nullable', 'array'],
            'transactions.*.items.*.quantity' => ['required', 'integer', 'min:1'],
            'transactions.*.items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $device = Device::firstOrCreate(
            ['device_uuid' => $validated['device_uuid']],
            [
                'name' => 'Tablet Offline POS',
                'platform' => 'android_tablet',
                'user_id' => $request->user()->id,
            ]
        );

        $synced = [];
        $duplicates = [];
        $conflicts = [];
        $failed = [];

        foreach ($validated['transactions'] as $txPayload) {
            $clientUuid = $txPayload['client_uuid'];

            try {
                $txPayload['device_id'] = $device->id;
                $txPayload['is_offline'] = true;
                $txPayload['source'] = 'pos_cashier';

                $result = $this->transactionService->createTransaction($txPayload, $request->user()->id);

                if ($result['duplicate_ignored']) {
                    $duplicates[] = [
                        'client_uuid' => $clientUuid,
                        'transaction_number' => $result['transaction']->transaction_number,
                    ];

                    SyncLog::create([
                        'device_id' => $device->id,
                        'user_id' => $request->user()->id,
                        'client_uuid' => $clientUuid,
                        'sync_type' => 'upload_transaction',
                        'status' => 'duplicate_ignored',
                        'message' => 'Transaksi sudah pernah disinkronkan sebelumnya.',
                        'synced_at' => now(),
                    ]);

                    continue;
                }

                $hasInventoryConflict = ! empty($result['inventory_conflicts']);
                if ($hasInventoryConflict) {
                    $conflicts[] = [
                        'client_uuid' => $clientUuid,
                        'transaction_number' => $result['transaction']->transaction_number,
                        'details' => $result['inventory_conflicts'],
                    ];
                }

                $synced[] = [
                    'client_uuid' => $clientUuid,
                    'transaction_id' => $result['transaction']->id,
                    'transaction_number' => $result['transaction']->transaction_number,
                    'synced_at' => $result['transaction']->synced_at?->toIso8601String(),
                    'has_inventory_conflict' => $hasInventoryConflict,
                ];

                SyncLog::create([
                    'device_id' => $device->id,
                    'user_id' => $request->user()->id,
                    'client_uuid' => $clientUuid,
                    'sync_type' => $hasInventoryConflict ? 'inventory_conflict' : 'upload_transaction',
                    'status' => $hasInventoryConflict ? 'conflict' : 'success',
                    'message' => $hasInventoryConflict
                        ? 'Transaksi tersinkron, namun terdapat konflik stok bahan baku.'
                        : 'Transaksi offline berhasil disinkronkan.',
                    'payload' => $hasInventoryConflict ? ['conflicts' => $result['inventory_conflicts']] : null,
                    'synced_at' => now(),
                ]);
            } catch (Throwable $e) {
                $failed[] = [
                    'client_uuid' => $clientUuid,
                    'error' => $e->getMessage(),
                ];

                SyncLog::create([
                    'device_id' => $device->id,
                    'user_id' => $request->user()->id,
                    'client_uuid' => $clientUuid,
                    'sync_type' => 'upload_transaction',
                    'status' => 'failed',
                    'message' => $e->getMessage(),
                    'synced_at' => now(),
                ]);
            }
        }

        $device->update(['last_sync_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => sprintf(
                'Sinkronisasi selesai: %d berhasil, %d duplikat diabaikan, %d konflik stok, %d gagal.',
                count($synced),
                count($duplicates),
                count($conflicts),
                count($failed)
            ),
            'data' => [
                'synced' => $synced,
                'duplicates' => $duplicates,
                'conflicts' => $conflicts,
                'failed' => $failed,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function logs(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'sync_logs' => SyncLog::with(['device:id,name,device_uuid', 'user:id,name'])->latest('synced_at')->limit(100)->get(),
                'inventory_conflicts' => InventoryMovement::with('ingredient:id,name,unit,current_stock')
                    ->where('has_conflict', true)
                    ->whereNull('conflict_resolved_at')
                    ->latest()
                    ->get(),
            ],
        ]);
    }

    public function resolveConflict(InventoryMovement $movement): JsonResponse
    {
        $movement->update(['conflict_resolved_at' => now()]);
        $this->activityLogger->log('sync_conflict_resolved', 'inventory', "Menandai konflik stok #{$movement->id} sebagai selesai ditinjau.", $movement);

        return response()->json([
            'success' => true,
            'message' => 'Konflik stok ditandai selesai ditinjau.',
        ]);
    }
}
