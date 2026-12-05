<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\TableStatusUpdated;
use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\CafeTable;
use App\Models\TableQrToken;
use App\Services\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class TableController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = CafeTable::with([
            'activeQrToken',
            'activeOrders.transaction' => fn ($q) => $q->select('id', 'transaction_number', 'grand_total', 'payment_status', 'payment_method', 'transacted_at'),
        ]);

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $tables = $query->orderBy('table_number')->get()->map(fn (CafeTable $table) => $this->transformTable($table));

        return response()->json([
            'success' => true,
            'data' => $tables,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'table_number' => ['required', 'string', 'max:30', 'unique:tables,table_number'],
            'name' => ['required', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'zone' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:available,occupied,ordering'],
            'is_active' => ['boolean'],
        ]);

        $table = DB::transaction(function () use ($validated) {
            $table = CafeTable::create([
                'table_number' => $validated['table_number'],
                'name' => $validated['name'],
                'capacity' => $validated['capacity'] ?? 4,
                'zone' => $validated['zone'] ?? 'Indoor',
                'status' => $validated['status'] ?? 'available',
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->createTokenForTable($table);

            return $table->load('activeQrToken', 'activeOrders');
        });

        $this->activityLogger->log('table_created', 'tables', "Menambahkan meja {$table->table_number} ({$table->name}).", $table);

        return response()->json([
            'success' => true,
            'message' => 'Meja berhasil ditambahkan beserta QR Code unik.',
            'data' => $this->transformTable($table),
        ], 201);
    }

    public function show(CafeTable $table): JsonResponse
    {
        $table->load([
            'activeQrToken',
            'activeOrders.transaction',
            'activeOrders.items',
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->transformTable($table),
        ]);
    }

    public function update(Request $request, CafeTable $table): JsonResponse
    {
        $validated = $request->validate([
            'table_number' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('tables', 'table_number')->ignore($table->id)],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'zone' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:available,occupied,ordering'],
            'is_active' => ['boolean'],
        ]);

        $previousStatus = $table->status;
        $table->update($validated);
        $table->refresh()->load('activeQrToken', 'activeOrders');

        if (isset($validated['status']) && $validated['status'] !== $previousStatus) {
            broadcast(new TableStatusUpdated($table))->toOthers();
        }

        $this->activityLogger->log('table_updated', 'tables', "Memperbarui meja {$table->table_number}.", $table);

        return response()->json([
            'success' => true,
            'message' => 'Data meja berhasil diperbarui.',
            'data' => $this->transformTable($table),
        ]);
    }

    public function destroy(CafeTable $table): JsonResponse
    {
        if ($table->activeOrders()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Meja tidak dapat dihapus karena masih memiliki pesanan aktif.',
            ], 422);
        }

        $table->delete();
        $this->activityLogger->log('table_deleted', 'tables', "Menghapus meja {$table->table_number}.", $table);

        return response()->json([
            'success' => true,
            'message' => 'Meja berhasil dihapus.',
        ]);
    }

    public function regenerateQr(CafeTable $table): JsonResponse
    {
        $token = DB::transaction(function () use ($table) {
            $table->qrTokens()->where('is_active', true)->update(['is_active' => false]);

            return $this->createTokenForTable($table);
        });

        $this->activityLogger->log('table_qr_regenerated', 'tables', "Membuat ulang QR token untuk meja {$table->table_number}.", $table);

        return response()->json([
            'success' => true,
            'message' => 'QR Code meja berhasil diperbarui.',
            'data' => [
                'table_id' => $table->id,
                'table_number' => $table->table_number,
                'token' => $token->token,
                'order_url' => $token->order_url,
            ],
        ]);
    }

    public function qrImage(CafeTable $table): Response
    {
        $token = $table->activeQrToken ?? $this->createTokenForTable($table);
        $svg = QrCode::format('svg')->size(360)->margin(2)->errorCorrection('H')->generate($token->order_url);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-meja-'.$table->table_number.'.svg"',
        ]);
    }

    public function qrPdf(CafeTable $table): Response
    {
        $token = $table->activeQrToken ?? $this->createTokenForTable($table);
        $qrSvg = base64_encode(
            QrCode::format('svg')->size(280)->margin(1)->errorCorrection('H')->generate($token->order_url)
        );
        $business = BusinessSetting::current();

        $pdf = Pdf::loadView('pdf.table_qr', [
            'table' => $table,
            'token' => $token,
            'qrSvgBase64' => $qrSvg,
            'business' => $business,
        ])->setPaper('a6', 'portrait');

        return $pdf->download("QR-Meja-{$table->table_number}.pdf");
    }

    private function createTokenForTable(CafeTable $table): TableQrToken
    {
        return TableQrToken::create([
            'table_id' => $table->id,
            'token' => hash('sha256', "lynx-table-{$table->table_number}-".Str::uuid()->toString().'-'.Str::random(16)),
            'is_active' => true,
            'generated_at' => now(),
        ]);
    }

    private function transformTable(CafeTable $table): array
    {
        $qr = $table->activeQrToken;

        return [
            'id' => $table->id,
            'table_number' => $table->table_number,
            'name' => $table->name,
            'capacity' => $table->capacity,
            'zone' => $table->zone,
            'status' => $table->status,
            'is_active' => $table->is_active,
            'qr_token' => $qr?->token,
            'order_url' => $qr?->order_url,
            'qr_svg_url' => url("/api/v1/tables/{$table->id}/qr-image"),
            'qr_pdf_url' => url("/api/v1/tables/{$table->id}/qr-pdf"),
            'active_orders_count' => $table->activeOrders->count(),
            'active_orders' => $table->activeOrders,
        ];
    }
}
