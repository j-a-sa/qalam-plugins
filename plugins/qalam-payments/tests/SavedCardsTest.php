<?php

use App\Core\Settings\Settings;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use QalamPayments\Attempt;
use QalamPayments\Providers\Moyasar;
use QalamPayments\Providers\Tap;
use QalamPayments\Reconcile;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Models\Subscription;
use QalamStore\Subscriptions\Billing;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

const SAVED_CARD_FIRST = '11111111-2222-4333-8444-555555555555';

function savedCardSet(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-payments', array_merge((array) $settings->get('plugin.qalam-payments', []), $values));
}

function savedCardSubscribe(string $method, Product $product): Order
{
    savedCardSet(['gateway' => $method]);
    test()->postJson('/store/checkout', [
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => $method, 'items' => json_encode([$product->id => 1]), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ])->assertOk()->assertJson(['ok' => true]);

    return Order::query()->latest('id')->firstOrFail();
}

function savedCardPayment(array $values): array
{
    return array_replace_recursive(['id' => SAVED_CARD_FIRST, 'status' => 'paid', 'amount' => 12500, 'currency' => 'SAR', 'source' => ['type' => 'creditcard'], 'metadata' => []], $values);
}

function savedCardSubjects(): array
{
    return collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all())->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
}

/**
 * Moyasar as the tests need it: the first (form) payment, token payments whose id is the given_id they were
 * sent with, read back with $GLOBALS['qcVerified'] (or the status they were made with), and token deletion.
 */
function savedCardMoyasar(array $extra = []): void
{
    Http::fake($extra + [
        Moyasar::API.'/payments/'.SAVED_CARD_FIRST => fn () => Http::response(savedCardPayment(['source' => ['token' => 'token_first'], 'metadata' => ['attempt' => $GLOBALS['qcFirst']]])),
        Moyasar::API.'/payments' => function (HttpRequest $r) {
            $GLOBALS['qcCharged'][] = $r['given_id'];

            if ($GLOBALS['qcDown']) {
                throw new ConnectionException('timed out');
            }

            return Http::response(savedCardPayment(['id' => $r['given_id'], 'status' => $GLOBALS['qcStatus'], 'source' => ['type' => 'token'], 'metadata' => ['attempt' => $r['metadata']['attempt']]]), 201);
        },
        Moyasar::API.'/payments/*' => function (HttpRequest $r) {
            $id = basename((string) parse_url($r->url(), PHP_URL_PATH));

            return Http::response(savedCardPayment(['id' => $id, 'status' => $GLOBALS['qcVerified'] ?? $GLOBALS['qcStatus'], 'source' => ['type' => 'token'], 'metadata' => ['attempt' => $id]]));
        },
        Moyasar::API.'/tokens/*' => Http::response('', 204),
    ]);
}

/** A Moyasar subscription whose first payment saved the card. */
function savedCardMoyasarSubscription(Product $product): Subscription
{
    $order = savedCardSubscribe('moyasar', $product);
    test()->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->assertOk();
    $GLOBALS['qcFirst'] = Attempt::query()->where('order_id', $order->id)->sole()->uuid;
    test()->get(route('qalam-payments.return', ['uuid' => $GLOBALS['qcFirst'], 'id' => SAVED_CARD_FIRST]))->assertRedirect($order->url());

    return Subscription::query()->sole();
}

