<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Ingredient;
use App\Models\PaymentNotification;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class MidtransWebhookAndKitchenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_midtrans_webhook_verifies_signature_updates_payment_prevents_duplicates_and_notifies_kitchen(): void
    {
        $table03 = CafeTable::with('activeQrToken')->where('table_number', '03')->firstOrFail();
        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();

        $checkout = $this->postJson('/api/v1/public/tables/'.$table03->activeQrToken->token.'/checkout', [
            'items' => [['product_id' => $kopiSusu->id, 'quantity' => 1]],
        ])->assertCreated();

        $orderNumber = $checkout->json('data.order.order_number');
        $orderId = $checkout->json('data.order.id');
        $midtransOrderId = $checkout->json('data.qris.midtrans_order_id');
        $grossAmount = number_format((float) $checkout->json('data.transaction.grand_total'), 2, '.', '');

        $baristaToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'barista@lynx.id',
            'password' => 'LynxBarista#2026',
        ])->json('data.token');

        // Unpaid QRIS should not appear in KDS yet when kitchen_require_paid_qris is true
        $kitchenBefore = $this->withToken($baristaToken)->getJson('/api/v1/kitchen/orders')->assertOk();
        $this->assertFalse(collect($kitchenBefore->json('data'))->contains('id', $orderId));

        // Configure test Midtrans server key to verify SHA-512 webhook signature
        $serverKey = 'SB-Mid-server-TESTKEY123';
        Config::set('midtrans.server_key', $serverKey);

        $badPayload = [
            'order_id' => $midtransOrderId,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'transaction_id' => 'mid-tx-001',
            'signature_key' => 'invalid-signature',
        ];
        $this->postJson('/api/v1/webhooks/midtrans', $badPayload)->assertStatus(403);

        $validSignature = hash('sha512', $midtransOrderId.'200'.$grossAmount.$serverKey);
        $goodPayload = [
            ...$badPayload,
            'signature_key' => $validSignature,
        ];

        $coffeeBefore = (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock');

        $this->postJson('/api/v1/webhooks/midtrans', $goodPayload)
            ->assertOk()
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('status', 'paid');

        // Duplicate webhook must be ignored idempotently (no double stock deduction)
        $this->postJson('/api/v1/webhooks/midtrans', $goodPayload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertEquals(1, PaymentNotification::where('processed', true)->count());
        $coffeeAfter = (float) Ingredient::where('sku', 'ING-COF-ARAB')->value('current_stock');
        $this->assertEquals($coffeeBefore - 18.0, $coffeeAfter);

        // Now Kitchen sees the paid order and progresses it through KDS lifecycle
        $kitchenAfter = $this->withToken($baristaToken)->getJson('/api/v1/kitchen/orders')->assertOk();
        $this->assertTrue(collect($kitchenAfter->json('data'))->contains('id', $orderId));

        foreach (['accepted', 'processing', 'ready', 'completed'] as $status) {
            $this->withToken($baristaToken)
                ->patchJson("/api/v1/kitchen/orders/{$orderId}/status", ['status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }

        // Table 03 returns to available after order completion
        $this->assertEquals('available', $table03->fresh()->status);

        // Customer order tracking reflects completed & paid
        $this->getJson("/api/v1/public/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.transaction.payment_status', 'paid');
    }

    public function test_midtrans_expired_payment_webhook_updates_status(): void
    {
        $table04 = CafeTable::with('activeQrToken')->where('table_number', '04')->firstOrFail();
        $kopiSusu = Product::where('sku', 'KOPI-001')->firstOrFail();

        $checkout = $this->postJson('/api/v1/public/tables/'.$table04->activeQrToken->token.'/checkout', [
            'items' => [['product_id' => $kopiSusu->id, 'quantity' => 1]],
        ])->assertCreated();

        $paymentUuid = $checkout->json('data.transaction.payments.0.payment_uuid');

        $this->postJson("/api/v1/public/payments/{$paymentUuid}/sandbox-simulate", [
            'transaction_status' => 'expire',
        ])->assertOk()->assertJsonPath('data.status', 'expired');
    }
}
