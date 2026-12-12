<?php

use App\Core\Dates\QalamDate;
use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamStore\Expiry;
use QalamStore\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use QalamStore\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use QalamStore\Filament\Resources\Subscriptions\SubscriptionResource;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Models\Subscription;
use QalamStore\Subscriptions\Billing;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qsubCheckout(array $items, array $overrides = []): array
{
    return array_merge([
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => 'bank', 'items' => json_encode($items), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ], $overrides);
}

function qsubBuy(Product $product, array $overrides = []): Order
{
    test()->postJson('/store/checkout', qsubCheckout([$product->id => 1], $overrides))->assertOk()->assertJson(['ok' => true]);

    return Order::query()->latest('id')->firstOrFail();
}

function qsubPay(Order $order): void
{
    $order->fresh()->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);
}

function qsubSubjects(): array
{
    return collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all())
        ->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
}

beforeEach(function () {
    config(['mail.default' => 'array']);
    app(Settings::class)->set('plugin.qalam-saudi-business', ['legal_name_ar' => 'متجر قلم', 'vat_number' => '300000000000003']);
    app(Settings::class)->set('plugin.qalam-store', [
        'bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي',
        'shipping_fee' => 25, 'free_shipping_over' => 300, 'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true, 'cod_fee' => 10,
    ]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $this->box = Product::query()->create(['name' => 'صندوق القهوة', 'price' => 10000, 'stock' => 10, 'subscription_interval' => 'month']);
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 5000, 'stock' => 5]);
});

it('shows the price per period and sells a subscription on its own, one at a time', function () {
    $this->get('/store/'.$this->box->slug)->assertOk()->assertSee('100 ر.س')->assertSee('شهرياً')->assertSee('يتجدد تلقائياً حتى تلغيه');
    $this->get('/store')->assertOk()->assertSee('شهرياً');

    app()->setLocale('en');
    expect($this->box->fresh()->toCard('store')['per'])->toBe('per month');
    app()->setLocale('ar');

    $this->postJson('/store/quote', ['items' => [$this->box->id => 3]])->assertOk()
        ->assertJsonPath('lines.0.quantity', 1)->assertJsonPath('lines.0.max', 1)->assertJsonCount(0, 'errors');

    $mixed = $this->postJson('/store/quote', ['items' => [$this->box->id => 1, $this->mug->id => 1]])->assertOk();
    expect($mixed->json('errors'))->toContain(__('qalam-store::subscriptions.cart_alone'));

    $this->postJson('/store/checkout', qsubCheckout([$this->box->id => 1, $this->mug->id => 1]))->assertStatus(422)->assertJson(['ok' => false]);
    expect(Order::query()->count())->toBe(0);
});

it('creates the subscription when the first order is paid, after the free trial and with the signup fee', function () {
    $this->box->update(['subscription_signup_fee' => 5000, 'subscription_trial_days' => 14, 'subscription_renewals' => 6]);

    $quote = $this->postJson('/store/quote', ['items' => [$this->box->id => 1], 'method' => 'bank'])->assertOk();
    expect($quote->json('lines'))->toHaveCount(2)
        ->and($quote->json('lines.0.total'))->toBe('0 ر.س')
        ->and($quote->json('lines.1.fixed'))->toBeTrue()
        ->and($quote->json('lines.1.total'))->toBe('50 ر.س')
        ->and($quote->json('total'))->toBe('75 ر.س');

    $order = qsubBuy($this->box);
    expect($order->total)->toBe(7500)->and($order->items)->toHaveCount(2)
        ->and($order->subscription_terms)->toMatchArray(['price' => 10000, 'interval' => 'month', 'trial_days' => 14, 'signup_fee' => 5000, 'renewals' => 6])
        ->and(Subscription::query()->count())->toBe(0)
        ->and($this->box->fresh()->stock)->toBe(9);

    qsubPay($order);

    $subscription = Subscription::query()->sole();
    expect($subscription)->status->toBe('active')->price->toBe(10000)->renewals_limit->toBe(6)->renewals_count->toBe(0)
        ->original_order_id->toBe($order->id)->customer_name->toBe('سارة أحمد')
        ->and($subscription->next_payment_at->toDateString())->toBe(now()->addDays(14)->toDateString())
        ->and($order->fresh())->subscription_id->toBe($subscription->id)->renewal_period->toBe(0);

    qsubPay($order);
    expect(Subscription::query()->count())->toBe(1);

    $this->get($order->fresh()->url())->assertOk()->assertSee($subscription->url(), false);
});

