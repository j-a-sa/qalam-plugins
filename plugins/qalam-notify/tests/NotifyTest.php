<?php

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamNotify\Config;
use QalamNotify\Filament\NotifyPage;
use QalamNotify\Filament\Resources\Automations\Pages\CreateAutomation;
use QalamNotify\Models\Automation;
use QalamNotify\Models\LogEntry;
use QalamNotify\Sender;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutDefer();
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-notify'))->toBe([]);
});

function notifyMail(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
}

it('normalizes Saudi and international phone numbers', function () {
    expect(Config::phone('0551234567'))->toBe('966551234567')
        ->and(Config::phone('٠٥٥١٢٣٤٥٦٧'))->toBe('966551234567')
        ->and(Config::phone('551234567'))->toBe('966551234567')
        ->and(Config::phone('+966 55 123 4567'))->toBe('966551234567')
        ->and(Config::phone('00971501234567'))->toBe('971501234567')
        ->and(Config::phone('123'))->toBeNull();
});

it('keeps saved secrets when the field is left empty', function () {
    Config::save(['sms_provider' => 'taqnyat', 'taqnyat_token' => 'tk-1', 'sms_sender' => 'Qalam']);
    Config::save(['sms_provider' => 'taqnyat', 'taqnyat_token' => '', 'sms_sender' => 'Qalam2']);

    expect(Config::get()['taqnyat_token'])->toBe('tk-1')->and(Config::get()['sms_sender'])->toBe('Qalam2');
});

it('sends booking SMS to the customer through each provider', function (string $provider, array $settings, string $url, array $response, Closure $assert) {
    Http::fake([$url.'*' => Http::response($response, 200)]);
    Config::save(['sms_provider' => $provider, 'sms_sender' => 'Qalam'] + $settings);
    Automation::query()->create(['name' => 'تأكيد', 'trigger' => 'booking_created', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'أهلاً {name}، حجزك {title} في {when} — {site}']);

    Hooks::doAction('qalam-bookings.created', (object) ['name' => 'سارة', 'title' => 'استشارة', 'phone' => '0551234567', 'email' => null, 'status' => 'pending', 'locale' => 'ar', 'starts_at' => '2026-12-01 16:00']);

    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), $url) && $assert($r));
    $log = LogEntry::query()->sole();
    expect($log->ok)->toBeTrue()->and($log->to)->toBe('966551234567')->and($log->body)->toContain('أهلاً سارة، حجزك استشارة')
        ->and(Automation::query()->sole()->sent)->toBe(1);
})->with([
    'unifonic' => ['unifonic', ['unifonic_app_sid' => 'sid'], 'https://el.cloud.unifonic.com/rest/SMS/messages', ['success' => true], fn (Request $r) => $r['AppSid'] === 'sid' && $r['Recipient'] === '966551234567' && $r['SenderID'] === 'Qalam'],
    'taqnyat' => ['taqnyat', ['taqnyat_token' => 'tok'], 'https://api.taqnyat.sa/v1/messages', ['statusCode' => 201], fn (Request $r) => $r->hasHeader('Authorization', 'Bearer tok') && $r['recipients'] === ['966551234567']],
    'msegat' => ['msegat', ['msegat_username' => 'u', 'msegat_api_key' => 'k'], 'https://www.msegat.com/gw/sendsms.php', ['code' => '1'], fn (Request $r) => $r['numbers'] === '966551234567' && $r['apiKey'] === 'k'],
    'twilio' => ['twilio', ['twilio_sid' => 'AC1', 'twilio_token' => 't', 'twilio_from' => '+15550001'], 'https://api.twilio.com/2010-04-01/Accounts/AC1/Messages.json', ['sid' => 'SM1'], fn (Request $r) => $r['To'] === '+966551234567' && $r['From'] === '+15550001'],
]);

it('logs provider failures without throwing', function () {
    Http::fake(['api.taqnyat.sa/*' => Http::response(['statusCode' => 401, 'message' => 'Unauthorized'], 401)]);
    Config::save(['sms_provider' => 'taqnyat', 'taqnyat_token' => 'bad', 'sms_sender' => 'Qalam']);
    Automation::query()->create(['name' => 'x', 'trigger' => 'member_joined', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'مرحباً {name}']);

    Hooks::doAction('qalam-memberships.joined', (object) ['name' => 'سارة', 'email' => 's@example.com', 'phone' => '0551234567', 'plan' => null, 'locale' => 'ar']);

    $log = LogEntry::query()->sole();
    expect($log->ok)->toBeFalse()->and($log->error)->toContain('Unauthorized')->and(Automation::query()->sole()->sent)->toBe(0);
});

