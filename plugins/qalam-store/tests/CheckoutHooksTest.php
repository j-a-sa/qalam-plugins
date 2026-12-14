<?php

use App\Core\Settings\Settings;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use QalamStore\Models\Coupon;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Pricing;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qshCheckout(array $items, array $overrides = []): array
{
    return array_merge([
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => 'bank', 'items' => json_encode($items), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ], $overrides);
}

function qshBalance(string $source, int $amount, array &$seen = []): void
{
    Hooks::filter('qalam-store.quote.tenders', function (array $rows, array $context) use ($source, $amount, &$seen) {
        $seen[] = $context;

        return ($context['extras']['card'] ?? '') === 'GOOD' ? [...$rows, ['source' => $source, 'label' => 'بطاقة هدية', 'amount' => $amount, 'ref' => 'card-1']] : $rows;
    });
}

beforeEach(function () {
    app(Settings::class)->set('plugin.qalam-saudi-business', ['legal_name_ar' => 'متجر قلم', 'vat_number' => '300000000000003']);
    app(Settings::class)->set('plugin.qalam-store', [
        'bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي',
        'shipping_fee' => 25, 'free_shipping_over' => 300, 'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true,
    ]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 10000, 'stock' => 5]);
    $this->plate = Product::query()->create(['name' => 'طبق', 'price' => 5000]);
    $this->claimed = [];
    Hooks::filter('qalam-store.checkout.claim', function (array $rows, Order $order) {
        foreach ($rows as $i => $row) {
            if (in_array($row['source'], ['test-balance', 'test-points'], true)) {
                $this->claimed[] = [$row['source'], $row['amount'], $order->exists];
                $rows[$i]['claimed'] = true;
            }
        }

        return $rows;
    });
});

it('lowers the taxed price with a discount from another plugin, exactly like a coupon', function () {
    Hooks::filter('qalam-store.quote.discounts', fn (array $rows, array $context) => ($context['extras']['points'] ?? '') === '1'
        ? [...$rows, ['source' => 'test-points', 'label' => 'نقاط الولاء', 'amount' => intdiv($context['subtotal'] * 10, 100)]] : $rows);
    Coupon::query()->create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10]);
    $pricing = new Pricing(app(PluginManager::class)->instance('qalam-store'));
    $items = [$this->mug->id => 1, $this->plate->id => 1];

    $byPoints = $pricing->quote($items, 'bank', '', 'الرياض', true, ['extras' => ['points' => '1']]);
    $byCoupon = $pricing->quote($items, 'bank', 'SAVE10', 'الرياض');

    expect($byPoints['discount'])->toBe(1500)->and($byPoints['coupon_discount'])->toBe(0)
        ->and($byPoints['total'])->toBe($byCoupon['total'])->and($byPoints['vat'])->toBe($byCoupon['vat'])
        ->and(array_column($byPoints['lines'], 'discount'))->toBe(array_column($byCoupon['lines'], 'discount'))
        ->and($byPoints['adjustments'])->toBe([['kind' => 'discount', 'source' => 'test-points', 'label' => 'نقاط الولاء', 'amount' => 1500, 'ref' => null]])
        ->and($byPoints['amount_due'])->toBe($byPoints['total']);

    $this->postJson('/store/quote', ['items' => $items, 'method' => 'bank', 'extras' => ['points' => '1']])->assertOk()
        ->assertJsonPath('adjustments.0.label', 'نقاط الولاء')->assertJsonPath('discount', null)->assertJsonPath('amount_due', null);

    $this->postJson('/store/checkout', qshCheckout($items, ['extras' => ['points' => '1']]))->assertOk();
    $order = Order::query()->with('items')->sole();

    expect((int) $order->discount)->toBe(1500)->and((int) $order->items->sum('discount'))->toBe(1500)
        ->and($order->total)->toBe($byPoints['total'])->and((int) $order->prepaid)->toBe(0)
        ->and($order->adjustmentRows('discount'))->toHaveCount(1)
        ->and($this->claimed)->toBe([['test-points', 1500, true]]);

    $this->get($order->url())->assertOk()->assertSee('نقاط الولاء')->assertSee('− 15 ر.س');
});

