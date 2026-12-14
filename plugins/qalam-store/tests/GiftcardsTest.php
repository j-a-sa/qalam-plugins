<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use QalamStore\Filament\Resources\GiftCards\Pages\ListCards;
use QalamStore\Giftcards\Card;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Pricing;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qgcCheckout(array $items, array $overrides = []): array
{
    return array_merge([
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => 'bank', 'items' => json_encode($items), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ], $overrides);
}

function qgcCard(int $balance, array $attributes = []): array
{
    $card = Card::issue($attributes + ['kind' => 'gift', 'initial' => $balance, 'delivered_at' => now()]);
    Card::move($card->id, $balance, 'issue');

    return [$card->fresh(), $card->code];
}

function qgcMails(string $to): array
{
    return collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())
        ->filter(fn ($m) => collect($m->getOriginalMessage()->getTo())->contains(fn ($a) => $a->getAddress() === $to))->values()->all();
}

beforeEach(function () {
    config(['mail.default' => 'array']);
    app(Settings::class)->set('plugin.qalam-saudi-business', ['legal_name_ar' => 'متجر قلم', 'vat_number' => '300000000000003']);
    app(Settings::class)->set('plugin.qalam-store', ['bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي', 'shipping_fee' => 25, 'free_shipping_over' => 300, 'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true, 'giftcards_enabled' => true]);
    foreach (['qalam-saudi-business', 'qalam-store'] as $slug) {
        expect(app(PluginManager::class)->activate($slug))->toBe([]);
    }
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 10000, 'stock' => 20]);
    $this->gift = Product::query()->create(['name' => 'بطاقة هدية 100', 'price' => 10000, 'is_gift_card' => true]);
});

it('sells gift cards that are emailed with their code once the order is paid', function () {
    $this->get('/store/cart')->assertOk()->assertSee('name="extras[giftcard]"', false)->assertSee('name="extras[gift_to_email]"', false);

    $this->postJson('/store/checkout', qgcCheckout([$this->gift->id => 2], ['extras' => ['gift_to_name' => 'نورة', 'gift_to_email' => 'Noura@Example.com', 'gift_message' => 'كل عام وأنت بخير']]))->assertOk();
    $order = Order::query()->sole();
    $cards = Card::query()->where('order_id', $order->id)->get();

    expect($cards)->toHaveCount(2)->and($cards->every(fn (Card $c) => ! $c->is_active && $c->balance === 0 && $c->initial === 10000 && $c->email === 'noura@example.com'))->toBeTrue()
        ->and(qgcMails('noura@example.com'))->toBe([]);
    expect(DB::table('qalam_store_giftcards')->value('code'))->not->toContain('-');

    $order->update(['payment_status' => 'paid']);
    $order->update(['status' => 'completed']);
    $cards = $cards->map->fresh();
    $mails = qgcMails('noura@example.com');

    expect($cards->every(fn (Card $c) => $c->is_active && $c->balance === 10000 && $c->delivered_at !== null))->toBeTrue()
        ->and($mails)->toHaveCount(2)
        ->and($mails[0]->getOriginalMessage()->getHtmlBody())->toContain($cards[0]->code)->toContain('نورة')->toContain('سارة أحمد')->toContain('كل عام وأنت بخير');

    $order->update(['payment_status' => 'paid', 'notes' => 'x']);
    expect(qgcMails('noura@example.com'))->toHaveCount(2);
});

it('pays part of an order from a gift card and keeps the rest on it', function () {
    [$card, $code] = qgcCard(10000);
    [$big, $bigCode] = qgcCard(50000);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'method' => 'bank', 'extras' => ['giftcard' => strtolower($code)]])->assertOk()
        ->assertJsonPath('adjustments.0.label', 'بطاقة هدية '.$card->masked())->assertJsonPath('amount_due', '125 ر.س');

    $this->postJson('/store/checkout', qgcCheckout([$this->mug->id => 2], ['extras' => ['giftcard' => $code]]))->assertOk();
    $order = Order::query()->latest('id')->first();

    expect($order->total)->toBe(22500)->and((int) $order->prepaid)->toBe(10000)->and($order->due())->toBe(12500)->and($order->payment_status)->toBe('unpaid')
        ->and($card->fresh()->balance)->toBe(0)->and($card->entries()->first())->type->toBe('redeem')->amount->toBe(-10000);

    $this->postJson('/store/checkout', qgcCheckout([$this->mug->id => 1], ['method' => '', 'extras' => ['giftcard' => $bigCode]]))->assertOk();
    $paid = Order::query()->latest('id')->first();

    expect($paid->payment_status)->toBe('paid')->and($paid->payment_method)->toBe('balance')->and($big->fresh()->balance)->toBe(50000 - 12500);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['giftcard' => $code]])->assertJsonPath('notices', [__('qalam-store::giftcards.empty')]);
});