beforeEach(function () {
    config(['mail.default' => 'array']);
    app(Settings::class)->set('plugin.qalam-store', [
        'seller_name' => 'متجر قلم', 'vat_number' => '300000000000003', 'shipping_fee' => 25, 'free_shipping_over' => 300,
        'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true, 'bank_enabled' => false,
    ]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-payments'))->toBe([]);
    $this->box = Product::query()->create(['name' => 'صندوق القهوة', 'price' => 10000, 'subscription_interval' => 'month']);
    savedCardSet([
        'moyasar_secret_key' => 'enc:'.Crypt::encryptString('sk_test_moyasar'), 'moyasar_publishable_key' => 'pk_test_moyasar',
        'tap_secret_key' => 'enc:'.Crypt::encryptString('sk_test_tap'), 'tap_save_cards' => true,
    ]);
    $GLOBALS['qcCharged'] = [];
    $GLOBALS['qcStatus'] = 'paid';
    $GLOBALS['qcVerified'] = null;
    $GLOBALS['qcDown'] = false;
    $GLOBALS['qcFirst'] = '';
});

it('saves the Moyasar card after the 3-D Secure first payment and charges renewals to it once Moyasar confirms them', function () {
    $order = savedCardSubscribe('moyasar', $this->box);
    $pay = route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]);

    $this->get($pay)->assertOk()->assertSee('mysr-form', false)->assertSee('"save_card":true', false)->assertSee('pk_test_moyasar')->assertDontSee('sk_test_moyasar');
    $attempt = Attempt::query()->sole();
    expect($attempt->brand)->toBeNull()->and($attempt->remote_id)->toBe($attempt->uuid);

    foreach (range(1, 11) as $reload) {
        $this->get($pay)->assertOk()->assertSee('mysr-form', false);
    }

    expect(Attempt::query()->count())->toBe(1);

    $GLOBALS['qcFirst'] = $attempt->uuid;
    savedCardMoyasar();

    $this->get(route('qalam-payments.return', ['uuid' => $attempt->uuid, 'id' => '00000000-2222-4333-8444-555555555555']))->assertRedirect();
    expect($order->fresh()->payment_status)->toBe('unpaid');

    $GLOBALS['qcFirst'] = $attempt->uuid;
    $this->get(route('qalam-payments.return', ['uuid' => $attempt->uuid, 'id' => SAVED_CARD_FIRST]))->assertRedirect($order->url());
    $subscription = Subscription::query()->sole();
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($subscription->card_gateway)->toBe('moyasar')
        ->and($subscription->card_token)->toStartWith('enc:')->not->toContain('token_first')
        ->and(json_decode(Crypt::decryptString(substr($subscription->card_token, 4)), true))->toBe(['token' => 'token_first'])
        ->and($attempt->fresh())->payment_id->toBe(SAVED_CARD_FIRST)->remote_id->toBe($attempt->uuid);

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    Billing::run();

    $renewal = Order::query()->where('subscription_id', $subscription->id)->where('renewal_period', 1)->sole();
    $charge = Attempt::query()->where('brand', 'token')->sole();
    expect($renewal)->payment_status->toBe('paid')->payment_method->toBe('moyasar')->payment_reference->toBe('TEST moyasar:'.$charge->uuid)
        ->and($subscription->fresh())->renewals_count->toBe(1)->status->toBe('active')
        ->and($GLOBALS['qcCharged'])->toBe([$charge->uuid]);
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === Moyasar::API.'/payments' && $r['given_id'] === $charge->uuid
        && $r['source'] === ['type' => 'token', 'token' => 'token_first'] && $r['amount'] === 12500 && ! isset($r['source']['3ds']));
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && $r->url() === Moyasar::API.'/payments/'.$charge->uuid);

    $this->post('/store/subscription/card', ['id' => $subscription->id, 't' => $subscription->token])->assertRedirect();
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === Moyasar::API.'/tokens/token_first');
    expect($subscription->fresh())->card_gateway->toBeNull()->card_token->toBeNull();
});

it('finds a Moyasar form payment by its metadata when neither the shopper nor the webhook came back', function () {
    $order = savedCardSubscribe('moyasar', $this->box);
    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->assertOk();
    $attempt = Attempt::query()->sole();
    Http::fake([Moyasar::API.'/payments?*' => Http::response(['payments' => [
        savedCardPayment(['id' => '22222222-2222-4333-8444-555555555555', 'status' => 'failed', 'metadata' => ['attempt' => $attempt->uuid]]),
        savedCardPayment(['source' => ['token' => 'token_first'], 'metadata' => ['attempt' => $attempt->uuid]]),
        savedCardPayment(['id' => '33333333-2222-4333-8444-555555555555', 'metadata' => ['attempt' => 'someone-else']]),
    ], 'meta' => ['current_page' => 1]])]);

    $this->travel(3)->minutes();
    expect(Reconcile::run())->toBe(1);

    expect($order->fresh()->payment_status)->toBe('paid')->and($order->fresh()->payment_reference)->toBe('TEST moyasar:'.SAVED_CARD_FIRST)
        ->and($attempt->fresh()->payment_id)->toBe(SAVED_CARD_FIRST)
        ->and(Subscription::query()->sole()->hasCard())->toBeTrue();
    Http::assertSent(fn (HttpRequest $r) => str_contains(urldecode($r->url()), '/payments?metadata[attempt]='.$attempt->uuid));
});