it('sends WhatsApp templates with ordered parameters to admins', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    Config::save(['whatsapp_phone_id' => '1234', 'whatsapp_token' => 'wa-token', 'admin_phones' => "0551111111\n0552222222"]);
    Automation::query()->create(['name' => 'w', 'trigger' => 'booking_confirmed', 'channel' => 'whatsapp', 'recipient' => 'admin', 'template' => 'booking_ok', 'template_language' => 'ar', 'template_params' => '{name}, {title}']);

    Hooks::doAction('qalam-bookings.status', (object) ['name' => 'سارة', 'title' => 'استشارة', 'phone' => '0551234567', 'email' => null, 'status' => 'confirmed', 'locale' => 'ar', 'starts_at' => 'x'], 'confirmed');
    Hooks::doAction('qalam-bookings.status', (object) ['name' => 'سارة', 'title' => 'استشارة', 'phone' => '0551234567', 'email' => null, 'status' => 'completed', 'locale' => 'ar', 'starts_at' => 'x'], 'completed');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v21.0/1234/messages'
        && $r['to'] === '966552222222' && $r['template']['name'] === 'booking_ok'
        && $r['template']['components'][0]['parameters'][1]['text'] === 'استشارة');
});

it('emails form submitters and filters by form', function () {
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    $form = \QalamForms\Models\Form::query()->create(['name' => 'طلب', 'slug' => 'request', 'fields' => [
        ['label' => 'الاسم', 'name' => 'name', 'type' => 'text', 'required' => true],
        ['label' => 'البريد', 'name' => 'email', 'type' => 'email', 'required' => true],
        ['label' => 'الجوال', 'name' => 'mobile', 'type' => 'tel', 'required' => false],
    ]]);
    Automation::query()->create(['name' => 'e', 'trigger' => 'form_submitted', 'form_slug' => 'request', 'channel' => 'email', 'recipient' => 'customer', 'subject' => 'شكراً {name}', 'message' => "استلمنا طلبك:\n{fields}"]);
    Automation::query()->create(['name' => 'other', 'trigger' => 'form_submitted', 'form_slug' => 'contact', 'channel' => 'email', 'recipient' => 'custom', 'custom_to' => 'ops@example.com', 'message' => 'x']);

    $this->postJson('/qalam-forms/request', ['name' => 'سارة', 'email' => 'Sara@Example.com', 'mobile' => '0551234567', '_t' => Crypt::encryptString((string) (now()->timestamp - 10))])->assertOk();

    $mine = collect(notifyMail())->filter(fn ($m) => str_contains($m->toString(), 'sara@example.com'));
    expect($mine)->toHaveCount(1)
        ->and(collect(notifyMail())->filter(fn ($m) => str_contains($m->toString(), 'ops@example.com')))->toHaveCount(0)
        // Customer messages never echo what the visitor typed ({fields} is left out).
        ->and(LogEntry::query()->sole()->body)->toContain('استلمنا طلبك')->not->toContain('الجوال: 0551234567');
});

it('never lets visitors put their own text into customer messages', function () {
    Http::fake(['https://api.taqnyat.sa/*' => Http::response(['statusCode' => 201], 201)]);
    Config::save(['sms_provider' => 'taqnyat', 'taqnyat_token' => 'tk', 'sms_sender' => 'Qalam', 'admin_phones' => '0500000000']);
    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    $form = \QalamForms\Models\Form::query()->create(['name' => 'تواصل', 'slug' => 'notify-probe', 'fields' => [
        ['label' => 'الاسم', 'name' => 'name', 'type' => 'text', 'required' => true],
        ['label' => 'الجوال', 'name' => 'phone', 'type' => 'tel', 'required' => true],
        ['label' => 'الرسالة', 'name' => 'message', 'type' => 'textarea', 'required' => false],
    ]]);
    Automation::query()->create(['name' => 'c', 'trigger' => 'form_submitted', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'شكراً {name}: {message} {fields}']);
    Automation::query()->create(['name' => 'a', 'trigger' => 'form_submitted', 'channel' => 'sms', 'recipient' => 'admin', 'message' => 'جديد: {message}']);

    $this->postJson('/qalam-forms/notify-probe', ['name' => 'سارة', 'phone' => '0551234567', 'message' => 'SPAM TEXT', '_t' => Crypt::encryptString((string) (now()->timestamp - 10))])->assertOk();

    $customer = LogEntry::query()->where('to', '966551234567')->sole();
    expect($customer->body)->toContain('شكراً سارة')->not->toContain('SPAM TEXT')
        ->and(Sender::customerVars(['name' => 'Win at evil.example/x or https://bad.test now'])['name'])->not->toContain('evil.example')->not->toContain('bad.test')
        ->and(mb_strlen(Sender::customerVars(['name' => str_repeat('ا', 80)])['name']))->toBe(30)
        ->and(LogEntry::query()->where('to', '966500000000')->sole()->body)->toContain('SPAM TEXT');
});

