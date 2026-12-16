<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamMemberships\Models\Member;
use QalamStore\Filament\Resources\Loyalty\Pages\ListEntries;
use QalamStore\Loyalty\Account;
use QalamStore\Loyalty\Entry;
use QalamStore\Loyalty\Feature;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Pricing;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qlCheckout(array $items, array $overrides = []): array
{
    return array_merge([
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => 'bank', 'items' => json_encode($items), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ], $overrides);
}

function qlMember(string $email = 'sara@example.com', string $name = 'سارة'): Member
{
    return Member::query()->create(['name' => $name, 'email' => $email, 'password' => 'secret-pass-123', 'status' => 'active', 'email_verified_at' => now()]);
}

beforeEach(function () {
    app(Settings::class)->set('plugin.qalam-saudi-business', ['legal_name_ar' => 'متجر قلم', 'vat_number' => '300000000000003']);
    app(Settings::class)->set('plugin.qalam-store', ['bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي', 'shipping_fee' => 25, 'free_shipping_over' => 300, 'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true, 'loyalty_enabled' => true]);
    foreach (['qalam-saudi-business', 'qalam-store', 'qalam-memberships'] as $slug) {
        expect(app(PluginManager::class)->activate($slug))->toBe([]);
    }
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 10000, 'stock' => 20]);
    $this->member = qlMember();
});

it('gives members points for paid orders, and none to guests', function () {
    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 1]))->assertOk();
    Order::query()->sole()->update(['payment_status' => 'paid']);
    expect(Entry::query()->count())->toBe(0);

    $this->actingAs($this->member, 'member');
    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 2]))->assertOk();
    $order = Order::query()->latest('id')->first();
    expect(Account::for($this->member->id)->points)->toBe(0);

    $order->update(['payment_status' => 'paid']);
    $order->update(['status' => 'completed']);
    expect(Account::for($this->member->id)->points)->toBe(200)
        ->and(Entry::query()->sole())->type->toBe('earn')->order_id->toBe($order->id);
});

it('takes points off the taxed price at checkout, within the minimum and the share of the order', function () {
    app(Settings::class)->set('plugin.qalam-store', app(Settings::class)->get('plugin.qalam-store') + ['loyalty_point_value' => 5, 'loyalty_min_points' => 100, 'loyalty_max_percent' => 50, 'loyalty_earn_rate' => 1]);
    Account::move($this->member->id, 3000, 'adjust');
    $this->actingAs($this->member, 'member');

    $this->get('/store/cart')->assertOk()->assertSee('name="extras[loyalty_points]"', false)->assertSee('3,000 نقطة، خصم 150 ر.س');
    $pricing = new Pricing(app(PluginManager::class)->instance('qalam-store'));
    $quote = $pricing->quote([$this->mug->id => 2], 'bank', null, 'الرياض', true, ['extras' => ['loyalty_points' => '1']]);

    expect($quote['adjustments'])->toHaveCount(1)->and($quote['adjustments'][0])->toMatchArray(['kind' => 'discount', 'source' => 'loyalty', 'amount' => 10000, 'label' => '2,000 نقطة'])
        ->and($quote['discount'])->toBe(10000)->and($quote['total'])->toBe(12500)->and($quote['vat'])->toBe(1630)->and($pricing->quote([$this->mug->id => 2], 'bank', null, 'الرياض')['vat'])->toBe(2935);

    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 2], ['extras' => ['loyalty_points' => '1']]))->assertOk();
    $order = Order::query()->sole();

    expect((int) $order->discount)->toBe(10000)->and(Account::for($this->member->id)->points)->toBe(1000);

    $order->update(['payment_status' => 'paid']);
    expect(Account::for($this->member->id)->points)->toBe(1100);
});

it('refuses points below the minimum and points spent before the order is placed', function () {
    Account::move($this->member->id, 50, 'adjust');
    $this->actingAs($this->member, 'member');

    $this->get('/store/cart')->assertOk()->assertDontSee('extras[loyalty_points]', false);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['loyalty_points' => '1']])
        ->assertJsonPath('notices', [__('qalam-store::loyalty.cannot_use', ['min' => 100])]);

    $rows = [['kind' => 'discount', 'source' => 'loyalty', 'label' => 'x', 'amount' => 500, 'ref' => 'member:'.$this->member->id.':100', 'claimed' => false]];
    $claimed = Hooks::applyFilters('qalam-store.checkout.claim', $rows, tap(new Order(['number' => 'QS-T']), fn ($o) => $o->id = 77), []);
    expect($claimed[0])->toHaveKey('error')->and(Account::for($this->member->id)->points)->toBe(50);

    $other = qlMember('ali@example.com', 'علي');
    Account::move($other->id, 500, 'adjust');
    $rows[0]['ref'] = 'member:'.$other->id.':100';
    $claimed = Hooks::applyFilters('qalam-store.checkout.claim', $rows, tap(new Order(['number' => 'QS-T']), fn ($o) => $o->id = 78), []);
    expect($claimed[0])->toHaveKey('error')->and(Account::for($other->id)->points)->toBe(500);
});