it('gives the balance back when the order is cancelled and takes it again if staff reopen it', function () {
    [$card, $code] = qgcCard(10000);
    $this->postJson('/store/checkout', qgcCheckout([$this->mug->id => 2], ['extras' => ['giftcard' => $code]]))->assertOk();
    $order = Order::query()->sole();

    $order->update(['status' => 'cancelled']);
    expect($card->fresh()->balance)->toBe(10000);
    $order->update(['status' => 'cancelled', 'notes' => 'again']);
    expect($card->fresh()->balance)->toBe(10000);

    Card::move($card->id, -4000, 'adjust', null, 'spent elsewhere');
    $order->update(['status' => 'processing']);
    expect($card->fresh()->balance)->toBe(0)->and($order->fresh()->admin_notes)->toContain('40 ر.س');
});

it('stops a cancelled gift card order from leaving working cards behind', function () {
    $this->postJson('/store/checkout', qgcCheckout([$this->gift->id => 1]))->assertOk();
    $order = Order::query()->sole();
    $order->update(['payment_status' => 'paid']);
    $card = Card::query()->where('order_id', $order->id)->sole();

    expect($card->is_active)->toBeTrue()->and($card->email)->toBe('sara@example.com');
    $order->update(['status' => 'cancelled']);
    expect($card->fresh()->is_active)->toBeFalse()->and($card->fresh()->problem())->toBe('inactive');
});

it('refuses wrong, used up and expired codes, limits guessing, and keeps gift cards off gift card orders', function () {
    [, $old] = qgcCard(5000, ['expires_at' => now()->subDay()]);
    [, $good] = qgcCard(5000);
    $notice = fn (array $extras, ?array $items = null) => $this->postJson('/store/quote', ['items' => $items ?? [$this->mug->id => 1], 'extras' => $extras])->json('notices');

    expect($notice(['giftcard' => $old]))->toBe([__('qalam-store::giftcards.expired')])
        ->and($notice(['giftcard' => $good], [$this->gift->id => 1]))->toBe([__('qalam-store::giftcards.not_for_gifts')])
        ->and($notice(['gift_to_email' => 'not-an-email'], [$this->gift->id => 1]))->toBe([__('qalam-store::giftcards.invalid_recipient')]);

    for ($i = 0; $i < 10; $i++) {
        expect($notice(['giftcard' => 'WRONG-CODE-'.$i]))->toBe([__('qalam-store::giftcards.invalid')]);
    }

    expect($notice(['giftcard' => $good]))->toBe([__('qalam-store::giftcards.too_many')]);
    $this->postJson('/store/checkout', qgcCheckout([$this->mug->id => 1], ['extras' => ['giftcard' => 'WRONG-CODE-X']]))->assertStatus(422);
    expect(Order::query()->count())->toBe(0);
});

it('refuses the order when the card was spent between the quote and the claim', function () {
    [$card] = qgcCard(3000);
    $rows = [['kind' => 'tender', 'source' => 'gift-cards', 'label' => 'x', 'amount' => 5000, 'ref' => 'card:'.$card->id, 'claimed' => false]];
    $order = new Order(['number' => 'QS-TEST']);
    $order->id = 999;

    $claimed = Hooks::applyFilters('qalam-store.checkout.claim', $rows, $order, []);

    expect($claimed[0])->toHaveKey('error')->and($claimed[0]['claimed'])->toBeFalse()->and($card->fresh()->balance)->toBe(3000);
});

