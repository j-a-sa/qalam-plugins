<?php

use App\Core\Settings\Settings;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use QalamPayments\Attempt;
use QalamPayments\Providers\Geidea;
use QalamPayments\Providers\HyperPay;
use QalamPayments\Providers\Moyasar;
use QalamPayments\Providers\Tap;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qpSet(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-payments', array_merge((array) $settings->get('plugin.qalam-payments', []), $values));
}

function qpSecret(string $value): string
{
    return 'enc:'.Crypt::encryptString($value);
}

function qpOrder(string $method, int $quantity = 1): Order
{
    qpSet(['gateway' => $method]);
    $response = test()->postJson('/store/checkout', [
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => $method, 'items' => json_encode([test()->mug->id => $quantity]), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ])->assertOk()->assertJson(['ok' => true]);

    $order = Order::query()->latest('id')->first();
    expect($response->json('redirect'))->toBe(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->not->toContain($method);

    return $order;
}

function qpPayUrl(Order $order, array $query = []): string
{
    return route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token] + $query);
}

beforeEach(function () {
    app(Settings::class)->set('plugin.qalam-store', [
        'seller_name' => 'متجر قلم', 'vat_number' => '300000000000003', 'shipping_fee' => 25, 'free_shipping_over' => 300,
        'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true, 'bank_enabled' => false,
    ]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-payments'))->toBe([]);
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 10000, 'stock' => 5]);
    qpSet([
        'gateway' => 'moyasar', 'moyasar_secret_key' => qpSecret('sk_test_moyasar'),
        'tap_secret_key' => qpSecret('sk_test_tap'),
        'hyperpay_test' => true, 'hyperpay_token' => qpSecret('hp-token'),
        'hyperpay_entity_card' => str_repeat('a', 32), 'hyperpay_entity_mada' => str_repeat('b', 32),
        'geidea_region' => 'ksa', 'geidea_public_key' => 'pub-key', 'geidea_api_password' => qpSecret('api-pass'),
    ]);
});

it('offers only the gateway the owner picked, and none without keys or on the demo', function () {
    $this->get('/store/cart')->assertOk()
        ->assertSee(__('qalam-payments::messages.description'))->assertDontSee(__('qalam-payments::messages.moyasar'))
        ->assertSee('value="moyasar"', false)->assertDontSee('value="tap"', false)->assertDontSee('value="hyperpay"', false)->assertDontSee('value="geidea"', false);

    qpSet(['gateway' => 'geidea']);
    $this->get('/store/cart')->assertOk()->assertSee('value="geidea"', false)->assertDontSee('value="moyasar"', false);

    qpSet(['gateway' => 'tap', 'tap_secret_key' => '']);
    $this->get('/store/cart')->assertOk()->assertDontSee('value="tap"', false);

    qpSet(['gateway' => 'none']);
    $this->get('/store/cart')->assertOk()->assertDontSee('value="moyasar"', false)->assertDontSee('value="geidea"', false);

    qpSet(['gateway' => 'moyasar']);
    config(['qalam.demo.enabled' => true]);
    $this->get('/store/cart')->assertOk()->assertDontSee('value="moyasar"', false);
});

it('names the payment company for staff but never for the shopper', function () {
    $order = qpOrder('moyasar');
    qpSet(['gateway' => 'geidea']);
    Http::fake(['https://api.ksamerchant.geidea.net/*' => Http::response(['responseCode' => '000', 'session' => ['id' => '99999999-8888-4777-8666-555555555555']])]);

    $this->get($order->url())->assertOk()->assertDontSee(__('qalam-payments::messages.moyasar'));
    $order->update(['payment_method' => 'geidea']);
    $this->get(qpPayUrl($order))->assertOk()->assertDontSee(__('qalam-payments::messages.geidea'));

    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    $html = \Livewire\Livewire::test(\QalamStore\Filament\Resources\Orders\Pages\ListOrders::class)->assertDontSee('qalam-store::messages.method_')->html();
    expect(str_contains($html, 'بالبطاقة عبر جيديا') || str_contains($html, 'Card via Geidea'))->toBeTrue();
    expect(__('qalam-store::messages.method_cod'))->not->toBe('qalam-store::messages.method_cod');
});