it('marks a renewal paid only when the gateway confirms it, and a declined card leads to past due, expiry and a forgotten card', function () {
    savedCardMoyasar();
    $subscription = savedCardMoyasarSubscription($this->box);
    $due = $subscription->next_payment_at->copy();

    $GLOBALS['qcStatus'] = 'failed';
    $this->travelTo($due->copy()->addMinute());
    Billing::run();
    $renewal = $subscription->openRenewal();
    expect($renewal->payment_status)->toBe('unpaid')
        ->and($subscription->fresh())->status->toBe('past_due')->charge_tries->toBe(1)
        ->and(collect(savedCardSubjects())->filter(fn ($s) => str_contains($s, 'تعذّر خصم'))->count())->toBe(1);

    Billing::run();
    expect($subscription->fresh()->charge_tries)->toBe(1);

    $this->travelTo($due->copy()->addDay()->addMinutes(2));
    Billing::run();
    $this->travelTo($due->copy()->addDays(2)->addMinutes(3));
    Billing::run();
    $this->travelTo($due->copy()->addDays(3)->addMinutes(4));
    Billing::run();
    expect($subscription->fresh()->charge_tries)->toBe(3)->and(Attempt::query()->where('brand', 'token')->count())->toBe(3);
    Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');

    $this->travelTo($due->copy()->addDays(14)->addMinutes(5));
    Billing::run();
    expect($subscription->fresh())->status->toBe('expired')->card_token->toBeNull()
        ->and($renewal->fresh()->status)->toBe('cancelled')
        ->and(Attempt::query()->where('brand', 'token')->count())->toBe(3);
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === Moyasar::API.'/tokens/token_first');
});

it('charges nothing and keeps the payment method while a payment the customer started may still go through', function () {
    savedCardMoyasar();
    $subscription = savedCardMoyasarSubscription($this->box);
    $subscription->forceFill(['charge_tries' => Billing::MAX_CHARGE_TRIES])->save();
    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    $renewal = $subscription->openRenewal();

    $this->get(route('qalam-payments.pay', ['number' => $renewal->number, 't' => $renewal->token]))->assertOk()->assertSee('mysr-form', false);
    Subscription::query()->whereKey($subscription->id)->update(['charge_tries' => 0]);
    Billing::run();

    expect($GLOBALS['qcCharged'])->toBe([])->and(Attempt::query()->where('brand', 'token')->count())->toBe(0)
        ->and($renewal->fresh()->payment_status)->toBe('unpaid');

    $this->post('/store/subscription/pay', ['id' => $subscription->id, 't' => $subscription->token, 'method' => 'cod'])
        ->assertRedirect($subscription->url().'&done=payment_open');
    expect($renewal->fresh())->payment_method->toBe('moyasar')->total->toBe(12500);
    $this->get($subscription->url().'&done=payment_open')->assertOk()->assertSee(__('qalam-store::subscriptions.done_payment_open'));

    $this->travel(31)->minutes();
    $this->post('/store/subscription/pay', ['id' => $subscription->id, 't' => $subscription->token, 'method' => 'cod'])->assertRedirect($renewal->url());
    expect($renewal->fresh()->payment_method)->toBe('cod');
});