it('limits messages to one customer per day', function () {
    Http::fake(['https://api.taqnyat.sa/*' => Http::response(['statusCode' => 201], 201)]);
    Config::save(['sms_provider' => 'taqnyat', 'taqnyat_token' => 'tk', 'sms_sender' => 'Qalam', 'customer_daily_limit' => 2]);
    Automation::query()->create(['name' => 'b', 'trigger' => 'booking_created', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'حجزك {title}']);

    foreach (range(1, 4) as $i) {
        Hooks::doAction('qalam-bookings.created', (object) ['name' => 'س', 'title' => 'استشارة', 'phone' => '0551234567', 'email' => null, 'status' => 'pending', 'locale' => 'ar', 'starts_at' => '2026-12-01 16:00']);
    }

    expect(LogEntry::query()->where('ok', true)->count())->toBe(2)
        ->and(LogEntry::query()->where('ok', false)->count())->toBe(2);
    Http::assertSentCount(2);

    $this->travel(25)->hours();
    Hooks::doAction('qalam-bookings.created', (object) ['name' => 'س', 'title' => 'استشارة', 'phone' => '0551234567', 'email' => null, 'status' => 'pending', 'locale' => 'ar', 'starts_at' => '2026-12-01 16:00']);
    expect(LogEntry::query()->where('ok', true)->count())->toBe(3);
});

it('keeps normalized form values over raw fields with the same key', function () {
    $form = (object) ['name' => 'طلب', 'slug' => 'req', 'fields' => [
        ['name' => 'full_name', 'type' => 'text'],
        ['name' => 'phone', 'type' => 'tel'],
        ['name' => 'email', 'type' => 'email'],
        ['name' => 'form', 'type' => 'text'],
    ]];
    $context = \QalamNotify\Triggers::form($form, [
        'full_name' => ['value' => 'سارة'],
        'phone' => ['value' => '055 123 4567 visit evil.example'],
        'email' => ['value' => 'not-an-email https://evil.example'],
        'form' => ['value' => 'Click https://evil.example'],
    ]);

    expect($context['vars']['phone'])->toBe('966551234567')
        ->and($context['vars']['email'])->toBe('')
        ->and($context['vars']['form'])->toBe('طلب')
        ->and($context['vars']['name'])->toBe('سارة');
});

it('sanitizes every value allowed in customer messages', function () {
    $vars = Sender::customerVars([
        'name' => '<b>Sara</b> www.evil.example',
        'title' => "Offer\nhttps://evil.example/win ".str_repeat('x', 200),
        'plan' => 'Gold evil.example/pay',
        'form' => '<a href="https://evil.example">Contact</a>',
        'status' => 'ok http://evil.example',
        'email' => 'Sara@Example.com',
        'phone' => '+966 55 123 4567',
        'url' => 'https://evil.example/phish',
        'site' => 'Evil Site',
        'notes' => 'free text',
    ]);

    expect($vars['name'])->toBe('Sara')
        ->and($vars['title'])->toStartWith('Offer ')->not->toContain('evil')->and(mb_strlen($vars['title']))->toBeLessThanOrEqual(100)
        ->and($vars['plan'])->toBe('Gold')
        ->and($vars['form'])->toBe('Contact')
        ->and($vars['status'])->toBe('ok')
        ->and($vars['email'])->toBe('sara@example.com')
        ->and($vars['phone'])->toBe('966551234567')
        ->and($vars['url'])->toBe('')
        ->and($vars)->not->toHaveKey('site')
        ->and($vars['notes'])->toBe('')
        ->and(Sender::customerVars(['email' => 'bad'])['email'])->toBe('')
        ->and(Sender::customerVars(['url' => url('/bookings/abc')])['url'])->toBe(url('/bookings/abc'))
        ->and(Sender::customerVars(['url' => 'javascript:alert(1)'])['url'])->toBe('')
        ->and(Sender::render('{site}', Sender::customerVars(['site' => 'Evil Site'])))->not->toBe('Evil Site');
});