it('still takes payment for an order placed before the owner switched gateway', function () {
    $order = qpOrder('moyasar');
    $invoice = ['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/i', 'status' => 'paid', 'amount' => $order->total, 'currency' => 'SAR', 'payments' => []];
    Http::fake([Moyasar::API.'/invoices' => Http::response($invoice, 201), Moyasar::API.'/invoices/*' => Http::response($invoice)]);
    qpSet(['gateway' => 'tap']);

    $this->get(qpPayUrl($order))->assertRedirect($invoice['url']);
    $this->get(Attempt::query()->first()->returnUrl())->assertRedirect($order->url());
    expect($order->fresh()->payment_status)->toBe('paid');
});

it('pays with Moyasar only after the invoice itself reports the full amount as paid', function () {
    $order = qpOrder('moyasar');
    $invoice = ['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/invoices/8f1c', 'status' => 'initiated', 'amount' => $order->total, 'currency' => 'SAR', 'payments' => []];
    Http::fake([
        Moyasar::API.'/invoices' => Http::response($invoice, 201),
        Moyasar::API.'/invoices/*' => fn () => Http::response($GLOBALS['qpInvoice']),
    ]);

    $this->get(qpPayUrl($order))->assertRedirect($invoice['url']);
    $this->get(qpPayUrl($order))->assertRedirect($invoice['url']);
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Moyasar::API.'/invoices' && $r['amount'] === $order->total && $r['currency'] === 'SAR'
        && $r->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_moyasar:')) && str_contains($r['success_url'], '/payments/return/'));
    expect(Attempt::query()->count())->toBe(1);
    $attempt = Attempt::query()->first();

    $GLOBALS['qpInvoice'] = ['status' => 'paid', 'amount' => $order->total - 100] + $invoice;
    $this->get($attempt->returnUrl())->assertRedirect($order->url().'&payment=pending');
    expect($order->fresh())->payment_status->toBe('unpaid')->admin_notes->toContain('moyasar:')
        ->and($attempt->fresh()->status)->toBe('mismatch');
    $notes = $order->fresh()->admin_notes;
    $this->get($attempt->returnUrl());
    expect($order->fresh()->admin_notes)->toBe($notes);

    $attempt->fresh()->update(['status' => 'created']);
    $GLOBALS['qpInvoice'] = ['status' => 'paid', 'payments' => [['id' => 'pay-123', 'status' => 'paid']]] + $invoice;
    $this->get($attempt->returnUrl())->assertRedirect($order->url());
    expect($order->fresh())->payment_status->toBe('paid')->status->toBe('processing')->payment_reference->toBe('TEST moyasar:pay-123')->paid_at->not->toBeNull();

    $this->get(qpPayUrl($order))->assertRedirect($order->url());
});

it('ignores what a webhook claims and asks Tap for the charge', function () {
    $order = qpOrder('tap');
    $charge = ['id' => 'chg_TS0123', 'status' => 'INITIATED', 'amount' => $order->total / 100, 'currency' => 'SAR', 'transaction' => ['url' => 'https://checkout.payments.tap.company/?token=x']];
    $GLOBALS['qpCharge'] = $charge;
    Http::fake([
        Tap::API.'/charges' => Http::response($charge),
        Tap::API.'/charges/*' => fn () => Http::response($GLOBALS['qpCharge']),
    ]);

    $this->get(qpPayUrl($order))->assertRedirect($charge['transaction']['url']);
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Tap::API.'/charges' && $r['amount'] === number_format($order->total / 100, 2, '.', '') && $r['source'] === ['id' => 'src_all']
        && $r['customer']['phone'] === ['country_code' => '966', 'number' => '551234567'] && $r->hasHeader('Authorization', 'Bearer sk_test_tap'));

    $this->postJson('/payments/webhook/tap', ['id' => 'chg_TS0123', 'status' => 'CAPTURED'])->assertOk();
    expect($order->fresh()->payment_status)->toBe('unpaid');

    $this->postJson('/payments/webhook/tap', ['id' => 'chg_unknown', 'status' => 'CAPTURED'])->assertOk();
    $GLOBALS['qpCharge'] = ['status' => 'CAPTURED'] + $charge;
    $this->postJson('/payments/webhook/tap', ['id' => 'chg_TS0123'])->assertOk();
    expect($order->fresh())->payment_status->toBe('paid')->payment_reference->toBe('TEST tap:chg_TS0123');
});