it('leaves a token charge Moyasar did not answer pending and settles it once Moyasar reports it paid', function () {
    savedCardMoyasar();
    $subscription = savedCardMoyasarSubscription($this->box);
    $GLOBALS['qcDown'] = true;
    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();

    $renewal = $subscription->openRenewal();
    $charge = Attempt::query()->where('brand', 'token')->sole();
    expect($charge)->status->toBe('pending')->remote_id->toBe($charge->uuid)
        ->and($subscription->fresh()->status)->toBe('active')
        ->and(collect(savedCardSubjects())->filter(fn ($s) => str_contains($s, 'تعذّر خصم'))->count())->toBe(0);

    Billing::run();
    expect($GLOBALS['qcCharged'])->toBe([$charge->uuid]);

    $this->travel(3)->minutes();
    Reconcile::run();
    expect($renewal->fresh()->payment_status)->toBe('paid')->and($subscription->fresh()->renewals_count)->toBe(1);
});

it('sends the pay link when a token charge still waits for 3-D Secure after about a day', function () {
    $GLOBALS['qcStatus'] = 'initiated';
    savedCardMoyasar();
    $subscription = savedCardMoyasarSubscription($this->box);
    $due = $subscription->next_payment_at->copy();
    $this->travelTo($due->copy()->addMinute());
    Billing::run();

    expect(Attempt::query()->where('brand', 'token')->sole()->status)->toBe('pending')
        ->and(collect(savedCardSubjects())->filter(fn ($s) => str_contains($s, 'حان موعد تجديد'))->count())->toBe(0);

    $this->travelTo($due->copy()->addHours(20)->addMinutes(2));
    Billing::run();
    $this->travelTo($due->copy()->addDays(2));
    Billing::run();

    expect(Attempt::query()->where('brand', 'token')->sole()->status)->toBe('failed')
        ->and($GLOBALS['qcCharged'])->toHaveCount(1)
        ->and($subscription->fresh()->charge_tries)->toBe(Billing::MAX_CHARGE_TRIES)
        ->and(collect(savedCardSubjects())->filter(fn ($s) => str_contains($s, 'حان موعد تجديد'))->count())->toBe(1)
        ->and(collect(savedCardSubjects())->filter(fn ($s) => str_contains($s, 'تعذّر خصم'))->count())->toBe(0);
});

it('does not save a card again after the customer removed it, and forgets it when a cancelled subscription ends', function () {
    savedCardMoyasar([Moyasar::API.'/invoices' => Http::response(['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/i'], 201)]);
    $subscription = savedCardMoyasarSubscription($this->box);
    $this->post('/store/subscription/card', ['id' => $subscription->id, 't' => $subscription->token])->assertRedirect();
    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    $renewal = $subscription->openRenewal();

    expect($renewal->savesCard())->toBeFalse();
    $this->get(route('qalam-payments.pay', ['number' => $renewal->number, 't' => $renewal->token]))->assertRedirect('https://checkout.moyasar.com/i');
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Moyasar::API.'/invoices');

    $other = Product::query()->create(['name' => 'باقة الشاي', 'price' => 10000, 'subscription_interval' => 'month']);
    $order = savedCardSubscribe('moyasar', $other);
    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->assertOk()->assertSee('mysr-form', false);
    $GLOBALS['qcFirst'] = Attempt::query()->where('order_id', $order->id)->sole()->uuid;
    $this->get(route('qalam-payments.return', ['uuid' => $GLOBALS['qcFirst'], 'id' => SAVED_CARD_FIRST]))->assertRedirect($order->url());
    $second = Subscription::query()->where('original_order_id', $order->id)->sole();
    expect($second->hasCard())->toBeTrue();

    $this->post('/store/subscription/cancel', ['id' => $second->id, 't' => $second->token])->assertRedirect();
    expect($second->fresh()->hasCard())->toBeTrue();

    $deletes = fn () => collect(Http::recorded())->filter(fn ($pair) => $pair[0]->method() === 'DELETE')->count();
    $before = $deletes();
    $this->travelTo($second->fresh()->next_payment_at->copy()->addMinute());
    Billing::run();
    expect($second->fresh())->status->toBe('cancelled')->card_token->toBeNull()
        ->and($deletes())->toBe($before + 1);
});

