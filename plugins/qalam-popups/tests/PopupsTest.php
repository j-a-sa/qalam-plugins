<?php

use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamPopups\Models\Lead;
use QalamPopups\Models\Popup;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-popups'))->toBe([]);
});

it('embeds live popups with their targeting for the browser', function () {
    Popup::query()->create(['name' => 'ترحيب', 'texts' => ['ar' => ['title' => 'خصم 10%']], 'goal' => 'coupon', 'coupon' => 'QALAM10', 'include_paths' => "/blog/*\n", 'devices' => ['mobile']]);
    Popup::query()->create(['name' => 'متوقف', 'texts' => ['ar' => ['title' => 'لا يظهر']], 'is_active' => false]);
    Popup::query()->create(['name' => 'منتهي', 'texts' => ['ar' => ['title' => 'قديم']], 'ends_at' => now()->subDay()]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('QALAM10')->toContain('\/blog\/*')->toContain('"devices":["mobile"]')
        ->not->toContain('لا يظهر')->not->toContain('قديم');
});

it('collects leads, counts events and subscribes them to the newsletter', function () {
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
    $popup = Popup::query()->create(['name' => 'نشرة', 'goal' => 'email', 'texts' => ['ar' => ['success' => 'تم الاشتراك']]]);

    $this->postJson('/qalam-popups/event', ['id' => $popup->id, 'type' => 'view'])->assertOk();
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'Sara@Example.com', 'locale' => 'ar', 'page' => '/blog/x'])
        ->assertOk()->assertJson(['ok' => true, 'message' => 'تم الاشتراك']);
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'bad'])->assertStatus(422);

    expect(Lead::query()->sole())->email->toBe('sara@example.com')->page->toBe('/blog/x')
        ->and($popup->fresh())->views->toBe(1)->conversions->toBe(1)
        ->and(\QalamNewsletter\Models\Subscriber::query()->sole()->status)->toBe('pending');
});

function popupsMultilingual(): void
{
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
}

/** Popup texts are printed with @json, so non-ASCII text is \u-escaped. */
function popupJson(string $text): string
{
    return trim(json_encode($text), '"');
}

it('shows each text in the visitor language with fallbacks, notice bars included', function () {
    popupsMultilingual();
    Popup::query()->create(['name' => 'شريط', 'layout' => 'bar', 'goal' => 'link', 'link' => '/offers', 'texts' => [
        'ar' => ['title' => 'عرض الجمعة', 'body' => 'خصم على كل شيء', 'button' => 'تسوق الآن'],
        'en' => ['title' => 'Friday offer', 'button' => 'Shop now'],
    ]]);

    $ar = $this->get('/')->assertOk()->getContent();
    expect($ar)->toContain(popupJson('عرض الجمعة'))->toContain(popupJson('خصم على كل شيء'))->toContain(popupJson('تسوق الآن'))
        ->not->toContain('Friday offer');

    $en = $this->get('/en')->assertOk()->getContent();
    expect($en)->toContain('Friday offer')->toContain('Shop now')
        ->toContain(popupJson('خصم على كل شيء'))          // no English text: the default language one
        ->not->toContain(popupJson('عرض الجمعة'));
});

it('falls back to the default language, then to the built-in text in the visitor language', function () {
    popupsMultilingual();
    $popup = Popup::query()->create(['name' => 'نشرة', 'goal' => 'email', 'texts' => ['ar' => ['title' => 'عنوان']]]);

    expect($popup->text('title', 'en'))->toBe('عنوان')
        ->and($popup->payload('en'))->toMatchArray(['title' => 'عنوان', 'button' => ''])
        ->and($this->get('/en')->getContent())->toContain('"subscribe":"Subscribe"')
        ->and($this->get('/')->getContent())->toContain(popupJson('اشترك'));

    $popup->update(['texts' => ['ar' => ['success' => 'شكراً للاشتراك'], 'en' => ['success' => 'Thanks for subscribing']]]);
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'a@example.com', 'locale' => 'en'])->assertJson(['message' => 'Thanks for subscribing']);
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'b@example.com', 'locale' => 'ar'])->assertJson(['message' => 'شكراً للاشتراك']);
    $popup->update(['texts' => ['en' => ['title' => 'Title']]]);
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'c@example.com', 'locale' => 'en'])->assertJson(['message' => 'Thank you!']);
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'd@example.com', 'locale' => 'ar'])->assertJson(['message' => 'شكراً لك!']);
});

it('still shows a popup limited to one language only in that language', function () {
    popupsMultilingual();
    Popup::query()->create(['name' => 'en only', 'locale' => 'en', 'goal' => 'notice', 'texts' => ['en' => ['title' => 'English only popup']]]);
    Popup::query()->create(['name' => 'ar only', 'locale' => 'ar', 'goal' => 'notice', 'texts' => ['ar' => ['title' => 'نافذة عربية فقط']]]);

    expect($this->get('/en')->getContent())->toContain('English only popup')->not->toContain(popupJson('نافذة عربية فقط'))
        ->and($this->get('/')->getContent())->toContain(popupJson('نافذة عربية فقط'))->not->toContain('English only popup');
});