it('marks test-key gateways at checkout and refuses test charges on a live Tap key', function () {
    $this->get('/store/cart')->assertOk()->assertSee(__('qalam-payments::messages.test_mode'));

    qpSet(['tap_secret_key' => qpSecret('sk_live_tap')]);
    $order = qpOrder('tap');
    $charge = ['id' => 'chg_LIVE1', 'status' => 'CAPTURED', 'live_mode' => false, 'amount' => $order->total / 100, 'currency' => 'SAR', 'transaction' => ['url' => 'https://checkout.payments.tap.company/?token=y']];
    Http::fake([Tap::API.'/charges' => Http::response($charge), Tap::API.'/charges/*' => Http::response($charge)]);

    $this->get(qpPayUrl($order));
    $this->get(Attempt::query()->first()->returnUrl())->assertRedirect($order->url().'&payment=failed');
    expect($order->fresh()->payment_status)->toBe('unpaid');
});

it('lets the shopper choose mada or a credit card with HyperPay and checks the result code', function () {
    $order = qpOrder('hyperpay');
    $GLOBALS['qpHyper'] = ['id' => '8ac7a4a1', 'result' => ['code' => '800.100.152'], 'amount' => number_format($order->total / 100, 2, '.', ''), 'currency' => 'SAR'];
    Http::fake([
        HyperPay::TEST.'/v1/checkouts' => Http::response(['id' => 'CHK0123456789.uat01', 'result' => ['code' => '000.200.100']]),
        HyperPay::TEST.'/v1/checkouts/*' => fn () => Http::response($GLOBALS['qpHyper']),
    ]);

    $this->get(qpPayUrl($order))->assertOk()->assertSee(__('qalam-payments::messages.brand_mada'))->assertSee('brand=card', false);
    $this->get(qpPayUrl($order, ['brand' => 'mada']))->assertOk()
        ->assertSee(HyperPay::TEST.'/v1/paymentWidgets.js?checkoutId=CHK0123456789.uat01', false)
        ->assertSee('data-brands="MADA"', false);
    Http::assertSent(fn (HttpRequest $r) => $r->url() === HyperPay::TEST.'/v1/checkouts' && $r['entityId'] === str_repeat('b', 32) && $r['paymentType'] === 'DB' && $r['testMode'] === 'EXTERNAL');

    $attempt = Attempt::query()->first();
    $this->get($attempt->returnUrl().'?resourcePath=/v1/checkouts/forged/payment')->assertRedirect($order->url().'&payment=failed');
    Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), HyperPay::TEST.'/v1/checkouts/CHK0123456789.uat01/payment') && $r['entityId'] === str_repeat('b', 32));
    $this->get($order->url().'&payment=failed')->assertOk()->assertSee(__('qalam-payments::messages.payment_failed'))->assertSee(__('qalam-payments::messages.pay_now'));

    $this->get(qpPayUrl($order, ['brand' => 'mada']))->assertOk();
    $attempt = Attempt::query()->latest('id')->first();
    $GLOBALS['qpHyper'] = ['result' => ['code' => '000.100.110']] + $GLOBALS['qpHyper'];
    $this->get($attempt->returnUrl())->assertRedirect($order->url());
    expect($order->fresh())->payment_status->toBe('paid')->payment_reference->toBe('TEST hyperpay:8ac7a4a1');
});