it('saves the Tap card with its agreement and charges renewals as merchant-initiated payments', function () {
    $order = savedCardSubscribe('tap', $this->box);
    Http::fake([
        Tap::API.'/charges/chg_first' => Http::response(['id' => 'chg_first', 'status' => 'CAPTURED', 'amount' => 125, 'currency' => 'SAR', 'live_mode' => false,
            'card' => ['id' => 'card_saved1', 'last_four' => '1111'], 'customer' => ['id' => 'cus_one'], 'payment_agreement' => ['id' => 'payment_agreement_one']]),
        Tap::API.'/charges/chg_renew' => Http::response(['id' => 'chg_renew', 'status' => 'CAPTURED', 'amount' => 125, 'currency' => 'SAR', 'live_mode' => false,
            'customer' => ['id' => 'cus_one'], 'payment_agreement' => ['id' => 'payment_agreement_one']]),
        Tap::API.'/tokens' => Http::response(['id' => 'tok_once', 'status' => 'ACTIVE']),
        Tap::API.'/charges' => fn (HttpRequest $r) => Http::response(isset($r['payment_agreement'])
            ? ['id' => 'chg_renew', 'status' => 'CAPTURED']
            : ['id' => 'chg_first', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://checkout.tap.company/x']]),
        Tap::API.'/card/*' => Http::response(['deleted' => true]),
    ]);

    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->assertRedirect('https://checkout.tap.company/x');
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Tap::API.'/charges' && $r['save_card'] === true && $r['threeDSecure'] === true && $r['source'] === ['id' => 'src_all']);

    $attempt = Attempt::query()->sole();
    $this->get(route('qalam-payments.return', ['uuid' => $attempt->uuid]))->assertRedirect($order->url());
    $subscription = Subscription::query()->sole();
    expect($subscription->card_gateway)->toBe('tap')
        ->and(json_decode(Crypt::decryptString(substr($subscription->card_token, 4)), true))->toBe(['card' => 'card_saved1', 'customer' => 'cus_one', 'agreement' => 'payment_agreement_one'])
        ->and($subscription->card_token)->not->toContain('1111');

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();

    $charge = Attempt::query()->where('brand', 'token')->sole();
    expect(Order::query()->where('subscription_id', $subscription->id)->where('renewal_period', 1)->sole()->payment_status)->toBe('paid')
        ->and($charge->remote_id)->toBe('chg_renew');
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Tap::API.'/tokens' && $r['saved_card'] === ['card_id' => 'card_saved1', 'customer_id' => 'cus_one']);
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Tap::API.'/charges' && ($r['payment_agreement']['id'] ?? null) === 'payment_agreement_one'
        && $r['customer_initiated'] === false && $r['threeDSecure'] === false && $r['source'] === ['id' => 'tok_once'] && $r['customer'] === ['id' => 'cus_one']
        && $r['reference']['idempotent'] === $charge->uuid);

    Billing::forgetCard($subscription->fresh());
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === Tap::API.'/card/cus_one/card_saved1');
});

it('leaves a Tap saved card charge that was not answered pending until Tap reports the charge', function () {
    $order = savedCardSubscribe('tap', $this->box);
    $GLOBALS['qcDown'] = false;
    Http::fake([
        Tap::API.'/charges/chg_first' => Http::response(['id' => 'chg_first', 'status' => 'CAPTURED', 'amount' => 125, 'currency' => 'SAR', 'live_mode' => false,
            'card' => ['id' => 'card_saved1'], 'customer' => ['id' => 'cus_one'], 'payment_agreement' => ['id' => 'payment_agreement_one']]),
        Tap::API.'/charges/chg_renew' => fn () => Http::response(['id' => 'chg_renew', 'status' => 'CAPTURED', 'amount' => 125, 'currency' => 'SAR', 'live_mode' => false,
            'reference' => ['transaction' => Attempt::query()->where('brand', 'token')->value('uuid')]]),
        Tap::API.'/tokens' => Http::response(['id' => 'tok_once']),
        Tap::API.'/charges' => fn (HttpRequest $r) => isset($r['payment_agreement'])
            ? throw new ConnectionException('timed out')
            : Http::response(['id' => 'chg_first', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://checkout.tap.company/x']]),
    ]);
    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]));
    $this->get(route('qalam-payments.return', ['uuid' => Attempt::query()->sole()->uuid]));
    $subscription = Subscription::query()->sole();

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    $charge = Attempt::query()->where('brand', 'token')->sole();
    $renewal = $subscription->openRenewal();
    expect($charge)->status->toBe('pending')->remote_id->toBe($charge->uuid)
        ->and($subscription->fresh()->status)->toBe('active');

    $this->postJson(route('qalam-payments.webhook', ['gateway' => 'tap']), ['id' => 'chg_renew', 'reference' => ['transaction' => $charge->uuid]])->assertOk();
    expect($renewal->fresh()->payment_status)->toBe('paid')->and($charge->fresh()->remote_id)->toBe('chg_renew');
});