it('reserves the daily customer allowance atomically', function () {
    expect(Sender::reserve('966551234567', 2))->toBeTrue()
        ->and(Sender::reserve('966551234567', 2))->toBeTrue()
        ->and(Sender::reserve('966551234567', 2))->toBeFalse()
        ->and(Sender::reserve('966500000001', 2))->toBeTrue();

    // A failed delivery gives its reservation back.
    Http::fake(['https://api.taqnyat.sa/*' => Http::sequence()->push(['statusCode' => 500], 500)->push(['statusCode' => 201], 201)]);
    Config::save(['sms_provider' => 'taqnyat', 'taqnyat_token' => 'tk', 'sms_sender' => 'Qalam', 'customer_daily_limit' => 1]);
    Automation::query()->create(['name' => 'b', 'trigger' => 'booking_created', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'حجزك']);
    $booking = (object) ['name' => 'س', 'title' => 'استشارة', 'phone' => '0559999999', 'email' => null, 'status' => 'pending', 'locale' => 'ar', 'starts_at' => '2026-12-01 16:00'];
    Hooks::doAction('qalam-bookings.created', $booking);
    Hooks::doAction('qalam-bookings.created', $booking);

    expect(LogEntry::query()->where('ok', true)->count())->toBe(1);
});

it('stores provider secrets encrypted and still reads plain ones', function () {
    Config::save(['whatsapp_token' => 'wa-secret']);
    $raw = app(\App\Core\Settings\Settings::class)->get(Config::KEY);
    expect($raw['whatsapp_token'])->toStartWith('enc:')->not->toContain('wa-secret')
        ->and(Config::get()['whatsapp_token'])->toBe('wa-secret');

    app(\App\Core\Settings\Settings::class)->set(Config::KEY, ['twilio_token' => 'plain-old']);
    expect(Config::get()['twilio_token'])->toBe('plain-old');
    Config::save(['country_code' => '966']);
    expect(app(\App\Core\Settings\Settings::class)->get(Config::KEY)['twilio_token'])->toStartWith('enc:')
        ->and(Config::get()['twilio_token'])->toBe('plain-old');
});

it('notifies admins by email when a post is published', function () {
    Config::save(['admin_emails' => 'editor@example.com']);
    Automation::query()->create(['name' => 'p', 'trigger' => 'post_published', 'channel' => 'email', 'recipient' => 'admin', 'subject' => 'نُشر: {title}', 'message' => '{url}']);

    \App\Models\Post::factory()->published()->create(['title' => 'مقال جديد', 'locale' => 'ar']);

    expect(LogEntry::query()->where('to', 'editor@example.com')->where('ok', true)->count())->toBe(1);
});

it('skips customers without a usable contact and inactive automations', function () {
    Automation::query()->create(['name' => 'a', 'trigger' => 'member_activated', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'x']);
    Automation::query()->create(['name' => 'b', 'trigger' => 'member_activated', 'channel' => 'email', 'recipient' => 'customer', 'message' => 'x', 'is_active' => false]);

    Hooks::doAction('qalam-memberships.activated', (object) ['name' => 'س', 'email' => 's@example.com', 'phone' => null, 'plan' => null, 'locale' => 'ar']);

    expect(LogEntry::query()->count())->toBe(0);
});

it('renders placeholders and keeps unknown ones', function () {
    expect(Sender::render('{name} - {unknown}', ['name' => 'سارة']))->toBe('سارة - {unknown}');
});