it('starts a free trial at once when nothing is due today', function () {
    $this->box->update(['subscription_trial_days' => 7]);
    app(Settings::class)->set('plugin.qalam-store', array_merge((array) app(Settings::class)->get('plugin.qalam-store', []), ['shipping_fee' => 0]));

    $response = $this->postJson('/store/checkout', qsubCheckout([$this->box->id => 1]))->assertOk();
    $order = Order::query()->sole();

    expect($order->total)->toBe(0)->and($order->payment_status)->toBe('paid')
        ->and($response->json('redirect'))->toBe($order->url())
        ->and(Subscription::query()->sole()->status)->toBe('active');
});

it('creates one renewal order per period with VAT and the ZATCA QR, however often the job runs', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    $due = $subscription->next_payment_at;
    expect($due->toDateString())->toBe(now()->addMonthNoOverflow()->toDateString());

    expect(Billing::run())->toBe(0);
    $this->travelTo($due->copy()->addMinute());

    Billing::run();
    Billing::run();
    $this->artisan('qalam-store:renew-subscriptions')->assertSuccessful();

    $renewals = Order::query()->where('subscription_id', $subscription->id)->where('renewal_period', '>', 0)->get();
    expect($renewals)->toHaveCount(1);
    $renewal = $renewals->first();
    expect($renewal)->renewal_period->toBe(1)->payment_status->toBe('unpaid')->payment_method->toBe('bank')
        ->subtotal->toBe(10000)->shipping->toBe(2500)->total->toBe(12500)->vat->toBe(1631)->seller_vat->toBe('300000000000003')
        ->and((float) $renewal->vat_rate)->toBe(15.0)
        ->and($this->box->fresh()->stock)->toBe(8)
        ->and(collect(qsubSubjects())->filter(fn ($s) => str_contains($s, 'حان موعد تجديد'))->count())->toBe(1);

    $this->get($renewal->url())->assertOk()->assertSee('فاتورة ضريبية مبسطة')->assertSee('<svg', false)->assertSee('125 ر.س');

    expect(fn () => Order::query()->create(['status' => 'pending', 'payment_method' => 'bank', 'customer_name' => 'x', 'phone' => '0551234567', 'address' => [], 'subtotal' => 1, 'total' => 1, 'subscription_id' => $subscription->id, 'renewal_period' => 1]))
        ->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);

    $this->travelTo($due->copy()->addDays(5));
    expect(Expiry::run())->toBe(0)->and($renewal->fresh()->status)->toBe('pending');

    qsubPay($renewal);
    $subscription->refresh();
    expect($subscription->renewals_count)->toBe(1)->and($subscription->status)->toBe('active')
        ->and($subscription->next_payment_at->toDateString())->toBe($due->copy()->addMonthNoOverflow()->toDateString())
        ->and(collect(qsubSubjects())->contains(fn ($s) => str_contains($s, 'تم تجديد اشتراكك')))->toBeTrue();

    Billing::run();
    expect(Order::query()->where('subscription_id', $subscription->id)->count())->toBe(2);
});

it('lets the customer pay an overdue renewal with another payment method', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    $renewal = $subscription->openRenewal();

    $this->get($subscription->url())->assertOk()->assertSee($renewal->number)->assertSee('دفع التجديد')->assertSee('value="cod"', false);

    $this->post('/store/subscription/pay', ['id' => $subscription->id, 't' => $subscription->token, 'method' => 'cod'])->assertRedirect($renewal->url());
    expect($renewal->fresh())->payment_method->toBe('cod')->fees->toBe(1000)->total->toBe(13500)
        ->and($subscription->fresh()->payment_method)->toBe('cod');
});

