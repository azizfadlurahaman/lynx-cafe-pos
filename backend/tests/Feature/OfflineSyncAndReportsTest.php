<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineSyncAndReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_offline_batch_sync_prevents_duplicates_and_flags_inventory_conflicts(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@lynx.id',
            'password' => 'LynxKasir#2026',
        ])->json('data.token');

        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();
        // Set Arabika stock low (10g, while 1 Kopi Susu needs 18g) to verify conflict flagging
        Ingredient::where('sku', 'ING-COF-ARAB')->update(['current_stock' => 10]);

        $offlineUuid = (string) Str::uuid();
        $deviceUuid = (string) Str::uuid();

        $payload = [
            'device_uuid' => $deviceUuid,
            'transactions' => [
                [
                    'client_uuid' => $offlineUuid,
                    'order_type' => 'takeaway',
                    'payment_method' => 'cash',
                    'received_amount' => 25000,
                    'transacted_at' => now()->subMinutes(15)->toIso8601String(),
                    'items' => [
                        ['product_id' => $kopiSusu->id, 'quantity' => 1],
                    ],
                ],
            ],
        ];

        // First sync upload
        $res1 = $this->withToken($token)->postJson('/api/v1/sync/upload', $payload)->assertOk();
        $this->assertCount(1, $res1->json('data.synced'));
        $this->assertCount(1, $res1->json('data.conflicts'));
        $this->assertTrue(InventoryMovement::where('has_conflict', true)->exists());

        // Second sync upload with SAME client_uuid must ignore duplicate
        $res2 = $this->withToken($token)->postJson('/api/v1/sync/upload', $payload)->assertOk();
        $this->assertCount(0, $res2->json('data.synced'));
        $this->assertCount(1, $res2->json('data.duplicates'));
        $this->assertEquals(1, Transaction::where('client_uuid', $offlineUuid)->count());
    }

    public function test_dashboard_and_sales_reports_including_pdf_and_excel_exports(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@lynx.id',
            'password' => 'LynxAdmin#2026',
        ])->json('data.token');

        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();
        $this->withToken($adminToken)->postJson('/api/v1/sync/upload', [
            'device_uuid' => (string) Str::uuid(),
            'transactions' => [
                [
                    'client_uuid' => (string) Str::uuid(),
                    'order_type' => 'takeaway',
                    'payment_method' => 'cash',
                    'received_amount' => 25000,
                    'transacted_at' => now()->toIso8601String(),
                    'items' => [['product_id' => $kopiSusu->id, 'quantity' => 1]],
                ],
            ],
        ])->assertOk();

        $this->withToken($adminToken)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.total_transactions', 1)
            ->assertJsonPath('data.summary.today_revenue', 22000);

        $this->withToken($adminToken)
            ->getJson('/api/v1/reports/sales')
            ->assertOk()
            ->assertJsonPath('data.summary.total_revenue', 22000);

        $this->withToken($adminToken)
            ->get('/api/v1/reports/sales/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->withToken($adminToken)
            ->get('/api/v1/reports/sales/excel')
            ->assertOk();
    }
}