it('signs Geidea sessions and accepts only an order that carries the attempt reference', function () {
    $order = qpOrder('geidea');
    $other = '11111111-2222-4333-8444-555555555555';
    $paid = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
    Http::fake([
        'https://api.ksamerchant.geidea.net/payment-intent/api/v2/direct/session' => Http::response(['responseCode' => '000', 'session' => ['id' => '99999999-8888-4777-8666-555555555555']]),
        'https://api.ksamerchant.geidea.net/pgw/api/v1/direct/order/*' => function (HttpRequest $r) use ($other, $order) {
            $id = basename(parse_url($r->url(), PHP_URL_PATH));
            $reference = $id === $other ? '00000000-0000-4000-8000-000000000000' : Attempt::query()->value('uuid');

            return Http::response(['responseCode' => '000', 'order' => ['orderId' => $id, 'merchantReferenceId' => $reference, 'status' => 'Success', 'detailedStatus' => 'Paid', 'amount' => $order->total / 100, 'currency' => 'SAR']]);
        },
    ]);

    $this->get(qpPayUrl($order))->assertOk()->assertSee('geideaCheckout.min.js', false)->assertSee('99999999-8888-4777-8666-555555555555', false);
    $attempt = Attempt::query()->first();
    Http::assertSent(function (HttpRequest $r) use ($attempt) {
        return str_ends_with($r->url(), '/direct/session') && $r['merchantReferenceId'] === $attempt->uuid
            && $r['signature'] === Geidea::signature('pub-key', number_format($attempt->amount / 100, 2, '.', ''), 'SAR', $attempt->uuid, $r['timestamp'], 'api-pass')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('pub-key:api-pass'));
    });

    $this->get($attempt->returnUrl().'?order='.$other)->assertRedirect($order->url().'&payment=failed');
    $this->get($attempt->returnUrl().'?order=not-a-guid')->assertRedirect($order->url().'&payment=pending');
    expect($order->fresh()->payment_status)->toBe('unpaid');

    $this->postJson('/payments/webhook/geidea', ['order' => ['orderId' => $paid, 'merchantReferenceId' => $attempt->uuid, 'status' => 'Success']])->assertOk();
    expect($order->fresh())->payment_status->toBe('paid')->payment_reference->toBe('geidea:'.$paid);
});

it('reopens a cancelled order paid late when stock allows, and flags a second payment', function () {
    $order = qpOrder('moyasar', 2);
    $invoice = ['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/i', 'status' => 'paid', 'amount' => $order->total, 'currency' => 'SAR', 'payments' => []];
    Http::fake([Moyasar::API.'/invoices' => Http::response($invoice, 201), Moyasar::API.'/invoices/*' => Http::response($invoice)]);
    $this->get(qpPayUrl($order));
    $attempt = Attempt::query()->first();

    $order->update(['status' => 'cancelled']);
    $order->load('items')->restock();
    expect($this->mug->fresh()->stock)->toBe(5);

    $this->get($attempt->returnUrl())->assertRedirect($order->url());
    expect($order->fresh())->status->toBe('processing')->payment_status->toBe('paid')
        ->and($this->mug->fresh()->stock)->toBe(3);

    $second = Attempt::query()->create(['uuid' => (string) Str::uuid(), 'order_id' => $order->id, 'gateway' => 'moyasar', 'remote_id' => $invoice['id'], 'amount' => $order->total, 'currency' => 'SAR']);
    $this->get($second->returnUrl());
    expect($order->fresh()->admin_notes)->toContain(__('qalam-payments::messages.note_duplicate', ['reference' => 'TEST moyasar:'.$invoice['id']]));
});

it('refuses pay links with a wrong or missing token, and hides Pay now once the gateway has no keys', function () {
    $order = qpOrder('tap');

    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => 'wrong']))->assertNotFound();
    $this->get('/payments/pay/'.$order->number.'?t[]=x')->assertNotFound();
    $this->get('/payments/pay/'.$order->number)->assertNotFound();
    qpSet(['tap_secret_key' => '']);
    $this->get(qpPayUrl($order))->assertNotFound();
    $this->get($order->url())->assertOk()->assertDontSee(__('qalam-payments::messages.pay_now'));
    $this->get('/payments/return/'.Str::uuid())->assertNotFound();
});