it('trims texts, drops empty ones and keeps them when the popup is toggled', function () {
    $popup = Popup::query()->create(['name' => 'x', 'texts' => ['ar' => ['title' => ' مرحبا ', 'body' => ''], 'en' => ['title' => '']]]);
    expect($popup->fresh()->texts)->toBe(['ar' => ['title' => 'مرحبا']]);

    $popup->update(['texts' => ['ar' => ['title' => 'أهلاً'], 'en' => ['title' => 'Hello']]]);
    $popup->fresh()->update(['is_active' => false]);
    expect($popup->fresh()->texts)->toBe(['ar' => ['title' => 'أهلاً'], 'en' => ['title' => 'Hello']]);

    expect(Popup::query()->create(['name' => 'empty', 'texts' => ['ar' => ['title' => '']]])->fresh()->texts)->toBeNull();
});

it('offers one set of texts per language only with multilingual and keeps hidden ones on save', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    $popup = Popup::query()->create(['name' => 'x', 'goal' => 'email', 'texts' => [
        'ar' => ['title' => 'عنوان', 'success' => 'شكراً'],
        'en' => ['title' => 'Title', 'success' => 'Thanks'],
    ]]);

    \Livewire\Livewire::test(\QalamPopups\Filament\Resources\Popups\Pages\EditPopup::class, ['record' => $popup->getKey()])
        ->assertFormFieldExists('texts.ar.title')
        ->assertFormFieldDoesNotExist('texts.en.title')
        ->fillForm(['texts' => ['ar' => ['title' => 'عنوان جديد', 'success' => 'شكراً']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($popup->fresh())->texts->toBe(['ar' => ['title' => 'عنوان جديد', 'success' => 'شكراً'], 'en' => ['title' => 'Title', 'success' => 'Thanks']]);

    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    \Livewire\Livewire::test(\QalamPopups\Filament\Resources\Popups\Pages\EditPopup::class, ['record' => $popup->getKey()])
        ->assertFormFieldExists('texts.en.title')
        ->assertFormSet(['texts.en.title' => 'Title'])
        ->fillForm(['goal' => 'notice', 'texts' => ['ar' => ['title' => ''], 'en' => ['title' => 'New title']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($popup->fresh())->texts->toBe(['ar' => ['success' => 'شكراً'], 'en' => ['title' => 'New title', 'success' => 'Thanks']]);

    \Livewire\Livewire::test(\QalamPopups\Filament\Resources\Popups\Pages\EditPopup::class, ['record' => $popup->getKey()])
        ->fillForm(['locale' => 'en'])
        ->assertFormFieldHidden('texts.ar.title')
        ->assertFormFieldVisible('texts.en.title')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($popup->fresh())->texts->toBe(['ar' => ['success' => 'شكراً'], 'en' => ['title' => 'New title', 'success' => 'Thanks']]);
});

it('creates a popup with texts per language from the admin', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    popupsMultilingual();

    \Livewire\Livewire::test(\QalamPopups\Filament\Resources\Popups\Pages\CreatePopup::class)
        ->fillForm(['name' => 'new', 'layout' => 'bar', 'goal' => 'notice', 'trigger' => 'load', 'texts' => ['ar' => ['title' => 'إعلان'], 'en' => ['title' => 'Notice']]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Popup::query()->sole())->texts->toBe(['ar' => ['title' => 'إعلان'], 'en' => ['title' => 'Notice']]);
});

it('sends at most one newsletter confirmation per address per hour, whatever the IP', function () {
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
    $popup = Popup::query()->create(['name' => 'نشرة', 'goal' => 'email']);

    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'victim@example.com'])->assertOk();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4'])
        ->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'other@example.com'])->assertOk();

    $sent = collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())
        ->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress());

    expect($sent->filter(fn ($to) => $to === 'victim@example.com'))->toHaveCount(1)
        ->and($sent->filter(fn ($to) => $to === 'other@example.com'))->toHaveCount(1);
});

it('keeps popups inside small screens and survives malformed URLs', function () {
    Popup::query()->create(['name' => 'ترحيب', 'texts' => ['ar' => ['title' => 'مرحبا']]]);
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('width:calc(100% - 2rem)')
        ->toContain('max-height:calc(100dvh - 2rem)')
        ->toContain('try { path = decodeURIComponent(path); } catch (e) {}')
        ->not->toContain('decodeURIComponent(location.pathname)');
});

it('asks email popups for the captcha when a captcha plugin is active', function () {
    $popup = Popup::query()->create(['name' => 'نشرة', 'goal' => 'email']);
    \App\Plugins\Hooks::filter('captcha.widget', fn () => '<div data-qalam-captcha="{}"></div>');
    \App\Plugins\Hooks::filter('captcha.verify', fn () => 'Prove you are human');

    $this->get('/')->assertSee('id="qpp-captcha"', false);
    $this->postJson('/qalam-popups/lead', ['popup' => $popup->id, 'email' => 'bot@example.com'])->assertStatus(422)->assertJson(['message' => 'Prove you are human']);

    expect(\QalamPopups\Models\Lead::query()->count())->toBe(0);
});

it('counts each visitor once a day per popup, and never counts popups that are not shown', function () {
    $live = Popup::query()->create(['name' => 'حي', 'texts' => ['ar' => ['title' => 'يظهر']]]);
    $ended = Popup::query()->create(['name' => 'منتهي', 'texts' => ['ar' => ['title' => 'قديم']], 'ends_at' => now()->subDay()]);

    foreach (range(1, 5) as $i) {
        $this->postJson('/qalam-popups/event', ['id' => $live->id, 'type' => 'view'])->assertOk();
        $this->postJson('/qalam-popups/event', ['id' => $ended->id, 'type' => 'view'])->assertOk();
    }

    expect($live->fresh()->views)->toBe(1)->and($ended->fresh()->views)->toBe(0);
});