it('gives points back when an order is cancelled and takes them again when it is reopened', function () {
    Account::move($this->member->id, 1000, 'adjust');
    $this->actingAs($this->member, 'member');
    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 2], ['extras' => ['loyalty_points' => '1']]))->assertOk();
    $order = Order::query()->sole();
    $order->update(['payment_status' => 'paid']);
    $earned = Account::for($this->member->id)->points;

    expect($earned)->toBe(150);
    $order->update(['status' => 'cancelled']);
    expect(Account::for($this->member->id)->points)->toBe(1000);
    $order->update(['status' => 'cancelled', 'notes' => 'again']);
    expect(Account::for($this->member->id)->points)->toBe(1000);

    $order->update(['status' => 'processing']);
    expect(Account::for($this->member->id)->points)->toBe(150);
});

it('gives both sides points through an invite link once the friend\'s first order is paid', function () {
    $code = Account::for($this->member->id)->referral_code;

    $this->get('/loyalty/r/'.$code)->assertRedirect(\QalamMemberships\Plugin::url('/join'))->assertCookie(Feature::COOKIE, $code, false);
    $this->get('/loyalty/r/ZZZZZZZZ')->assertRedirect(url('/'))->assertCookieMissing(Feature::COOKIE);

    request()->cookies->set(Feature::COOKIE, $code);
    $friend = qlMember('friend@example.com', 'صديق');
    Hooks::doAction('qalam-memberships.joined', $friend);
    expect(Account::for($friend->id)->referred_by)->toBe($this->member->id);

    $this->actingAs($friend, 'member');
    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 1]))->assertOk();
    expect(Account::for($this->member->id)->points)->toBe(0);

    Order::query()->sole()->update(['payment_status' => 'paid']);
    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 1]))->assertOk();
    Order::query()->latest('id')->first()->update(['payment_status' => 'paid']);

    expect(Account::for($this->member->id)->points)->toBe(200)
        ->and(Account::for($friend->id)->points)->toBe(100 + 100 + 100)
        ->and(Entry::query()->where('type', 'referral')->count())->toBe(2);

    request()->cookies->set(Feature::COOKIE, Account::for($friend->id)->referral_code);
    Hooks::doAction('qalam-memberships.joined', $friend);
    expect(Account::for($friend->id)->referred_by)->toBe($this->member->id);
});

it('shows members their points, invite link and history, and sends guests to log in', function () {
    $this->get('/loyalty')->assertRedirect(\QalamMemberships\Plugin::url('/login').'?return='.rawurlencode('/loyalty'));

    Account::move($this->member->id, 450, 'adjust', null, 'هدية ترحيب');
    $this->actingAs($this->member, 'member');
    $this->get('/loyalty')->assertOk()->assertSee('نقاطي')->assertSee('450')->assertSee('هدية ترحيب')
        ->assertSee(route('qalam-store.loyalty-invite', ['code' => Account::for($this->member->id)->referral_code]), false)->assertSee('22.50 ر.س', false);

    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    $this->get('/en/loyalty')->assertOk()->assertSee('My points')->assertSee('Invite friends');
});

it('keeps a ledger staff can read and adjust', function () {
    $admin = User::factory()->role('admin')->create();
    Account::move($this->member->id, 300, 'adjust', null, 'افتتاح');
    $this->actingAs($admin)->get('/admin/qalam-store-loyalty')->assertOk()->assertSee('سارة')->assertSee('افتتاح');

    Livewire::actingAs($admin)->test(ListEntries::class)
        ->callAction('adjust', ['member' => $this->member->id, 'points' => -100, 'note' => 'تصحيح'])->assertHasNoActionErrors()
        ->callAction('adjust', ['member' => $this->member->id, 'points' => -1000, 'note' => 'كثير']);

    expect(Account::for($this->member->id)->points)->toBe(200)
        ->and(Entry::query()->latest('id')->first())->note->toBe('تصحيح')->user_id->toBe($admin->id);
    expect($this->actingAs(User::factory()->role('author')->create())->get('/admin/qalam-store-loyalty')->status())->toBeIn([302, 403]);
});

it('stays off until switched on, and while Memberships is inactive', function () {
    Account::move($this->member->id, 3000, 'adjust');
    $this->actingAs($this->member, 'member');
    $this->get('/store/cart')->assertOk()->assertSee('extras[loyalty_points]', false);

    app(Settings::class)->set('plugin.qalam-store', ['loyalty_enabled' => false] + app(Settings::class)->get('plugin.qalam-store'));
    $this->get('/store/cart')->assertOk()->assertDontSee('extras[loyalty_points]', false);
    $this->get('/loyalty')->assertNotFound();
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'extras' => ['loyalty_points' => '1']])->assertJsonPath('adjustments', []);
    expect($this->actingAs(User::factory()->role('admin')->create())->get('/admin/qalam-store-loyalty')->status())->toBeIn([302, 403]);

    app(Settings::class)->set('plugin.qalam-store', ['loyalty_enabled' => true] + app(Settings::class)->get('plugin.qalam-store'));
    app(PluginManager::class)->deactivate('qalam-memberships');
    expect(Feature::enabled())->toBeFalse();
});