it('marks a free order paid without a card and stops below the Moyasar minimum', function () {
    $order = qpOrder('moyasar');
    $gateway = new \QalamPayments\StoreGateway(\QalamPayments\Plugin::instance()->provider('moyasar'));

    $order->update(['total' => 0]);
    expect($gateway->start($order))->toBeNull()
        ->and($order->fresh())->payment_status->toBe('paid')->payment_reference->toBe('free')->status->toBe('processing');

    $small = qpOrder('moyasar');
    $small->update(['total' => 50]);
    expect($gateway->start($small))->toBeNull();
    $this->get(qpPayUrl($small))->assertRedirect($small->url());
    $this->get($small->url())->assertOk()->assertSee(__('qalam-payments::messages.amount_too_small'))->assertDontSee(__('qalam-payments::messages.pay_now'));
    expect(Attempt::query()->count())->toBe(0);
});

it('settles a payment whose shopper never came back, from the scheduled check', function () {
    qpSet(['hyperpay_entity_mada' => '']);
    $order = qpOrder('hyperpay');
    $GLOBALS['qpHyper'] = ['id' => 'pay-9', 'result' => ['code' => '000.200.000'], 'amount' => number_format($order->total / 100, 2, '.', ''), 'currency' => 'SAR'];
    Http::fake([
        HyperPay::TEST.'/v1/checkouts' => Http::response(['id' => 'CHK0123456789.uat02']),
        HyperPay::TEST.'/v1/checkouts/*' => fn () => Http::response($GLOBALS['qpHyper']),
    ]);
    $this->get(qpPayUrl($order))->assertOk();

    $this->travel(3)->minutes();
    expect(\QalamPayments\Reconcile::run())->toBe(0)->and($order->fresh()->payment_status)->toBe('unpaid');

    $GLOBALS['qpHyper'] = ['result' => ['code' => '000.000.000']] + $GLOBALS['qpHyper'];
    \Illuminate\Support\Facades\Cache::flush();
    expect(\QalamPayments\Reconcile::run())->toBe(1)->and($order->fresh()->payment_status)->toBe('paid');
});

it('asks the gateway to resend a webhook it could not check, and caps checkouts per order', function () {
    $order = qpOrder('tap');
    $charge = ['id' => 'chg_TS0999', 'status' => 'INITIATED', 'amount' => $order->total / 100, 'currency' => 'SAR', 'transaction' => ['url' => 'https://checkout.payments.tap.company/?token=z']];
    Http::fake([
        Tap::API.'/charges' => Http::response($charge),
        Tap::API.'/charges/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'),
    ]);
    $this->get(qpPayUrl($order));
    $this->postJson('/payments/webhook/tap', ['id' => 'chg_TS0999'])->assertStatus(503);

    Attempt::query()->update(['status' => 'failed']);
    foreach (range(1, 9) as $i) {
        Attempt::query()->create(['uuid' => (string) Str::uuid(), 'order_id' => $order->id, 'gateway' => 'tap', 'amount' => $order->total, 'currency' => 'SAR', 'status' => 'failed']);
    }
    $this->get(qpPayUrl($order))->assertStatus(429);
});

it('refuses HyperPay test result codes in live mode', function () {
    qpSet(['hyperpay_test' => false, 'hyperpay_entity_mada' => '']);
    $order = qpOrder('hyperpay');
    $result = ['id' => 'pay-10', 'result' => ['code' => '000.100.110'], 'amount' => number_format($order->total / 100, 2, '.', ''), 'currency' => 'SAR'];
    Http::fake([HyperPay::LIVE.'/v1/checkouts' => Http::response(['id' => 'CHK0123456789.prd01']), HyperPay::LIVE.'/v1/checkouts/*' => Http::response($result)]);

    $this->get(qpPayUrl($order))->assertOk()->assertSee(HyperPay::LIVE.'/v1/paymentWidgets.js', false);
    $this->get(Attempt::query()->first()->returnUrl())->assertRedirect($order->url().'&payment=failed');
    expect($order->fresh()->payment_status)->toBe('unpaid');
});