it('lets signed-in members with a verified email use their store credit without a code', function () {
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $member = \QalamMemberships\Models\Member::query()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'password' => 'secret-pass-123', 'email_verified_at' => now()]);
    [$credit] = qgcCard(2000, ['kind' => 'credit', 'email' => 'sara@example.com']);

    $this->get('/store/cart')->assertDontSee('extras[giftcard_credit]', false);
    $this->actingAs($member, 'member');
    $this->get('/store/cart')->assertOk()->assertSee('name="extras[giftcard_credit]"', false)->assertSee('استعمل رصيدي (20 ر.س)');

    $this->postJson('/store/checkout', qgcCheckout([$this->mug->id => 1], ['extras' => ['giftcard_credit' => '1']]))->assertOk();
    expect(Order::query()->sole()->prepaid)->toBe(2000)->and($credit->fresh()->balance)->toBe(0);

    $member->forceFill(['email_verified_at' => null])->save();
    $credit->forceFill(['balance' => 2000])->save();
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['giftcard_credit' => '1']])->assertJsonPath('adjustments', []);
});

it('lets staff issue cards and credit, and adjust balances', function () {
    $admin = User::factory()->role('admin')->create();
    [$card] = qgcCard(5000, ['email' => 'buyer@example.com']);
    $this->actingAs($admin)->get('/admin/qalam-store-gift-cards')->assertOk()->assertSee($card->masked())->assertDontSee($card->code);
    $this->actingAs($admin)->get('/admin/qalam-store-gift-cards/'.$card->id)->assertOk()->assertSee('buyer@example.com');

    Livewire::actingAs($admin)->test(ListCards::class)
        ->callAction('issue', ['kind' => 'credit', 'email' => 'Ali@Example.com', 'amount' => 30, 'send' => true])->assertHasNoActionErrors()
        ->callAction('issue', ['kind' => 'credit', 'email' => 'ali@example.com', 'amount' => 20, 'send' => false])->assertHasNoActionErrors()
        ->callTableAction('adjust', $card, ['amount' => -20, 'note' => 'تصحيح'])->assertHasNoTableActionErrors()
        ->callTableAction('adjust', $card, ['amount' => -500, 'note' => 'كثير']);

    $credit = Card::creditFor('ali@example.com');
    expect($credit->balance)->toBe(5000)->and($credit->entries()->count())->toBe(2)
        ->and(qgcMails('ali@example.com'))->toHaveCount(1)
        ->and($card->fresh()->balance)->toBe(3000)->and($card->entries()->first()->note)->toBe('تصحيح')->and($card->entries()->first()->user_id)->toBe($admin->id)
        ->and(\QalamStore\Giftcards\Feature::giftProducts())->toBe([$this->gift->id]);

    expect($this->actingAs(User::factory()->role('author')->create())->get('/admin/qalam-store-gift-cards')->status())->toBeIn([302, 403]);
});

it('sells gift card products without VAT or shipping and taxes what the card pays for', function () {
    $pricing = new Pricing(app(PluginManager::class)->instance('qalam-store'));
    $alone = $pricing->quote([$this->gift->id => 1], 'bank', null, 'الرياض');
    expect($alone)->vat->toBe(0)->shipping->toBe(0)->total->toBe(10000);

    $mixed = $pricing->quote([$this->gift->id => 3, $this->mug->id => 1], 'bank', null, 'الرياض');
    expect($mixed)->vat->toBe(1631)->shipping->toBe(2500)->total->toBe(42500);

    $this->postJson('/store/checkout', qgcCheckout([$this->gift->id => 1, $this->mug->id => 1]))->assertOk();
    $order = Order::query()->sole();
    expect($order->items()->where('product_id', $this->gift->id)->sole()->tax_category)->toBe('O')
        ->and($order->items()->where('product_id', $this->mug->id)->sole()->tax_category)->toBe('S')
        ->and((int) $order->vat)->toBe(1631);
    $this->get($order->url())->assertOk()->assertSeeInOrder([$this->gift->name, 'خارج نطاق ضريبة القيمة المضافة', $this->mug->name]);

    $order->update(['payment_status' => 'paid']);
    $code = Card::query()->where('order_id', $order->id)->sole()->code;
    $spend = $pricing->quote([$this->mug->id => 1], 'bank', null, 'الرياض', true, ['extras' => ['giftcard' => $code]]);
    expect($spend)->vat->toBe(1631)->total->toBe(12500)->prepaid->toBe(10000)->amount_due->toBe(2500);
});

