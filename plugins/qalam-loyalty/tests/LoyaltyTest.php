<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamLoyalty\Filament\Resources\Entries\Pages\ListEntries;
use QalamLoyalty\Models\Account;
use QalamLoyalty\Models\Entry;
use QalamLoyalty\Plugin;
use QalamMemberships\Models\Member;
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
    app(Settings::class)->set('plugin.qalam-store', ['bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي', 'shipping_fee' => 25, 'free_shipping_over' => 300, 'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true]);
    foreach (['qalam-saudi-business', 'qalam-store', 'qalam-memberships', 'qalam-loyalty'] as $slug) {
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
    app(Settings::class)->set('plugin.qalam-loyalty', ['point_value' => 5, 'min_points' => 100, 'max_percent' => 50, 'earn_rate' => 1]);
    Account::move($this->member->id, 3000, 'adjust');
    $this->actingAs($this->member, 'member');

    $this->get('/store/cart')->assertOk()->assertSee('name="extras[loyalty_points]"', false)->assertSee('3,000 نقطة، خصم 150 ر.س');
    $pricing = new Pricing(app(PluginManager::class)->instance('qalam-store'));
    $quote = $pricing->quote([$this->mug->id => 2], 'bank', null, 'الرياض', true, ['extras' => ['loyalty_points' => '1']]);

    expect($quote['adjustments'])->toHaveCount(1)->and($quote['adjustments'][0])->toMatchArray(['kind' => 'discount', 'source' => 'qalam-loyalty', 'amount' => 10000, 'label' => '2,000 نقطة'])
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
        ->assertJsonPath('notices', [__('qalam-loyalty::messages.cannot_use', ['min' => 100])]);

    $rows = [['kind' => 'discount', 'source' => 'qalam-loyalty', 'label' => 'x', 'amount' => 500, 'ref' => 'member:'.$this->member->id.':100', 'claimed' => false]];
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

    $this->get('/loyalty/r/'.$code)->assertRedirect(\QalamMemberships\Plugin::url('/join'))->assertCookie(Plugin::COOKIE, $code, false);
    $this->get('/loyalty/r/ZZZZZZZZ')->assertRedirect(url('/'))->assertCookieMissing(Plugin::COOKIE);

    request()->cookies->set(Plugin::COOKIE, $code);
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

    request()->cookies->set(Plugin::COOKIE, Account::for($friend->id)->referral_code);
    Hooks::doAction('qalam-memberships.joined', $friend);
    expect(Account::for($friend->id)->referred_by)->toBe($this->member->id);
});

it('shows members their points, invite link and history, and sends guests to log in', function () {
    $this->get('/loyalty')->assertRedirect(\QalamMemberships\Plugin::url('/login').'?return='.rawurlencode('/loyalty'));

    Account::move($this->member->id, 450, 'adjust', null, 'هدية ترحيب');
    $this->actingAs($this->member, 'member');
    $this->get('/loyalty')->assertOk()->assertSee('نقاطي')->assertSee('450')->assertSee('هدية ترحيب')
        ->assertSee(route('qalam-loyalty.invite', ['code' => Account::for($this->member->id)->referral_code]), false)->assertSee('22.50 ر.س', false);

    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    $this->get('/en/loyalty')->assertOk()->assertSee('My points')->assertSee('Invite friends');
});

it('keeps a ledger staff can read and adjust', function () {
    $admin = User::factory()->role('admin')->create();
    Account::move($this->member->id, 300, 'adjust', null, 'افتتاح');
    $this->actingAs($admin)->get('/admin/qalam-loyalty')->assertOk()->assertSee('سارة')->assertSee('افتتاح');

    Livewire::actingAs($admin)->test(ListEntries::class)
        ->callAction('adjust', ['member' => $this->member->id, 'points' => -100, 'note' => 'تصحيح'])->assertHasNoActionErrors()
        ->callAction('adjust', ['member' => $this->member->id, 'points' => -1000, 'note' => 'كثير']);

    expect(Account::for($this->member->id)->points)->toBe(200)
        ->and(Entry::query()->latest('id')->first())->note->toBe('تصحيح')->user_id->toBe($admin->id);
    expect($this->actingAs(User::factory()->role('author')->create())->get('/admin/qalam-loyalty')->status())->toBeIn([302, 403]);
});
