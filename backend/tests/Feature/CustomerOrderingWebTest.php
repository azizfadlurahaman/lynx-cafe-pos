<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Ingredient;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOrderingWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_ordering_web_spa_and_assets_are_served(): void
    {
        $table05 = CafeTable::with('activeQrToken')->where('table_number', '05')->firstOrFail();

        $this->get('/order/'.$table05->activeQrToken->token)
            ->assertOk()
            ->assertSee('LYNX.id');

        $this->get('/customer-ordering/app.js')
            ->assertOk()
            ->assertHeader('content-type', 'application/javascript; charset=UTF-8');

        $this->get('/customer-ordering/styles.css')
            ->assertOk()
            ->assertHeader('content-type', 'text/css; charset=UTF-8');
    }

    public function test_refund_restores_deducted_ingredient_stock(): void
    {
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@lynx.id',
            'password' => 'LynxKasir#2026',
        ])->json('data.token');

        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();
        $coffeeInitial = (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock');

        $txRes = $this->withToken($cashierToken)->postJson('/api/v1/transactions', [
            'order_type' => 'takeaway',
            'payment_method' => 'cash',
            'received_amount' => 25000,
            'items' => [['product_id' => $kopiSusu->id, 'quantity' => 1]],
        ])->assertCreated();

        $txId = $txRes->json('data.transaction.id');
        $this->assertEquals($coffeeInitial - 18.0, (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock'));

        $this->withToken($cashierToken)
            ->postJson("/api/v1/transactions/{$txId}/refund", [
                'reason' => 'Pelanggan membatalkan pesanan sebelum dibuat',
            ])
            ->assertOk();

        $this->assertEquals($coffeeInitial, (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock'));
    }
}