it('treats gift card products as ordinary products while the feature is off', function () {
    app(Settings::class)->set('plugin.qalam-store', ['giftcards_enabled' => false] + app(Settings::class)->get('plugin.qalam-store'));
    $quote = (new Pricing(app(PluginManager::class)->instance('qalam-store')))->quote([$this->gift->id => 1], 'bank', null, 'الرياض');
    expect($quote)->vat->toBe(1631)->shipping->toBe(2500);

    [, $code] = qgcCard(5000);
    $this->get('/store/cart')->assertOk()->assertDontSee('extras[giftcard]', false);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['giftcard' => $code]])->assertJsonPath('adjustments', []);
    expect($this->actingAs(User::factory()->role('admin')->create())->get('/admin/qalam-store-gift-cards')->status())->toBeIn([302, 403]);
});

function qgcBalance(string $code, string $path = '/gift-cards/balance', array $extra = []): \Illuminate\Testing\TestResponse
{
    return test()->post($path, ['code' => $code, '_t' => Crypt::encryptString((string) (now()->timestamp - 30))] + $extra);
}

it('shows a card\'s balance and expiry on a public page that never echoes or logs the code', function () {
    [$card, $code] = qgcCard(7500, ['expires_at' => now()->addMonths(3)]);
    [, $empty] = qgcCard(0);
    [, $off] = qgcCard(3000, ['is_active' => false]);

    $this->get('/gift-cards/balance')->assertOk()->assertSee('رصيد بطاقة الهدية')->assertSee('name="_website"', false)
        ->assertSee('noindex', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    qgcBalance(strtolower($code))->assertOk()->assertSee('75 ر.س')->assertSee($card->masked())->assertSee(qalam_date($card->expires_at))->assertDontSee($code);

    $unknown = __('qalam-store::giftcards.balance_unknown');
    foreach (['AAAA-BBBB-CCCC-DDDD', $empty, $off] as $tried) {
        qgcBalance($tried)->assertOk()->assertSee($unknown)->assertDontSee($tried)->assertDontSee('ر.س</strong>', false);
    }

    qgcBalance($code, extra: ['_website' => 'http://spam.example'])->assertOk()->assertSee(__('qalam-store::giftcards.balance_retry'))->assertDontSee('75 ر.س');

    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    $this->get('/en/gift-cards/balance')->assertOk()->assertSee('Gift card balance');
    qgcBalance($code, '/en/gift-cards/balance')->assertOk()->assertSee('Valid until');

    $logs = implode('', array_map('file_get_contents', glob(storage_path('logs/*.log')) ?: []));
    expect($logs)->not->toContain($code);
});

it('limits balance guesses together with the cart, and hides the page while gift cards are off', function () {
    [, $code] = qgcCard(5000);

    for ($i = 0; $i < 9; $i++) {
        qgcBalance('ZZZZ-ZZZZ-ZZZZ-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))->assertOk()->assertSee(__('qalam-store::giftcards.balance_unknown'));
    }

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['giftcard' => 'ZZZZ-ZZZZ-ZZZZ-9999']]);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['giftcard' => $code]])->assertJsonPath('notices', [__('qalam-store::giftcards.too_many')]);
    qgcBalance($code)->assertOk()->assertSee(__('qalam-store::giftcards.too_many'))->assertDontSee('50 ر.س');
    qgcBalance($code)->assertStatus(429);

    app(Settings::class)->set('plugin.qalam-store', ['giftcards_enabled' => false] + app(Settings::class)->get('plugin.qalam-store'));
    $this->get('/gift-cards/balance')->assertNotFound();
    $this->travel(11)->minutes();
    qgcBalance($code)->assertNotFound();
});

it('pays the first order of a subscription with a gift card, which then renews by the usual payment method', function () {
    $plan = Product::query()->create(['name' => 'صندوق شهري', 'price' => 3000, 'subscription_interval' => 'month']);
    [$card, $code] = qgcCard(10000);

    $this->postJson('/store/checkout', qgcCheckout([$plan->id => 1], ['extras' => ['giftcard' => $code]]))->assertOk();
    $order = Order::query()->sole();
    $subscription = \QalamStore\Models\Subscription::query()->sole();

    expect($order->payment_status)->toBe('paid')->and($order->payment_reference)->toBe('balance')->and($card->fresh()->balance)->toBe(10000 - (int) $order->total)
        ->and($subscription->original_order_id)->toBe($order->id);

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    \QalamStore\Subscriptions\Billing::run();
    $renewal = Order::query()->where('renewal_period', 1)->sole();

    expect($renewal->payment_method)->toBe('bank')->and($renewal->prepaid)->toBe(0)->and($renewal->payment_status)->toBe('unpaid')
        ->and($card->fresh()->balance)->toBe(10000 - (int) $order->total);
});