it('pays part of an order from a balance after VAT, leaving the VAT and the invoice total alone', function () {
    $seen = [];
    qshBalance('test-balance', 5000, $seen);
    $items = [$this->mug->id => 2];

    $plain = $this->postJson('/store/quote', ['items' => $items, 'method' => 'bank'])->json();
    $paid = $this->postJson('/store/quote', ['items' => $items, 'method' => 'bank', 'email' => 'Sara@Example.com', 'extras' => ['card' => 'GOOD', 'bad key' => 'x', 'nested' => ['x']]])->assertOk()->json();

    expect($paid['total'])->toBe($plain['total'])->and($paid['vat'])->toBe($plain['vat'])
        ->and($paid['adjustments'][0])->toMatchArray(['kind' => 'tender', 'label' => 'بطاقة هدية', 'amount' => '− 50 ر.س'])
        ->and($paid['amount_due'])->toBe('175 ر.س')->and($paid['nothing_due'])->toBeFalse()
        ->and($seen[1]['extras'])->toBe(['card' => 'GOOD'])->and($seen[1]['email'])->toBe('sara@example.com')->and($seen[1]['total'])->toBe(22500);

    $this->postJson('/store/checkout', qshCheckout($items, ['extras' => ['card' => 'GOOD']]))->assertOk();
    $order = Order::query()->sole();

    expect($order->total)->toBe(22500)->and((int) $order->prepaid)->toBe(5000)->and($order->due())->toBe(17500)
        ->and($order->payment_status)->toBe('unpaid')->and($order->payment_method)->toBe('bank')
        ->and($order->adjustmentRows('tender')[0])->toMatchArray(['source' => 'test-balance', 'amount' => 5000, 'ref' => 'card-1'])
        ->and($this->claimed)->toBe([['test-balance', 5000, true]]);

    $this->get($order->url())->assertOk()->assertSee('بطاقة هدية')->assertSee('المتبقي للدفع')->assertSee('175 ر.س');
});

it('caps balances at the order total and completes an order they pay in full with no payment method', function () {
    qshBalance('test-balance', 999999);

    $this->postJson('/store/quote', ['items' => [$this->plate->id => 1], 'extras' => ['card' => 'GOOD']])->assertOk()
        ->assertJsonPath('adjustments.0.amount', '− 75 ر.س')->assertJsonPath('amount_due', '0 ر.س')->assertJsonPath('nothing_due', true);

    $response = $this->postJson('/store/checkout', qshCheckout([$this->plate->id => 1], ['method' => '', 'extras' => ['card' => 'GOOD']]))->assertOk();
    $order = Order::query()->sole();

    expect((int) $order->prepaid)->toBe(7500)->and($order->due())->toBe(0)
        ->and($order->payment_status)->toBe('paid')->and($order->payment_reference)->toBe('balance')
        ->and($order->payment_method)->toBe('balance')->and($order->status)->toBe('processing')
        ->and($response->json('redirect'))->toBe($order->url());

    $this->get($order->url())->assertOk()->assertSee('بطاقة هدية')->assertSee(__('qalam-store::messages.payment_paid'))->assertDontSee(__('qalam-store::messages.how_to_pay'));
    $this->postJson('/store/checkout', qshCheckout([$this->plate->id => 1], ['method' => '']))->assertStatus(422)
        ->assertJsonPath('message', __('qalam-store::messages.invalid_method'));
});

