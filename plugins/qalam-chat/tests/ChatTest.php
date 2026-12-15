<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamChat\Config;
use QalamChat\Filament\ChatSettingsPage;
use QalamChat\Filament\Resources\Conversations\Pages\ViewConversation;
use QalamChat\Models\Conversation;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-chat'))->toBe([]);
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    \QalamSections\Faq\Faq::query()->create(['question' => 'ما هي أوقات العمل؟', 'answer' => 'من الأحد إلى الخميس، ٩ صباحاً حتى ٥ مساءً.', 'locale' => 'ar']);
    Post::factory()->published()->create(['title' => 'طريقة تشكيل الفخار', 'locale' => 'ar', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'خطوات تشكيل الفخار على العجلة']]]]]]);
});

it('shows the widget with FAQ suggestions', function () {
    $this->get('/')->assertOk()->assertSee('qch__bubble', false)->assertSee('qalam-chat\/send', false);
});

it('answers from the FAQ and posts without AI, then hands off to the team', function () {
    $first = $this->postJson('/qalam-chat/send', ['message' => 'متى أوقات العمل عندكم؟', 'locale' => 'ar'])->assertOk();
    expect($first->json('replies.0.body'))->toContain('من الأحد إلى الخميس');
    $token = $first->json('token');

    $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'كيف أشكل الفخار؟'])->assertOk()
        ->assertJsonPath('replies.0.sources.0.title', 'طريقة تشكيل الفخار');

    $unknown = $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'هل تبيعون سيارات مستعملة؟'])->assertOk();
    expect($unknown->json('replies.0.handoff'))->toBeTrue();

    $handed = [];
    \App\Plugins\Hooks::action('qalam-chat.handoff', function ($c) use (&$handed) {
        $handed[] = $c->contact;
    });
    $this->postJson('/qalam-chat/handoff', ['token' => $token, 'name' => 'سارة', 'contact' => '0551234567'])->assertOk();
    $conversation = Conversation::query()->sole();
    expect($conversation)->status->toBe('waiting')->contact->toBe('0551234567')->and($handed)->toBe(['0551234567']);

    $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'أنتظر ردكم'])->assertOk()->assertJsonCount(0, 'replies');
});

it('uses Claude when AI is enabled', function () {
    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->set('plugin.qalam-chat', ['ai' => true, 'model' => 'claude-haiku-5-5']);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'نعمل من الأحد إلى الخميس.']]])]);

    $this->postJson('/qalam-chat/send', ['message' => 'ما أوقات العمل؟', 'locale' => 'ar'])->assertOk()->assertJsonPath('replies.0.body', 'نعمل من الأحد إلى الخميس.');

    Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'test-key')
        && $request['model'] === 'claude-haiku-5-5'
        && str_contains($request['system'], 'من الأحد إلى الخميس')
        && $request['messages'][0]['role'] === 'user');
});