it('refunds card payments from the order list through the gateway', function () {
    $order = qpOrder('moyasar');
    $invoice = ['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/i', 'status' => 'paid', 'amount' => $order->total, 'currency' => 'SAR',
        'payments' => [['id' => '11111111-2222-4333-8444-555555555555', 'status' => 'paid']]];
    $GLOBALS['qpRefund'] = ['status' => 'failed', 'message' => 'Insufficient balance'];
    Http::fake([
        Moyasar::API.'/invoices' => Http::response($invoice, 201),
        Moyasar::API.'/invoices/*' => Http::response($invoice),
        Moyasar::API.'/payments/*/refund' => fn () => Http::response($GLOBALS['qpRefund'], $GLOBALS['qpRefund']['status'] === 'failed' ? 400 : 200),
    ]);
    $this->get(qpPayUrl($order));
    $this->get(Attempt::query()->first()->returnUrl());
    expect($order->fresh()->payment_status)->toBe('paid')->and(Attempt::query()->first()->payment_id)->toBe('11111111-2222-4333-8444-555555555555');

    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    $list = \Livewire\Livewire::test(\QalamStore\Filament\Resources\Orders\Pages\ListOrders::class);
    $list->assertTableActionVisible('refund', $order)->callTableAction('refund', $order);
    expect($order->fresh()->payment_status)->toBe('paid');

    $GLOBALS['qpRefund'] = ['status' => 'refunded', 'refunded' => $order->total];
    \Livewire\Livewire::test(\QalamStore\Filament\Resources\Orders\Pages\ListOrders::class)->callTableAction('refund', $order);
    expect($order->fresh())->payment_status->toBe('refunded')->status->toBe('cancelled')->admin_notes->toContain(__('qalam-payments::messages.note_refunded', ['amount' => \App\Core\Business\Currency::format($order->total)]))
        ->and(Attempt::query()->first()->status)->toBe('refunded');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/11111111-2222-4333-8444-555555555555/refund') && $r['amount'] === $order->total);

    \Livewire\Livewire::test(\QalamStore\Filament\Resources\Orders\Pages\ListOrders::class)->assertTableActionHidden('refund', $order);
});

it('refunds through Tap and HyperPay, and leaves Geidea refunds to its dashboard', function () {
    $order = qpOrder('tap');
    $charge = ['id' => 'chg_RF1', 'status' => 'CAPTURED', 'amount' => $order->total / 100, 'currency' => 'SAR', 'transaction' => ['url' => 'https://checkout.payments.tap.company/?t=1']];
    Http::fake([Tap::API.'/charges' => Http::response($charge), Tap::API.'/charges/*' => Http::response($charge), Tap::API.'/refunds' => Http::response(['id' => 're_1', 'status' => 'PENDING'])]);
    $this->get(qpPayUrl($order));
    $this->get(Attempt::query()->latest('id')->first()->returnUrl());
    $gateway = new \QalamPayments\StoreGateway(\QalamPayments\Plugin::instance()->provider('tap'));
    expect($gateway->canRefund($order->fresh()))->toBeTrue()->and($gateway->refund($order->fresh()))->toBeTrue();
    Http::assertSent(fn ($r) => $r->url() === Tap::API.'/refunds' && $r['charge_id'] === 'chg_RF1' && $r['amount'] === number_format($order->total / 100, 2, '.', ''));

    qpSet(['hyperpay_entity_mada' => '']);
    $hyper = qpOrder('hyperpay');
    $result = ['id' => '8ac7a4a1pay', 'result' => ['code' => '000.100.110'], 'amount' => number_format($hyper->total / 100, 2, '.', ''), 'currency' => 'SAR'];
    Http::fake([HyperPay::TEST.'/v1/checkouts' => Http::response(['id' => 'CHK0123456789.uat09']), HyperPay::TEST.'/v1/checkouts/*' => Http::response($result), HyperPay::TEST.'/v1/payments/*' => Http::response(['result' => ['code' => '000.100.110']])]);
    $this->get(qpPayUrl($hyper));
    $this->get(Attempt::query()->latest('id')->first()->returnUrl());
    $gateway = new \QalamPayments\StoreGateway(\QalamPayments\Plugin::instance()->provider('hyperpay'));
    expect($gateway->refund($hyper->fresh()))->toBeTrue();
    Http::assertSent(fn ($r) => $r->url() === HyperPay::TEST.'/v1/payments/8ac7a4a1pay' && $r['paymentType'] === 'RF' && $r['entityId'] === str_repeat('a', 32));

    expect((new \QalamPayments\StoreGateway(\QalamPayments\Plugin::instance()->provider('geidea')))->canRefund($hyper))->toBeFalse();
});