it('lets store credit used on a subscription\'s first order pay its renewals too', function () {
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $member = \QalamMemberships\Models\Member::query()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'password' => 'secret-pass-123', 'email_verified_at' => now()]);
    [$credit] = qgcCard(8000, ['kind' => 'credit', 'email' => 'sara@example.com']);
    $plan = Product::query()->create(['name' => 'صندوق شهري', 'price' => 3000, 'subscription_interval' => 'month']);

    $this->actingAs($member, 'member');
    $this->postJson('/store/checkout', qgcCheckout([$plan->id => 1], ['extras' => ['giftcard_credit' => '1']]))->assertOk();
    $first = Order::query()->sole();
    $left = 8000 - (int) $first->total;
    expect($first->payment_status)->toBe('paid')->and($credit->fresh()->balance)->toBe($left);

    $this->postJson('/store/checkout', qgcCheckout([$plan->id => 1], ['email' => 'ali@example.com']))->assertOk();
    Order::query()->latest('id')->first()->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);

    $this->travelTo(\QalamStore\Models\Subscription::query()->first()->next_payment_at->copy()->addMinute());
    \QalamStore\Subscriptions\Billing::run();
    $renewal = Order::query()->where('email', 'sara@example.com')->where('renewal_period', 1)->sole();
    $other = Order::query()->where('email', 'ali@example.com')->where('renewal_period', 1)->sole();

    expect($renewal->prepaid)->toBe($left)->and($renewal->due())->toBe((int) $renewal->total - $left)->and($credit->fresh()->balance)->toBe(0)
        ->and($credit->entries()->where('order_id', $renewal->id)->sole()->amount)->toBe(-$left)
        ->and($other->prepaid)->toBe(0);

    $renewal->update(['status' => 'cancelled']);
    expect($credit->fresh()->balance)->toBe($left);
});

function qgcCreditRenewal(string $method, int $topUp): array
{
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    app(Settings::class)->set('plugin.qalam-store', ['cod_fee' => 10] + app(Settings::class)->get('plugin.qalam-store'));
    $member = \QalamMemberships\Models\Member::query()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'password' => 'secret-pass-123', 'email_verified_at' => now()]);
    [$credit] = qgcCard(2000, ['kind' => 'credit', 'email' => 'sara@example.com']);
    $plan = Product::query()->create(['name' => 'صندوق شهري', 'price' => 3000, 'subscription_interval' => 'month']);

    test()->actingAs($member, 'member');
    test()->postJson('/store/checkout', qgcCheckout([$plan->id => 1], ['method' => $method, 'extras' => ['giftcard_credit' => '1']]))->assertOk();
    Order::query()->sole()->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);
    Card::move($credit->id, $topUp, 'adjust');

    $subscription = \QalamStore\Models\Subscription::query()->sole();
    test()->travelTo($subscription->next_payment_at->copy()->addMinute());
    \QalamStore\Subscriptions\Billing::run();

    return [$subscription->fresh(), Order::query()->where('renewal_period', 1)->sole(), $credit];
}

function qgcPayRenewal(\QalamStore\Models\Subscription $subscription, string $method): \Illuminate\Testing\TestResponse
{
    return test()->post('/store/subscription/pay', ['id' => $subscription->id, 't' => $subscription->token, 'method' => $method]);
}