it('lets the team reply from the dashboard', function () {
    $token = $this->postJson('/qalam-chat/send', ['message' => 'سؤال', 'locale' => 'ar'])->json('token');
    $conversation = Conversation::query()->sole();
    $conversation->forceFill(['status' => 'waiting', 'contact' => 'sara@example.com'])->save();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ViewConversation::class, ['record' => $conversation->id])
        ->callAction('reply', ['body' => 'أهلاً سارة'])
        ->assertHasNoActionErrors();

    expect($conversation->fresh()->status)->toBe('answered');
    $this->postJson('/qalam-chat/poll', ['token' => $token, 'after' => 0])->assertJsonPath('messages.0.body', 'أهلاً سارة');
    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

function chatMultilingual(): void
{
    app(Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
}

/** The greeting is printed with @json, so non-ASCII text is \u-escaped. */
function chatJson(string $text): string
{
    return trim(json_encode($text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), '"');
}

it('shows the assistant name and greeting in the visitor language with fallbacks', function () {
    chatMultilingual();
    Config::save(['bot_name_ar' => 'مساعد الريشة', 'bot_name_en' => 'Feather bot', 'greeting_ar' => 'مرحباً بك في متجرنا']);

    $ar = $this->get('/')->assertOk()->getContent();
    expect($ar)->toContain('مساعد الريشة')->toContain(chatJson('مرحباً بك في متجرنا'))->not->toContain('Feather bot');

    $en = $this->get('/en')->assertOk()->getContent();
    expect($en)->toContain('Feather bot')
        ->toContain(chatJson('مرحباً بك في متجرنا'))   // no English greeting: the default language one
        ->not->toContain('مساعد الريشة');

    // Nothing in any language: the built-in texts in the visitor's language.
    Config::save(['bot_name_ar' => null, 'bot_name_en' => null, 'greeting_ar' => null]);
    $site = (string) qalam_setting('general.site_title', config('app.name'));
    expect($this->get('/en')->getContent())->toContain('>Assistant</span>')->toContain(chatJson(__('qalam-chat::messages.greeting', ['site' => $site], 'en')))
        ->and($this->get('/')->getContent())->toContain('>'.__('qalam-chat::messages.assistant', [], 'ar').'</span>');
});

it('offers the texts per language only with multilingual and keeps hidden ones on save', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app(Settings::class)->set('general.default_locale', 'ar');
    Config::save(['bot_name_ar' => 'سند', 'bot_name_en' => 'Sanad', 'instructions' => 'كن مختصراً']);

    Livewire::test(ChatSettingsPage::class)
        ->assertFormFieldExists('bot_name_ar')
        ->assertFormFieldDoesNotExist('bot_name_en')
        ->assertFormSet(['bot_name_ar' => 'سند'])
        ->fillForm(['bot_name_ar' => 'سند الجديد', 'greeting_ar' => 'حياك الله', 'ai' => true, 'model' => 'claude-sonnet-5'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Config::get())->toMatchArray(['bot_name_ar' => 'سند الجديد', 'greeting_ar' => 'حياك الله', 'bot_name_en' => 'Sanad', 'ai' => true, 'model' => 'claude-sonnet-5', 'instructions' => 'كن مختصراً'])
        ->and(Config::get())->not->toHaveKey('api_key')
        ->and(app(PluginManager::class)->instance('qalam-chat')->setting('model'))->toBe('claude-sonnet-5');

    chatMultilingual();
    Livewire::test(ChatSettingsPage::class)
        ->assertFormFieldExists('greeting_en')
        ->assertFormSet(['bot_name_en' => 'Sanad'])
        ->fillForm(['greeting_en' => 'Welcome!'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get())->toMatchArray(['greeting_en' => 'Welcome!', 'greeting_ar' => 'حياك الله']);
});

it('never puts members-only posts into the AI context', function () {
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $secret = Post::factory()->published()->create(['title' => 'أسرار تشكيل الفخار', 'locale' => 'ar', 'translation_group' => '01JCHATGROUP00000000000000', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'سر خاص بالأعضاء عن تشكيل الفخار']]]]]]);
    $copy = Post::factory()->published()->create(['title' => 'تشكيل الفخار للأعضاء', 'locale' => 'ar', 'translation_group' => '01JCHATGROUP00000000000000', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نسخة مترجمة سرية عن تشكيل الفخار']]]]]]);
    \QalamMemberships\Models\Rule::query()->create(['post_id' => $secret->id, 'plan_ids' => []]);

    $titles = array_column(\QalamChat\Knowledge::posts('تشكيل الفخار', 'ar'), 'title');
    expect($titles)->toContain('طريقة تشكيل الفخار')->not->toContain('أسرار تشكيل الفخار')->not->toContain('تشكيل الفخار للأعضاء');

    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->set('plugin.qalam-chat', ['ai' => true, 'api_key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'رد']]])]);
    $this->postJson('/qalam-chat/send', ['message' => 'كيف يتم تشكيل الفخار؟', 'locale' => 'ar'])->assertOk();

    Http::assertSent(fn ($request) => str_contains($request['system'], 'خطوات تشكيل الفخار')
        && ! str_contains($request['system'], 'سر خاص بالأعضاء')
        && ! str_contains($request['system'], 'نسخة مترجمة سرية'));
});

it('caps AI replies per visitor and per day, then falls back to the team', function () {
    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->set('plugin.qalam-chat', ['ai' => true, 'ai_ip_daily_limit' => 2, 'ai_daily_limit' => 100]);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'رد ذكي']]])]);

    $token = $this->postJson('/qalam-chat/send', ['message' => 'سؤال أول عن شيء', 'locale' => 'ar'])->assertJsonPath('replies.0.body', 'رد ذكي')->json('token');
    $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'سؤال ثان عن شيء'])->assertJsonPath('replies.0.body', 'رد ذكي');
    $third = $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'سؤال ثالث عن شيء'])->assertOk();

    expect($third->json('replies.0.body'))->not->toBe('رد ذكي')->and($third->json('replies.0.handoff'))->toBeTrue();
    Http::assertSentCount(2);

    \App\Core\Ai\Connection::save('test-key');
    app(Settings::class)->set('plugin.qalam-chat', ['ai' => true, 'ai_ip_daily_limit' => 0, 'ai_daily_limit' => 2]);
    $this->postJson('/qalam-chat/send', ['message' => 'سؤال رابع عن شيء', 'locale' => 'ar'])->assertJsonPath('replies.0.handoff', true);
    Http::assertSentCount(2);
});