it('never settles a refunded payment again', function () {
    $order = qpOrder('moyasar');
    $invoice = ['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/i', 'status' => 'paid', 'amount' => $order->total, 'currency' => 'SAR', 'payments' => []];
    Http::fake([Moyasar::API.'/invoices' => Http::response($invoice, 201), Moyasar::API.'/invoices/*' => Http::response($invoice)]);
    $this->get(qpPayUrl($order));
    $attempt = Attempt::query()->sole();

    foreach (['refunding', 'refunded'] as $status) {
        $attempt->update(['status' => $status]);
        $order->update(['payment_status' => 'refunded']);
        $before = count(Http::recorded());

        $this->get($attempt->returnUrl())->assertRedirect($order->url());
        $this->postJson('/payments/webhook/moyasar', ['type' => 'payment_paid', 'data' => ['invoice_id' => $invoice['id']]])->assertOk();
        expect(count(Http::recorded()))->toBe($before)
            ->and(\QalamPayments\Settle::apply($attempt->fresh(), new \QalamPayments\Verified('paid', (int) $order->total, 'SAR', 'x')))->toBe($status)
            ->and(\QalamPayments\Settle::apply($attempt->fresh(), \QalamPayments\Verified::failed()))->toBe($status)
            ->and($attempt->fresh()->status)->toBe($status)
            ->and($order->fresh()->payment_status)->toBe('refunded');
    }
});

it('charges the card only what a balance left to pay, and settles only that amount', function () {
    \App\Plugins\Hooks::filter('qalam-store.quote.tenders', fn (array $rows) => [...$rows, ['source' => 'test-balance', 'label' => 'رصيد', 'amount' => 5000]]);
    \App\Plugins\Hooks::filter('qalam-store.checkout.claim', fn (array $rows) => array_map(fn (array $row) => ['claimed' => true] + $row, $rows));
    $order = qpOrder('moyasar');
    $invoice = ['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/invoices/8f1c', 'status' => 'initiated', 'amount' => 7500, 'currency' => 'SAR', 'payments' => []];
    Http::fake([
        Moyasar::API.'/invoices' => Http::response($invoice, 201),
        Moyasar::API.'/invoices/*' => fn () => Http::response($GLOBALS['qpInvoice']),
    ]);

    expect($order->total)->toBe(12500)->and((int) $order->prepaid)->toBe(5000)->and($order->due())->toBe(7500);
    $this->get(qpPayUrl($order))->assertRedirect($invoice['url']);
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Moyasar::API.'/invoices' && $r['amount'] === 7500);
    $attempt = Attempt::query()->sole();
    expect($attempt->amount)->toBe(7500);

    $GLOBALS['qpInvoice'] = ['status' => 'paid', 'payments' => [['id' => 'pay-77', 'status' => 'paid']]] + $invoice;
    $this->get($attempt->returnUrl())->assertRedirect($order->url());
    expect($order->fresh())->payment_status->toBe('paid')->status->toBe('processing');
});