it('makes an unpaid renewal past due after the grace period and expires the subscription after twice that', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    $due = $subscription->next_payment_at->copy();
    $this->travelTo($due->copy()->addMinute());
    Billing::run();
    $renewal = $subscription->openRenewal();
    expect($subscription->fresh()->status)->toBe('active')->and($this->box->fresh()->stock)->toBe(8);

    $this->travelTo($due->copy()->addDays(7)->addMinute());
    Billing::run();
    Billing::run();
    expect($subscription->fresh()->status)->toBe('past_due')
        ->and(collect(qsubSubjects())->filter(fn ($s) => str_contains($s, 'لم يُدفع بعد'))->count())->toBe(1);

    $this->travelTo($due->copy()->addDays(14)->addMinute());
    Billing::run();
    Billing::run();
    expect($subscription->fresh())->status->toBe('expired')->ended_at->not->toBeNull()
        ->and($renewal->fresh()->status)->toBe('cancelled')
        ->and($this->box->fresh()->stock)->toBe(9)
        ->and(collect(qsubSubjects())->filter(fn ($s) => str_contains($s, 'انتهى اشتراكك'))->count())->toBe(1)
        ->and(Order::query()->where('subscription_id', $subscription->id)->count())->toBe(2);
});

it('ends the subscription after its last renewal', function () {
    $this->box->update(['subscription_renewals' => 1, 'subscription_interval' => 'week']);
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    expect($subscription->next_payment_at->toDateString())->toBe(now()->addWeek()->toDateString());

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    qsubPay($subscription->openRenewal());

    $this->travelTo($subscription->fresh()->next_payment_at->copy()->addMinute());
    Billing::run();
    expect($subscription->fresh()->status)->toBe('expired')
        ->and(Order::query()->where('subscription_id', $subscription->id)->count())->toBe(2);
});

it('lets the customer cancel at the end of the paid period', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();

    $this->get($subscription->url())->assertOk()->assertSee('إلغاء الاشتراك')->assertSee($subscription->number());
    $this->post('/store/subscription/cancel', ['id' => $subscription->id, 't' => $subscription->token])->assertRedirect($subscription->url().'&done=cancelled');

    expect($subscription->fresh())->status->toBe('active')->cancel_at_period_end->toBeTrue()
        ->and(collect(qsubSubjects())->contains(fn ($s) => str_contains($s, 'تم إلغاء اشتراكك')))->toBeTrue();
    $this->get($subscription->url())->assertOk()->assertDontSee('data-qs-sub-next', false);

    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    expect($subscription->fresh()->status)->toBe('cancelled')
        ->and(Order::query()->where('subscription_id', $subscription->id)->count())->toBe(1);
});

it('cancels a past due subscription at once with its unpaid renewal', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    $this->travelTo($subscription->next_payment_at->copy()->addDays(8));
    Billing::run();
    $renewal = $subscription->openRenewal();

    $this->post('/store/subscription/cancel', ['id' => $subscription->id, 't' => $subscription->token])->assertRedirect();
    expect($subscription->fresh()->status)->toBe('cancelled')->and($renewal->fresh()->status)->toBe('cancelled');
});

it('never shows or changes a subscription without its own secret link', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $mine = Subscription::query()->sole();
    $theirs = qsubBuy($this->box, ['name' => 'خالد', 'phone' => '0559876543', 'email' => 'khalid@example.com']);
    qsubPay($theirs);
    $other = Subscription::query()->latest('id')->first();
    expect($other->id)->not->toBe($mine->id);

    $this->get('/store/subscription/'.$other->id.'?t='.$mine->token)->assertNotFound();
    $this->get('/store/subscription/'.$other->id)->assertNotFound();
    $this->get('/store/subscription/'.$mine->id.'?t='.$mine->token)->assertOk()->assertDontSee('خالد');

    $this->post('/store/subscription/cancel', ['id' => $other->id, 't' => $mine->token])->assertNotFound();
    $this->post('/store/subscription/card', ['id' => $other->id, 't' => $mine->token])->assertNotFound();
    $this->post('/store/subscription/pay', ['id' => $other->id, 't' => $mine->token, 'method' => 'bank'])->assertNotFound();
    $this->post('/store/subscription/cancel', ['id' => $other->id, 't' => ['x']])->assertNotFound();

    expect($other->fresh())->status->toBe('active')->cancel_at_period_end->toBeFalse()
        ->and($other->fresh()->toArray())->not->toHaveKey('token')->not->toHaveKey('card_token');
});