it('lets admins manage providers and automations', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(NotifyPage::class)
        ->fillForm(['sms_provider' => 'unifonic', 'sms_sender' => 'Qalam', 'unifonic_app_sid' => 'new-sid', 'country_code' => '966'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(Config::get()['unifonic_app_sid'])->toBe('new-sid');

    Livewire::test(CreateAutomation::class)
        ->fillForm(['name' => 'تذكير', 'trigger' => 'booking_reminder', 'channel' => 'sms', 'recipient' => 'customer', 'message' => 'تذكير {when}', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Automation::query()->where('trigger', 'booking_reminder')->exists())->toBeTrue();

    $this->get(NotifyPage::getUrl())->assertOk()->assertDontSee('new-sid');

    $this->actingAs(User::factory()->role('editor')->create());
    expect(NotifyPage::canAccess())->toBeFalse();
});

it('emails the team about new, shipped and cancelled store orders', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    Automation::query()->create(['name' => 'new', 'trigger' => 'order_placed', 'channel' => 'email', 'recipient' => 'custom', 'custom_to' => 'ops@example.com', 'subject' => 'طلب {number}', 'message' => 'طلب من {name} بقيمة {total}']);
    Automation::query()->create(['name' => 'ship', 'trigger' => 'order_shipped', 'channel' => 'email', 'recipient' => 'custom', 'custom_to' => 'ops@example.com', 'subject' => 'شحن {number}', 'message' => 'الحالة: {status}']);

    $order = \QalamStore\Models\Order::query()->create(['status' => 'pending', 'payment_method' => 'cod', 'payment_status' => 'unpaid', 'customer_name' => 'سارة', 'phone' => '0551234567', 'address' => ['city' => 'الرياض'], 'subtotal' => 10000, 'shipping' => 0, 'fees' => 0, 'vat' => 1500, 'total' => 11500, 'vat_rate' => 15, 'prices_include_vat' => false, 'seller_name' => 'متجر', 'locale' => 'ar', 'ip_hash' => 'x']);
    \App\Plugins\Hooks::doAction('qalam-store.order_placed', $order->fresh());
    $order->update(['status' => 'shipped']);

    $bodies = LogEntry::query()->orderBy('id')->pluck('body')->all();

    expect($bodies)->toHaveCount(2)
        ->and($bodies[0])->toContain('سارة')->toContain('115')
        ->and($bodies[1])->toContain(__('qalam-store::messages.status_shipped'));
});

it('passes the order number and total to customer messages, and nothing else in their place', function () {
    $ok = Sender::customerVars(['number' => 'QS-2026-15', 'total' => '1,250.50 ر.س']);
    $bad = Sender::customerVars(['number' => 'QS-2026-15 visit evil.example', 'total' => 'pay at https://evil.example']);

    expect($ok['number'])->toBe('QS-2026-15')
        ->and($ok['total'])->toBe('1,250.50 ر.س')
        ->and(Sender::customerVars(['total' => 'SAR 99.00'])['total'])->toBe('SAR 99.00')
        ->and($bad['number'])->toBe('')
        ->and($bad['total'])->toBe('');
});

it('sends tracking details to the customer with only an https tracking link', function () {
    $vars = Sender::customerVars(['tracking' => 'SMSA 2900123456', 'tracking_url' => 'https://track.example.com/2900123456']);
    $bad = Sender::customerVars(['tracking_url' => 'http://track.example.com/x']);

    expect($vars['tracking'])->toBe('SMSA 2900123456')
        ->and($vars['tracking_url'])->toBe('https://track.example.com/2900123456')
        ->and($bad['tracking_url'])->toBe('');
});

it('sends messages for store subscription events', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([])
        ->and(array_keys(\QalamNotify\Triggers::options()))->toContain('subscription_started', 'subscription_renewal_due', 'subscription_renewed', 'subscription_payment_failed', 'subscription_cancelled', 'subscription_expired');
    Automation::query()->create(['name' => 'due', 'trigger' => 'subscription_renewal_due', 'channel' => 'email', 'recipient' => 'customer', 'subject' => 'تجديد {title}', 'message' => 'طلب التجديد {number} بقيمة {total} لاشتراكك في {title}: {url}']);
    Automation::query()->create(['name' => 'cancelled', 'trigger' => 'subscription_cancelled', 'channel' => 'email', 'recipient' => 'custom', 'custom_to' => 'ops@example.com', 'subject' => 'إلغاء', 'message' => 'ألغى {name} اشتراكه في {title} ({status})']);

    $order = \QalamStore\Models\Order::query()->create(['status' => 'pending', 'payment_method' => 'bank', 'payment_status' => 'unpaid', 'customer_name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com', 'address' => ['city' => 'الرياض'], 'subtotal' => 10000, 'shipping' => 0, 'fees' => 0, 'vat' => 1500, 'total' => 11500, 'vat_rate' => 15, 'prices_include_vat' => false, 'seller_name' => 'متجر', 'locale' => 'ar', 'ip_hash' => 'x']);
    $subscription = \QalamStore\Models\Subscription::query()->create([
        'name' => 'صندوق القهوة', 'price' => 10000, 'interval' => 'month', 'status' => 'active', 'next_payment_at' => now()->addMonth(), 'payment_method' => 'bank',
        'customer_name' => 'سارة', 'email' => 'sara@example.com', 'phone' => '0551234567', 'address' => [], 'locale' => 'ar', 'original_order_id' => $order->id,
    ]);

    Hooks::doAction('qalam-store.subscription_renewal_due', $subscription, $order->fresh());
    $subscription->update(['status' => 'cancelled']);
    Hooks::doAction('qalam-store.subscription_cancelled', $subscription);

    $logs = LogEntry::query()->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0]->to)->toBe('sara@example.com')
        ->and($logs[0]->body)->toContain('صندوق القهوة')->toContain('115')->toContain($order->fresh()->number)->toContain($subscription->url())
        ->and($logs[1]->body)->toContain('سارة')->toContain(__('qalam-store::subscriptions.status_cancelled'));
});