it('leaves ordinary orders and gateways without saved cards on the emailed pay link', function () {
    savedCardSet(['tap_save_cards' => false]);
    $order = savedCardSubscribe('tap', $this->box);
    Http::fake([Tap::API.'/charges' => Http::response(['id' => 'chg_first', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://checkout.tap.company/x']])]);
    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->assertRedirect();
    Http::assertSent(fn (HttpRequest $r) => $r->url() === Tap::API.'/charges' && ! isset($r['save_card']));

    $mug = Product::query()->create(['name' => 'كوب', 'price' => 10000]);
    savedCardSet(['moyasar_publishable_key' => 'pk_test_moyasar']);
    $plain = savedCardSubscribe('moyasar', $mug);
    Http::fake([Moyasar::API.'/invoices' => Http::response(['id' => '8f1c2d3e-4b5a-4c6d-8e7f-9a0b1c2d3e4f', 'url' => 'https://checkout.moyasar.com/i'], 201)]);
    $this->get(route('qalam-payments.pay', ['number' => $plain->number, 't' => $plain->token]))->assertRedirect('https://checkout.moyasar.com/i');

    $order->fresh()->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);
    $subscription = Subscription::query()->sole();
    expect($subscription->hasCard())->toBeFalse();

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    expect($subscription->openRenewal()->payment_method)->toBe('tap');
    expect(collect(savedCardSubjects())->filter(fn ($s) => str_contains($s, 'حان موعد تجديد'))->count())->toBe(1);
});

it('opens no checkout while a saved card charge may still go through', function () {
    $GLOBALS['qcStatus'] = 'initiated';
    savedCardMoyasar();
    $subscription = savedCardMoyasarSubscription($this->box);
    $due = $subscription->next_payment_at->copy();
    $this->travelTo($due->copy()->addMinute());
    Billing::run();
    $renewal = $subscription->openRenewal();
    $pay = route('qalam-payments.pay', ['number' => $renewal->number, 't' => $renewal->token]);

    $this->get($pay)->assertRedirect($renewal->url());
    expect(Attempt::query()->where('order_id', $renewal->id)->count())->toBe(1);

    $this->travelTo($due->copy()->addHours(20));
    $this->get($pay)->assertOk()->assertSee('mysr-form', false);
    expect(Attempt::query()->where('order_id', $renewal->id)->count())->toBe(2);
});

it('starts no subscription and saves no card for a payment that arrives after the order was cancelled and the stock is gone', function () {
    $this->box->update(['stock' => 1]);
    $order = savedCardSubscribe('moyasar', $this->box);
    $this->get(route('qalam-payments.pay', ['number' => $order->number, 't' => $order->token]))->assertOk();
    $GLOBALS['qcFirst'] = Attempt::query()->where('order_id', $order->id)->sole()->uuid;
    savedCardMoyasar();

    $order->update(['status' => 'cancelled']);
    $order->load('items')->restock();
    $this->box->update(['stock' => 0]);

    $this->get(route('qalam-payments.return', ['uuid' => $GLOBALS['qcFirst'], 'id' => SAVED_CARD_FIRST]))->assertRedirect($order->url());
    expect($order->fresh())->status->toBe('cancelled')->payment_status->toBe('paid')->subscription_id->toBeNull()
        ->and(Subscription::query()->count())->toBe(0);
});