it('rolls the whole order back when a balance is not claimed or its plugin refuses it', function () {
    Hooks::filter('qalam-store.quote.tenders', fn (array $rows, array $context) => match ($context['extras']['card'] ?? '') {
        'ORPHAN' => [...$rows, ['source' => 'test-orphan', 'label' => 'رصيد', 'amount' => 1000]],
        'SPENT' => [...$rows, ['source' => 'test-spent', 'label' => 'رصيد', 'amount' => 1000]],
        'BAD' => [...$rows, ['source' => 'test-spent', 'error' => 'رمز البطاقة غير صحيح.']],
        default => $rows,
    });
    Hooks::filter('qalam-store.checkout.claim', fn (array $rows) => array_map(fn (array $row) => $row['source'] === 'test-spent' ? $row + ['error' => 'نفد رصيد البطاقة.'] : $row, $rows));

    $this->postJson('/store/checkout', qshCheckout([$this->mug->id => 1], ['extras' => ['card' => 'ORPHAN']]))->assertStatus(422)
        ->assertJsonPath('message', __('qalam-store::messages.adjustment_failed'));
    $this->postJson('/store/checkout', qshCheckout([$this->mug->id => 1], ['extras' => ['card' => 'SPENT']]))->assertStatus(422)
        ->assertJsonPath('message', 'نفد رصيد البطاقة.');

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['card' => 'BAD']])->assertOk()
        ->assertJsonPath('notices', ['رمز البطاقة غير صحيح.'])->assertJsonPath('adjustments', []);
    $this->postJson('/store/checkout', qshCheckout([$this->mug->id => 1], ['extras' => ['card' => 'BAD']]))->assertStatus(422)
        ->assertJsonPath('message', 'رمز البطاقة غير صحيح.');

    expect(Order::query()->count())->toBe(0)->and($this->mug->fresh()->stock)->toBe(5);
});

it('lets plugins add fields to the cart and sends them with every quote', function () {
    Hooks::filter('qalam-store.cart.fields', fn (string $html, string $locale) => $html.'<label>بطاقة هدية <input name="extras[card]" data-qs-extra></label><span data-locale="'.$locale.'"></span>');

    $this->get('/store/cart')->assertOk()
        ->assertSee('data-qs-extras', false)->assertSee('name="extras[card]" data-qs-extra', false)->assertSee('data-locale="ar"', false)
        ->assertSee('extras: extras()', false)->assertSee('data-qs-methods', false)->assertSee('data-qs-nothing-due', false);
});

it('takes balances on the first order of a subscription', function () {
    qshBalance('test-balance', 1000);
    $plan = Product::query()->create(['name' => 'اشتراك', 'price' => 3000, 'subscription_interval' => 'month']);
    $quote = (new Pricing(app(PluginManager::class)->instance('qalam-store')))->quote([$plan->id => 1], 'bank', null, 'الرياض', true, ['extras' => ['card' => 'GOOD']]);

    expect(collect($quote['lines'])->every(fn ($l) => isset($l['subscription'])))->toBeTrue()
        ->and($quote['prepaid'])->toBe(1000)->and($quote['amount_due'])->toBe($quote['total'] - 1000);
});

it('lets a renewal take a balance before it is billed, and bills it in full when the claim fails', function () {
    $plan = Product::query()->create(['name' => 'اشتراك', 'price' => 3000, 'subscription_interval' => 'month']);
    $seen = [];
    Hooks::filter('qalam-store.renewal.tenders', function (array $rows, $subscription, Order $order) use (&$seen) {
        $seen[] = [$subscription->id, $order->renewal_period];

        return [...$rows, ['source' => $subscription->email === 'sara@example.com' ? 'test-balance' : 'test-refused', 'label' => 'رصيد', 'amount' => 1000, 'ref' => 'credit-1']];
    });

    foreach (['sara@example.com', 'ali@example.com'] as $email) {
        $this->postJson('/store/checkout', qshCheckout([$plan->id => 1], ['email' => $email]))->assertOk();
        Order::query()->latest('id')->first()->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);
    }

    $this->travelTo(\QalamStore\Models\Subscription::query()->first()->next_payment_at->copy()->addMinute());
    \QalamStore\Subscriptions\Billing::run();

    $taken = Order::query()->where('email', 'sara@example.com')->where('renewal_period', 1)->sole();
    $refused = Order::query()->where('email', 'ali@example.com')->where('renewal_period', 1)->sole();
    expect($seen)->toHaveCount(2)
        ->and($taken->prepaid)->toBe(1000)->and($taken->due())->toBe($taken->total - 1000)->and($taken->adjustmentRows('tender')[0]['source'])->toBe('test-balance')
        ->and($taken->payment_status)->toBe('unpaid')
        ->and($refused->prepaid)->toBe(0)->and($refused->adjustments)->toBeNull()->and($refused->due())->toBe($refused->total);
});