it('emails the team at most once per conversation every 15 minutes', function () {
    $token = $this->postJson('/qalam-chat/send', ['message' => 'هل تبيعون سيارات؟', 'locale' => 'ar'])->json('token');
    $this->postJson('/qalam-chat/handoff', ['token' => $token, 'name' => 'سارة', 'contact' => 'sara@example.com'])->assertOk();
    \App\Models\User::factory()->role('admin')->create();
    $mails = fn () => count(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    $before = $mails();

    foreach (range(1, 5) as $i) {
        $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'رسالة '.$i])->assertOk();
    }

    expect($mails())->toBe($before);
    $this->travel(16)->minutes();
    $this->postJson('/qalam-chat/send', ['token' => $token, 'message' => 'رسالة أخيرة'])->assertOk();
    expect($mails())->toBe($before + 1);
});

it('caps team emails per visitor per hour even across new conversations', function () {
    \App\Models\User::factory()->role('admin')->create();
    $mails = fn () => count(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());

    foreach (range(1, 5) as $i) {
        $token = $this->postJson('/qalam-chat/send', ['message' => 'سؤال غير معروف '.$i, 'locale' => 'ar'])->json('token');
        $this->postJson('/qalam-chat/handoff', ['token' => $token, 'name' => 'زائر', 'contact' => 'v'.$i.'@example.com'])->assertOk();
    }

    // Every hand-off is saved for the team, but only three emails go out this hour.
    expect($mails())->toBe(3)
        ->and(Conversation::query()->where('status', 'waiting')->count())->toBe(5);

    $this->travel(61)->minutes();
    $token = $this->postJson('/qalam-chat/send', ['message' => 'سؤال آخر', 'locale' => 'ar'])->json('token');
    $this->postJson('/qalam-chat/handoff', ['token' => $token, 'name' => 'زائر', 'contact' => 'later@example.com'])->assertOk();
    expect($mails())->toBe(4);
});

it('uses the site-wide Anthropic key from Settings > AI', function () {
    expect((new \QalamChat\Responder(app(PluginManager::class)->instance('qalam-chat')))->key())->toBe('');
    \App\Core\Ai\Connection::save('site-key');
    expect((new \QalamChat\Responder(app(PluginManager::class)->instance('qalam-chat')))->key())->toBe('site-key');
});

it('asks for the captcha before handing a conversation to the team', function () {
    $token = $this->postJson('/qalam-chat/send', ['message' => 'هل تبيعون سيارات مستعملة؟', 'locale' => 'ar'])->json('token');
    \App\Plugins\Hooks::filter('captcha.widget', fn () => '<div data-qalam-captcha="{}"></div>');
    \App\Plugins\Hooks::filter('captcha.verify', fn () => 'Prove you are human');

    $this->get('/')->assertSee('id="qch-captcha"', false);
    $this->postJson('/qalam-chat/handoff', ['token' => $token, 'name' => 'سارة', 'contact' => '0551234567'])->assertStatus(422)->assertJson(['message' => 'Prove you are human']);
});