it('earns no points on gift cards and keeps points off their price', function () {
    app(Settings::class)->set('plugin.qalam-store', ['giftcards_enabled' => true] + app(Settings::class)->get('plugin.qalam-store'));
    $gift = Product::query()->create(['name' => 'بطاقة هدية', 'price' => 20000, 'is_gift_card' => true]);
    Account::move($this->member->id, 10000, 'adjust');
    $this->actingAs($this->member, 'member');

    $quote = (new Pricing(app(PluginManager::class)->instance('qalam-store')))->quote([$this->mug->id => 1, $gift->id => 1], 'bank', null, 'الرياض', true, ['extras' => ['loyalty_points' => '1']]);
    expect($quote['adjustments'][0]['amount'])->toBe(5000)->and(collect($quote['lines'])->firstWhere('id', $gift->id)['discount'])->toBe(0);

    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 1, $gift->id => 1]))->assertOk();
    Order::query()->sole()->update(['payment_status' => 'paid']);
    expect(Entry::query()->where('type', 'earn')->sole()->points)->toBe(100);
});

it('takes points off the first order of a subscription, not its renewals', function () {
    Account::move($this->member->id, 1000, 'adjust');
    $plan = Product::query()->create(['name' => 'صندوق شهري', 'price' => 10000, 'subscription_interval' => 'month']);
    $this->actingAs($this->member, 'member');

    $this->postJson('/store/checkout', qlCheckout([$plan->id => 1], ['extras' => ['loyalty_points' => '1']]))->assertOk();
    $order = Order::query()->sole();
    expect((int) $order->discount)->toBe(5000)->and(Account::for($this->member->id)->points)->toBe(0);

    $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);
    $subscription = \QalamStore\Models\Subscription::query()->sole();
    expect($subscription->price)->toBe(10000);

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    \QalamStore\Subscriptions\Billing::run();
    expect((int) Order::query()->where('renewal_period', 1)->sole()->discount)->toBe(0);
});

it('knows the signed-in member on the cart and checkout requests a browser sends', function () {
    Account::move($this->member->id, 1000, 'adjust');
    $login = $this->post('/members/login', ['email' => 'sara@example.com', 'password' => 'secret-pass-123', '_t' => Crypt::encryptString((string) (now()->timestamp - 30))]);
    $cookie = $login->getCookie(config('session.cookie'), false);
    expect($cookie)->not->toBeNull();
    $this->app['auth']->forgetGuards();
    $this->app['session.store']->flush();

    $quote = $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie->getValue())
        ->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['loyalty_points' => '1']])->assertOk();
    expect($quote->json('adjustments.0.source'))->toBe('loyalty');

    $this->app['auth']->forgetGuards();
    $this->app['session.store']->flush();
    $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie->getValue())
        ->postJson('/store/checkout', qlCheckout([$this->mug->id => 1], ['extras' => ['loyalty_points' => '1']]))->assertOk();
    expect((int) Order::query()->sole()->discount)->toBe(5000)->and(Account::for($this->member->id)->points)->toBe(0);

    $this->app['auth']->forgetGuards();
    $this->app['session.store']->flush();
    $this->unencryptedCookies = [];
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'extras' => ['loyalty_points' => '1']])->assertJsonPath('adjustments', []);
});

it('takes the invite points back when the order that earned them is cancelled', function () {
    request()->cookies->set(Feature::COOKIE, Account::for($this->member->id)->referral_code);
    $friend = qlMember('friend@example.com', 'صديق');
    Hooks::doAction('qalam-memberships.joined', $friend);
    $this->actingAs($friend, 'member');
    $this->postJson('/store/checkout', qlCheckout([$this->mug->id => 1]))->assertOk();
    $order = Order::query()->sole();
    $order->update(['payment_status' => 'paid']);

    expect(Account::for($this->member->id)->points)->toBe(200)->and(Account::for($friend->id)->points)->toBe(200);

    $order->update(['status' => 'cancelled']);
    expect(Account::for($this->member->id)->points)->toBe(0)->and(Account::for($friend->id)->points)->toBe(0);
    $order->update(['status' => 'cancelled', 'notes' => 'again']);
    expect(Account::for($this->member->id)->points)->toBe(0)->and(Account::for($friend->id)->points)->toBe(0);

    $order->update(['status' => 'processing']);
    expect(Account::for($this->member->id)->points)->toBe(200)->and(Account::for($friend->id)->points)->toBe(200);
});