it('lets staff with the orders permission list, filter, pause, resume, reschedule and cancel subscriptions', function () {
    qsubPay(qsubBuy($this->box));
    $first = Subscription::query()->sole();
    qsubPay(qsubBuy($this->box, ['phone' => '0559876543']));
    $second = Subscription::query()->latest('id')->first();
    $second->update(['status' => 'past_due']);

    $this->actingAs(User::factory()->role('editor')->create());
    $this->get(SubscriptionResource::getUrl('index'))->assertForbidden();
    $this->get(SubscriptionResource::getUrl('view', ['record' => $first]))->assertForbidden();

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ListSubscriptions::class)->assertOk()->assertSee($first->number())->assertCanSeeTableRecords([$first, $second])
        ->filterTable('status', 'past_due')->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);

    Livewire::test(ViewSubscription::class, ['record' => $first->id])->assertOk()->assertSee($first->originalOrder->number)
        ->callAction('pause')->assertHasNoActionErrors();
    expect($first->fresh()->status)->toBe('on_hold');

    $this->travelTo($first->next_payment_at->copy()->addDay());
    Billing::run();
    expect(Order::query()->where('subscription_id', $first->id)->count())->toBe(1);

    Livewire::test(ViewSubscription::class, ['record' => $first->id])->callAction('resume')->assertHasNoActionErrors();
    expect($first->fresh()->status)->toBe('active');

    $siteTime = now(app(QalamDate::class)->settings()->timezone)->addDays(20);
    Livewire::test(ViewSubscription::class, ['record' => $first->id])
        ->callAction('reschedule', data: ['next_payment_at' => $siteTime->format('Y-m-d H:i')])->assertHasNoActionErrors();
    expect($first->fresh()->next_payment_at->setTimezone($siteTime->getTimezone())->format('Y-m-d H:i'))->toBe($siteTime->format('Y-m-d H:i'));

    Livewire::test(ListSubscriptions::class)->callTableAction('cancel', $first)->assertHasNoTableActionErrors();
    expect($first->fresh())->status->toBe('cancelled')->ended_at->not->toBeNull();
});

it('saves the subscription terms from the product form', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\QalamStore\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $this->mug->id])
        ->fillForm(['subscription_interval' => 'quarter'])
        ->fillForm(['subscription_renewals' => 4, 'subscription_signup_fee' => '25.50', 'subscription_trial_days' => 10])
        ->call('save')->assertHasNoFormErrors();

    expect($this->mug->fresh())->subscription_interval->toBe('quarter')->subscription_renewals->toBe(4)
        ->subscription_signup_fee->toBe(2550)->subscription_trial_days->toBe(10)
        ->and($this->mug->fresh()->isSubscription())->toBeTrue();
});

it('allows one free trial per product for each email and phone, and opens its downloads once a renewal is paid', function () {
    expect(app(PluginManager::class)->activate('qalam-downloads'))->toBe([]);
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Storage::disk('local')->put('qalam-downloads/guide.pdf', '%PDF-1.4 guide');
    $file = \QalamDownloads\Models\File::query()->create(['title' => 'دليل القهوة', 'path' => 'qalam-downloads/guide.pdf', 'original_name' => 'guide.pdf', 'access' => 'store']);
    $this->box->update(['subscription_trial_days' => 7, 'download_id' => $file->id]);

    $order = qsubBuy($this->box);
    $url = route('qalam-store.download', ['number' => $order->number, 'item' => $order->items->first()->id, 't' => $order->token]);
    expect($order->payment_status)->toBe('paid')->and($order->downloadsOpen())->toBeFalse();
    $this->get($url)->assertNotFound();
    $this->get($order->url())->assertOk()->assertDontSee($url, false);

    $this->postJson('/store/checkout', qsubCheckout([$this->box->id => 1], ['email' => 'Sara+again@Example.com', 'phone' => '0559999999']))
        ->assertStatus(422)->assertJsonPath('message', __('qalam-store::subscriptions.trial_used'));
    $this->postJson('/store/checkout', qsubCheckout([$this->box->id => 1], ['email' => 'nora@example.com', 'phone' => '+966551234567']))
        ->assertStatus(422)->assertJsonPath('message', __('qalam-store::subscriptions.trial_used'));
    expect(Order::query()->count())->toBe(1)->and($this->box->fresh()->stock)->toBe(9);

    qsubBuy($this->box, ['email' => 'nora@example.com', 'phone' => '0567654321']);
    expect(Order::query()->count())->toBe(2)
        ->and(\Illuminate\Support\Facades\DB::table('qalam_store_trials')->pluck('hash')->implode(' '))->not->toContain('sara')->not->toContain('551234567');

    $subscription = Subscription::query()->where('original_order_id', $order->id)->sole();
    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    Billing::run();
    qsubPay($subscription->openRenewal());

    expect($order->fresh()->downloadsOpen())->toBeTrue();
    $this->get($url)->assertOk();
});

