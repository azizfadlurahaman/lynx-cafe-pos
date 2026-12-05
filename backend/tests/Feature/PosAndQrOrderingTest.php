<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosAndQrOrderingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_pos_cashier_cash_transaction_calculates_totals_change_and_deducts_recipe_stock(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@lynx.id',
            'password' => 'LynxKasir#2026',
        ])->json('data.token');

        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();
        $table01 = CafeTable::where('table_number', '01')->firstOrFail();
        $coffeeBefore = (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock');

        $response = $this->withToken($token)->postJson('/api/v1/transactions', [
            'table_id' => $table01->id,
            'order_type' => 'dine_in',
            'payment_method' => 'cash',
            'discount_type' => 'fixed',
            'discount_value' => 2000,
            'received_amount' => 50000,
            'items' => [
                [
                    'product_id' => $kopiSusu->id,
                    'quantity' => 2,
                    'notes' => 'Es sedikit',
                ],
            ],
        ]);

        // 2 * 20,000 = 40,000; discount = 2,000 -> 38,000; tax 10% = 3,800; grand total = 41,800; change = 8,200
        $response->assertCreated()
            ->assertJsonPath('success', true);

        $txData = $response->json('data.transaction');
        $this->assertEquals(40000.0, (float) $txData['subtotal']);
        $this->assertEquals(2000.0, (float) $txData['discount_amount']);
        $this->assertEquals(3800.0, (float) $txData['tax_amount']);
        $this->assertEquals(41800.0, (float) $txData['grand_total']);
        $this->assertEquals('paid', $txData['payment_status']);
        $this->assertEquals(8200.0, (float) $txData['payments'][0]['change_amount']);

        // Recipe deduction: 2 * 18g = 36g Arabika coffee deducted
        $coffeeAfter = (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock');
        $this->assertEquals($coffeeBefore - 36.0, $coffeeAfter);

        // Receipt PDF endpoint works
        $this->withToken($token)
            ->get('/api/v1/transactions/'.$txData['id'].'/receipt-pdf?width=58')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_qr_self_ordering_creates_separate_independent_transactions_for_same_table(): void
    {
        $table05 = CafeTable::with('activeQrToken')->where('table_number', '05')->firstOrFail();
        $qrToken = $table05->activeQrToken->token;

        // 1. Scan table QR resolves Meja 05 automatically
        $this->getJson("/api/v1/public/tables/{$qrToken}")
            ->assertOk()
            ->assertJsonPath('data.table.table_number', '05');

        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();
        $rotiBakar = Product::where('sku', 'SNK-001')->firstOrFail();
        $matcha = Product::where('sku', 'NON-001')->firstOrFail();
        $fries = Product::where('sku', 'SNK-002')->firstOrFail();

        // 2. First checkout on Table 05
        $checkout1 = $this->postJson("/api/v1/public/tables/{$qrToken}/checkout", [
            'customer_name' => 'Pelanggan A',
            'items' => [
                ['product_id' => $kopiSusu->id, 'quantity' => 1],
                ['product_id' => $rotiBakar->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        // 3. Second checkout on the SAME Table 05
        $checkout2 = $this->postJson("/api/v1/public/tables/{$qrToken}/checkout", [
            'customer_name' => 'Pelanggan B',
            'items' => [
                ['product_id' => $matcha->id, 'quantity' => 1],
                ['product_id' => $fries->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $tx1 = $checkout1->json('data.transaction');
        $tx2 = $checkout2->json('data.transaction');

        $this->assertNotEquals($tx1['id'], $tx2['id']);
        $this->assertNotEquals($tx1['transaction_number'], $tx2['transaction_number']);
        $this->assertNotEquals($checkout1->json('data.order.id'), $checkout2->json('data.order.id'));
        $this->assertEquals(2, Transaction::where('table_id', $table05->id)->count());
        $this->assertEquals(35000.0, (float) $tx1['subtotal']);
        $this->assertEquals(43000.0, (float) $tx2['subtotal']);
    }

    public function test_table_qr_image_and_pdf_generation(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@lynx.id',
            'password' => 'LynxAdmin#2026',
        ])->json('data.token');

        $table05 = CafeTable::where('table_number', '05')->firstOrFail();

        $this->withToken($token)
            ->get("/api/v1/tables/{$table05->id}/qr-image")
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml');

        $this->withToken($token)
            ->get("/api/v1/tables/{$table05->id}/qr-pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
