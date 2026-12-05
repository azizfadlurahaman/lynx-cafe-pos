<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CafeTable;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardAndReportController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : now()->toDateString();

        $paidTodayQuery = Transaction::whereDate('transacted_at', $date)
            ->where('payment_status', 'paid');

        $todayRevenue = (float) (clone $paidTodayQuery)->sum('grand_total');
        $totalTransactions = (int) Transaction::whereDate('transacted_at', $date)->count();
        $cashPayments = (float) (clone $paidTodayQuery)->where('payment_method', 'cash')->sum('grand_total');
        $qrisPayments = (float) (clone $paidTodayQuery)->where('payment_method', 'qris')->sum('grand_total');
        $pendingPayments = (int) Transaction::whereDate('transacted_at', $date)->where('payment_status', 'pending')->count();
        $completedOrders = (int) Order::whereDate('created_at', $date)->where('status', 'completed')->count();
        $activeTables = (int) CafeTable::where('is_active', true)->whereIn('status', ['occupied', 'ordering'])->count();
        $totalTables = (int) CafeTable::where('is_active', true)->count();
        $totalProducts = (int) Product::where('is_active', true)->count();
        $lowStockIngredients = Ingredient::where('is_active', true)
            ->whereColumn('current_stock', '<=', 'min_stock')
            ->orderBy('current_stock')
            ->get();

        $dailyChart = Transaction::selectRaw('DATE(transacted_at) as date, SUM(grand_total) as total, COUNT(*) as count')
            ->where('payment_status', 'paid')
            ->where('transacted_at', '>=', now()->subDays(13)->startOfDay())
            ->groupByRaw('DATE(transacted_at)')
            ->orderBy('date')
            ->get();

        $monthlyChart = Transaction::selectRaw("DATE_FORMAT(transacted_at, '%Y-%m') as month, SUM(grand_total) as total, COUNT(*) as count")
            ->where('payment_status', 'paid')
            ->where('transacted_at', '>=', now()->subMonths(11)->startOfMonth())
            ->groupByRaw("DATE_FORMAT(transacted_at, '%Y-%m')")
            ->orderBy('month')
            ->get();

        $bestSellingProducts = TransactionItem::select(
            'product_id',
            'product_name',
            DB::raw('SUM(quantity) as total_qty'),
            DB::raw('SUM(subtotal) as total_sales')
        )
            ->whereHas('transaction', fn ($q) => $q->where('payment_status', 'paid')->where('transacted_at', '>=', now()->subDays(30)))
            ->groupBy('product_id', 'product_name')
            ->orderByDesc('total_qty')
            ->limit(8)
            ->get();

        $recentTransactions = Transaction::with(['table:id,table_number,name', 'user:id,name'])
            ->orderByDesc('transacted_at')
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'date' => $date,
                'summary' => [
                    'today_revenue' => $todayRevenue,
                    'total_transactions' => $totalTransactions,
                    'cash_payments' => $cashPayments,
                    'qris_payments' => $qrisPayments,
                    'pending_payments' => $pendingPayments,
                    'completed_orders' => $completedOrders,
                    'active_tables' => $activeTables,
                    'total_tables' => $totalTables,
                    'total_products' => $totalProducts,
                    'low_stock_count' => $lowStockIngredients->count(),
                ],
                'low_stock_ingredients' => $lowStockIngredients,
                'daily_sales_chart' => $dailyChart,
                'monthly_sales_chart' => $monthlyChart,
                'best_selling_products' => $bestSellingProducts,
                'recent_transactions' => $recentTransactions,
            ],
        ]);
    }

    public function salesReport(Request $request): JsonResponse
    {
        $data = $this->buildReportData($request);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        $data = $this->buildReportData($request);
        $pdf = Pdf::loadView('pdf.sales_report', $data)->setPaper('a4', 'portrait');

        return $pdf->download("Laporan-Penjualan-LYNX-{$data['date_from']}-sd-{$data['date_to']}.pdf");
    }

    public function exportExcel(Request $request): BinaryFileResponse|Response
    {
        $data = $this->buildReportData($request);

        if (! class_exists(\ZipArchive::class)) {
            $csvLines = [];
            $csvLines[] = ['No. Transaksi', 'Waktu', 'Sumber', 'Tipe', 'Meja', 'Kasir', 'Metode Bayar', 'Status Bayar', 'Subtotal', 'Diskon', 'Pajak', 'Total Akhir'];
            foreach ($data['transactions'] as $tx) {
                $csvLines[] = [
                    $tx->transaction_number,
                    $tx->transacted_at?->format('d/m/Y H:i'),
                    $tx->source === 'qr_self_order' ? 'QR Self-Order' : 'Kasir POS',
                    $tx->order_type === 'dine_in' ? 'Dine-in' : 'Takeaway',
                    $tx->table?->table_number ?? '-',
                    $tx->user?->name ?? 'Pelanggan',
                    strtoupper($tx->payment_method),
                    strtoupper($tx->payment_status),
                    (float) $tx->subtotal,
                    (float) $tx->discount_amount,
                    (float) $tx->tax_amount,
                    (float) $tx->grand_total,
                ];
            }

            $handle = fopen('php://temp', 'r+');
            foreach ($csvLines as $line) {
                fputcsv($handle, $line);
            }
            rewind($handle);
            $csv = stream_get_contents($handle);
            fclose($handle);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"Laporan-Penjualan-LYNX-{$data['date_from']}.csv\"",
            ]);
        }

        $tempPath = storage_path('app/laporan-penjualan-'.now()->format('YmdHis').'.xlsx');
        $writer = new Writer();
        $writer->openToFile($tempPath);

        $writer->addRow(Row::fromValues(['LYNX.id Cafe POS - Laporan Penjualan']));
        $writer->addRow(Row::fromValues(['Periode', $data['date_from'].' s/d '.$data['date_to']]));
        $writer->addRow(Row::fromValues(['Total Pendapatan (Lunas)', $data['summary']['total_revenue']]));
        $writer->addRow(Row::fromValues(['Total Transaksi', $data['summary']['total_transactions']]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues([
            'No. Transaksi',
            'Waktu',
            'Sumber',
            'Tipe',
            'Meja',
            'Kasir',
            'Metode Bayar',
            'Status Bayar',
            'Subtotal',
            'Diskon',
            'Pajak',
            'Total Akhir',
        ]));

        foreach ($data['transactions'] as $tx) {
            $writer->addRow(Row::fromValues([
                $tx->transaction_number,
                $tx->transacted_at?->format('d/m/Y H:i'),
                $tx->source === 'qr_self_order' ? 'QR Self-Order' : 'Kasir POS',
                $tx->order_type === 'dine_in' ? 'Dine-in' : 'Takeaway',
                $tx->table?->table_number ?? '-',
                $tx->user?->name ?? 'Pelanggan',
                strtoupper($tx->payment_method),
                strtoupper($tx->payment_status),
                (float) $tx->subtotal,
                (float) $tx->discount_amount,
                (float) $tx->tax_amount,
                (float) $tx->grand_total,
            ]));
        }

        $writer->close();

        return response()->download($tempPath, "Laporan-Penjualan-LYNX-{$data['date_from']}.xlsx")
            ->deleteFileAfterSend(true);
    }

    private function buildReportData(Request $request): array
    {
        $dateFrom = $request->input('date_from', now()->startOfMonth()->toDateString());
        $dateTo = $request->input('date_to', now()->toDateString());
        $period = $request->input('period', 'daily'); // daily, weekly, monthly, annual

        $paidBase = Transaction::whereDate('transacted_at', '>=', $dateFrom)
            ->whereDate('transacted_at', '<=', $dateTo)
            ->where('payment_status', 'paid');

        $groupExpr = match ($period) {
            'weekly' => "YEARWEEK(transacted_at, 1)",
            'monthly' => "DATE_FORMAT(transacted_at, '%Y-%m')",
            'annual' => "YEAR(transacted_at)",
            default => "DATE(transacted_at)",
        };

        $salesTrend = (clone $paidBase)
            ->selectRaw("{$groupExpr} as period_label, SUM(grand_total) as total_revenue, COUNT(*) as transaction_count")
            ->groupByRaw($groupExpr)
            ->orderBy('period_label')
            ->get();

        $paymentBreakdown = (clone $paidBase)
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(grand_total) as total'))
            ->groupBy('payment_method')
            ->get();

        $productPerformance = TransactionItem::select(
            'product_id',
            'product_name',
            DB::raw('SUM(quantity) as qty_sold'),
            DB::raw('SUM(subtotal) as revenue')
        )
            ->whereHas('transaction', fn ($q) => $q->whereDate('transacted_at', '>=', $dateFrom)->whereDate('transacted_at', '<=', $dateTo)->where('payment_status', 'paid'))
            ->groupBy('product_id', 'product_name')
            ->orderByDesc('qty_sold')
            ->get();

        $categoryPerformance = TransactionItem::join('products', 'transaction_items.product_id', '=', 'products.id')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->join('transactions', 'transaction_items.transaction_id', '=', 'transactions.id')
            ->whereDate('transactions.transacted_at', '>=', $dateFrom)
            ->whereDate('transactions.transacted_at', '<=', $dateTo)
            ->where('transactions.payment_status', 'paid')
            ->select('categories.id', 'categories.name', DB::raw('SUM(transaction_items.quantity) as qty_sold'), DB::raw('SUM(transaction_items.subtotal) as revenue'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->get();

        $cashierPerformance = (clone $paidBase)
            ->leftJoin('users', 'transactions.user_id', '=', 'users.id')
            ->selectRaw("COALESCE(users.name, 'QR Self-Order') as cashier_name, COUNT(*) as transactions_count, SUM(transactions.grand_total) as total_sales")
            ->groupByRaw("COALESCE(users.name, 'QR Self-Order')")
            ->orderByDesc('total_sales')
            ->get();

        $refunds = Refund::with(['transaction:id,transaction_number', 'user:id,name'])
            ->whereDate('refunded_at', '>=', $dateFrom)
            ->whereDate('refunded_at', '<=', $dateTo)
            ->latest('refunded_at')
            ->get();

        $transactions = Transaction::with(['table:id,table_number', 'user:id,name'])
            ->whereDate('transacted_at', '>=', $dateFrom)
            ->whereDate('transacted_at', '<=', $dateTo)
            ->orderByDesc('transacted_at')
            ->get();

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'period' => $period,
            'summary' => [
                'total_revenue' => (float) (clone $paidBase)->sum('grand_total'),
                'total_transactions' => (int) (clone $paidBase)->count(),
                'total_discount' => (float) (clone $paidBase)->sum('discount_amount'),
                'total_tax' => (float) (clone $paidBase)->sum('tax_amount'),
                'total_refunds' => (float) $refunds->sum('amount'),
            ],
            'sales_trend' => $salesTrend,
            'payment_breakdown' => $paymentBreakdown,
            'product_performance' => $productPerformance,
            'category_performance' => $categoryPerformance,
            'cashier_performance' => $cashierPerformance,
            'refunds' => $refunds,
            'transactions' => $transactions,
        ];
    }
}