it('frees the trial of an order cancelled before it was paid', function () {
    $this->box->update(['subscription_trial_days' => 7, 'subscription_signup_fee' => 2000]);
    $order = qsubBuy($this->box);
    expect($order->payment_status)->toBe('unpaid');

    $order->update(['status' => 'cancelled']);
    qsubBuy($this->box, ['phone' => '966551234567']);
    expect(Order::query()->count())->toBe(2);
});

it('sends subscription emails within the store hourly cap and holds back a reminder for the next run', function () {
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    $this->travelTo($subscription->next_payment_at->copy()->addMinute());
    \Illuminate\Support\Facades\Cache::put('qalam-store:customer-mails:'.now()->format('YmdH'), \QalamStore\Mailer::HOURLY_LIMIT, now()->addHours(2));
    $due = fn () => collect(qsubSubjects())->filter(fn ($s) => str_contains($s, 'حان موعد تجديد'))->count();

    Billing::run();
    expect($due())->toBe(0)->and($subscription->openRenewal())->not->toBeNull();

    $this->travel(1)->hours();
    Billing::run();
    Billing::run();
    expect($due())->toBe(1);
});

it('starts a full period from the late payment of an expired subscription', function () {
    $this->box->update(['subscription_interval' => 'week']);
    $order = qsubBuy($this->box);
    qsubPay($order);
    $subscription = Subscription::query()->sole();
    $due = $subscription->next_payment_at->copy();

    $this->travelTo($due->copy()->addMinute());
    Billing::run();
    $this->travelTo($due->copy()->addDays(14)->addMinute());
    Billing::run();
    $renewal = Order::query()->where('subscription_id', $subscription->id)->where('renewal_period', 1)->sole();
    expect($subscription->fresh()->status)->toBe('expired')->and($renewal->status)->toBe('cancelled');

    qsubPay($renewal);
    $subscription->refresh();
    expect($subscription)->status->toBe('active')->renewals_count->toBe(1)
        ->and($subscription->next_payment_at->toDateString())->toBe(now()->addWeek()->toDateString());

    Billing::run();
    expect(Order::query()->where('subscription_id', $subscription->id)->count())->toBe(2);
});

it('leaves the cart and product card output unchanged for products that are not subscriptions', function () {
    $line = $this->postJson('/store/quote', ['items' => [$this->mug->id => 2]])->assertOk()->json('lines.0');
    expect($line)->not->toHaveKey('fixed')->not->toHaveKey('note')->and($line['max'])->toBe(5);

    $plain = view('qalam-store::card', ['product' => $this->mug->fresh()->toCard('store')])->render();
    $monthly = view('qalam-store::card', ['product' => $this->box->fresh()->toCard('store')])->render();
    expect($plain)->toContain(\QalamStore\Support\Money::format(5000).' </span>')->not->toContain(\QalamStore\Support\Money::format(5000).'  ')
        ->and($monthly)->toContain(\QalamStore\Support\Money::format(10000).' '.__('qalam-store::subscriptions.per_month').' </span>');
});
