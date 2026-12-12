<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamChat\WhatsappConfig as Config;
use QalamChat\Filament\WhatsappPage;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-chat'))->toBe([]);
    \QalamChat\Config::save(['enabled' => false]);
});

it('normalises Saudi phone numbers', function () {
    expect(Config::phone('0501234567'))->toBe('966501234567')
        ->and(Config::phone('+966 50 123 4567'))->toBe('966501234567')
        ->and(Config::phone('00966501234567'))->toBe('966501234567');
});

it('shows nothing until an agent is added', function () {
    $this->get('/')->assertOk()->assertDontSee('id="qalam-wa"', false);
});

it('renders the button with agents, hours and the prefilled message', function () {
    Config::save([
        'agents' => [
            ['name_ar' => 'مبيعات', 'role_ar' => 'فريق المبيعات', 'phone' => '0501234567', 'active' => true],
            ['name_ar' => 'دعم', 'phone' => '0559876543', 'active' => false],
        ],
        'hours_enabled' => true,
        'position' => 'left',
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('id="qalam-wa"')
        ->toContain('qwa-left')
        ->toContain('https://wa.me/966501234567')
        ->toContain('فريق المبيعات')
        ->not->toContain('966559876543')
        ->toContain('"sun":{"open":true');
});

it('saves settings from the admin page', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(WhatsappPage::class)
        ->fillForm([
            'enabled' => true,
            'color' => '#128C7E',
            'agents' => [['name_ar' => 'سارة', 'phone' => '0501112222', 'active' => true]],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Config::get()['color'])->toBe('#128C7E')
        ->and(Config::get()['agents'][0]['name_ar'])->toBe('سارة');
});

function chatWaMultilingual(): void
{
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
}

it('shows label, greeting, message and agent texts in the visitor language with fallbacks', function () {
    chatWaMultilingual();
    Config::save([
        'label_ar' => 'تواصل معنا', 'label_en' => 'Chat with us',
        'greeting_ar' => 'أهلاً بك',
        'message_ar' => 'رسالة عربية', 'message_en' => 'English message',
        'agents' => [['name_ar' => 'سارة', 'name_en' => 'Sara', 'role_ar' => 'المبيعات', 'phone' => '0501234567', 'active' => true]],
    ]);

    $ar = $this->get('/')->assertOk()->getContent();
    expect($ar)->toContain('تواصل معنا')->toContain('أهلاً بك')->toContain('سارة')->toContain('المبيعات')->toContain(chatWaJson('رسالة عربية'));

    $en = $this->get('/en')->assertOk()->getContent();
    expect($en)->toContain('Chat with us')->toContain('Sara')->toContain(chatWaJson('English message'))
        ->toContain('أهلاً بك')      // no English greeting: falls back to the default language
        ->toContain('المبيعات')      // same for the role
        ->not->toContain('تواصل معنا')->not->toContain(chatWaJson('رسالة عربية'));
});

it('falls back to the built-in text in the visitor language when no language has a value', function () {
    chatWaMultilingual();
    Config::save(['agents' => [['phone' => '0501234567', 'active' => true]]]);

    expect($this->get('/en')->assertOk()->getContent())
        ->toContain(e(__('qalam-chat::whatsapp.default_greeting', [], 'en')))
        ->toContain(e(__('qalam-chat::whatsapp.support', [], 'en')));
    expect($this->get('/')->assertOk()->getContent())
        ->toContain(e(__('qalam-chat::whatsapp.default_greeting', [], 'ar')));
});

it('offers one set of fields per language only while multilingual is active, and keeps hidden translations on save', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');

    expect(array_keys(Config::locales()))->toBe(['ar']);

    Config::save(['agents' => [['name_ar' => 'سارة', 'name_en' => 'Sara', 'phone' => '0501112222', 'active' => true]]]);

    Livewire::test(WhatsappPage::class)
        ->assertFormFieldExists('label_ar')
        ->assertFormFieldDoesNotExist('label_en')
        ->fillForm(['agents' => [['name_ar' => 'سارة أحمد', 'phone' => '0501112222', 'active' => true]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get()['agents'][0])->toMatchArray(['name_ar' => 'سارة أحمد', 'name_en' => 'Sara']);

    chatWaMultilingual();
    expect(array_keys(Config::locales()))->toBe(['ar', 'en']);

    Livewire::test(WhatsappPage::class)
        ->assertFormFieldExists('label_en')
        ->fillForm(['label_en' => 'Chat', 'greeting_en' => 'Hello'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get())->toMatchArray(['label_en' => 'Chat', 'greeting_en' => 'Hello']);
});

/** The prefilled message is printed with @json, so non-ASCII text is \u-escaped. */
function chatWaJson(string $text): string
{
    return trim(json_encode($text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), '"');
}

it('lists the WhatsApp agents inside the chat panel instead of a second button', function () {
    \QalamChat\Config::save(['enabled' => true]);
    Config::save(['agents' => [['name_ar' => 'سارة', 'phone' => '0501234567', 'active' => true]]]);

    $this->get('/')->assertOk()
        ->assertSee('data-qch-wa', false)
        ->assertSee('https://wa.me/966501234567', false)
        ->assertSee(__('qalam-chat::whatsapp.in_chat'))
        ->assertDontSee('id="qalam-wa"', false);
});