it('keeps renewal credit within the total when switching to a method with a fee and back', function () {
    [$subscription, $renewal, $credit] = qgcCreditRenewal('bank', 5000);
    expect($renewal->total)->toBe(5500)->and($renewal->prepaid)->toBe(5000)->and($renewal->due())->toBe(500)->and($credit->fresh()->balance)->toBe(0);

    qgcPayRenewal($subscription, 'cod')->assertRedirect($renewal->url());
    $renewal->refresh();
    expect($renewal->payment_method)->toBe('cod')->and($renewal->total)->toBe(6500)->and($renewal->prepaid)->toBe(5000)->and($renewal->due())->toBe(1500)
        ->and($renewal->payment_status)->toBe('unpaid')->and($credit->fresh()->balance)->toBe(0);

    qgcPayRenewal($subscription, 'bank')->assertRedirect($renewal->url());
    $renewal->refresh();
    expect($renewal->total)->toBe(5500)->and($renewal->prepaid)->toBe(5000)->and($renewal->due())->toBe(500)
        ->and($renewal->adjustmentRows('tender')[0]['amount'])->toBe(5000)->and($credit->fresh()->balance)->toBe(0)
        ->and($credit->entries()->where('order_id', $renewal->id)->where('type', 'refund')->exists())->toBeFalse();
});

it('gives back the credit a smaller total no longer needs and completes the renewal without a gateway', function () {
    [$subscription, $renewal, $credit] = qgcCreditRenewal('cod', 6000);
    $due = $subscription->next_payment_at->copy();
    expect($renewal->payment_method)->toBe('cod')->and($renewal->total)->toBe(6500)->and($renewal->prepaid)->toBe(6000)->and($renewal->due())->toBe(500);

    qgcPayRenewal($subscription, 'bank')->assertRedirect($renewal->url());
    $renewal->refresh();

    expect($renewal->total)->toBe(5500)->and($renewal->prepaid)->toBe(5500)->and($renewal->due())->toBe(0)
        ->and($renewal->payment_status)->toBe('paid')->and($renewal->payment_reference)->toBe('balance')->and($renewal->status)->toBe('processing')
        ->and($renewal->adjustmentRows('tender')[0]['amount'])->toBe(5500)
        ->and($credit->fresh()->balance)->toBe(500)
        ->and($credit->entries()->where('order_id', $renewal->id)->where('type', 'refund')->sole()->amount)->toBe(500)
        ->and($subscription->fresh()->next_payment_at->toDateString())->toBe($due->copy()->addMonthNoOverflow()->toDateString());

    $renewal->update(['status' => 'cancelled']);
    expect($credit->fresh()->balance)->toBe(6000);
});

it('leaves the renewal as it was when the credit cannot be given back', function () {
    [$subscription, $renewal, $credit] = qgcCreditRenewal('cod', 6000);
    Hooks::filter('qalam-store.checkout.release', fn (array $rows) => array_map(fn ($row) => ['released' => false] + $row, $rows), 30);

    qgcPayRenewal($subscription, 'bank')->assertRedirect($subscription->url().'&done=invalid');
    $renewal->refresh();

    expect($renewal->payment_method)->toBe('cod')->and($renewal->total)->toBe(6500)->and($renewal->prepaid)->toBe(6000)
        ->and($renewal->payment_status)->toBe('unpaid')->and($credit->fresh()->balance)->toBe(0);
});

it('saves the gift card setting on products from the dashboard', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\QalamStore\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $this->mug->getRouteKey()])
        ->assertFormFieldVisible('is_gift_card')
        ->fillForm(['name' => 'بطاقة هدية 150', 'price' => 150, 'is_gift_card' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $product = $this->mug->fresh();
    expect($product->name)->toBe('بطاقة هدية 150')->and($product->price)->toBe(15000)->and((bool) $product->is_gift_card)->toBeTrue();

    Livewire::test(\QalamStore\Filament\Resources\Products\Pages\CreateProduct::class)
        ->fillForm(['name' => 'بطاقة هدية 50', 'price' => 50, 'is_gift_card' => true])
        ->call('create')
        ->assertHasNoFormErrors();
    expect((bool) Product::query()->where('name', 'بطاقة هدية 50')->sole()->is_gift_card)->toBeTrue();

    app(Settings::class)->set('plugin.qalam-store', ['giftcards_enabled' => false] + (array) app(Settings::class)->get('plugin.qalam-store', []));
    Livewire::test(\QalamStore\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $this->gift->getRouteKey()])
        ->assertFormFieldHidden('is_gift_card')
        ->fillForm(['name' => 'بطاقة هدية مئة'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($this->gift->fresh()->name)->toBe('بطاقة هدية مئة')->and((bool) $this->gift->fresh()->is_gift_card)->toBeTrue();
});
