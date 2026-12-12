<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use QalamCaptcha\Filament\SpamLog;
use QalamCaptcha\Spam;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-captcha'))->toBe([]);
    app()->setLocale('en');
    qspSet(['spam_rate' => 0]);
});

function qspSet(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-captcha', array_merge((array) $settings->get('plugin.qalam-captcha', []), $values));
}

function qspCheck(array $submission): ?array
{
    return Hooks::applyFilters('spam.check', null, $submission + ['context' => 'forms', 'ip' => '203.0.113.7']);
}

function qspReasons(array $submission): array
{
    return qspCheck($submission)['reasons'];
}

it('lets ordinary messages through', function () {
    $verdict = qspCheck(['text' => ['message' => 'السلام عليكم، أود الاستفسار عن مواعيد العمل https://example.com'], 'name' => 'سارة', 'email' => 'sara@example.com']);

    expect($verdict)->toMatchArray(['status' => 'ham', 'spam' => false, 'action' => null, 'reasons' => [], 'message' => null])
        ->and(DB::table(Spam::LOG)->count())->toBe(0);
});

it('flags too many links, links in the name and link markup', function () {
    expect(qspReasons(['text' => 'a https://a.com b http://b.com c www.c.com d https://d.com']))->toBe(['links'])
        ->and(qspReasons(['text' => 'https://a.com https://www.b.com http://c.com']))->toBe([])
        ->and(qspReasons(['text' => 'hello there', 'name' => 'Cheap pills shop.xyz']))->toBe(['name_link'])
        ->and(qspReasons(['text' => 'see [url=http://x.test]here[/url]']))->toBe(['bbcode'])
        ->and(qspReasons(['text' => 'see <a href="http://x.test">here</a>']))->toBe(['bbcode']);

    qspSet(['spam_max_links' => 1, 'spam_links_in_name' => false, 'spam_bbcode' => false]);
    expect(qspReasons(['text' => 'https://a.com https://b.com']))->toBe(['links'])
        ->and(qspReasons(['text' => 'x [url=http://x.test]y[/url]', 'name' => 'shop.xyz']))->toBe([]);

    qspSet(['spam_max_links' => 0]);
    expect(qspReasons(['text' => str_repeat('https://a.com ', 10)]))->toBe([]);
});

it('scores short links lower unless the filter is strict', function () {
    $normal = qspCheck(['text' => 'look at https://bit.ly/abc123']);
    expect($normal['reasons'])->toBe(['shortener'])->and($normal['spam'])->toBeFalse()->and($normal['score'])->toBe(3);

    qspSet(['spam_strictness' => 'strict']);
    expect(qspCheck(['text' => 'look at bit.ly/abc123'])['spam'])->toBeTrue()
        ->and(qspReasons(['text' => 'my habit.ly/x is fine']))->toBe([]);

    qspSet(['spam_shorteners' => false]);
    expect(qspReasons(['text' => 'look at https://bit.ly/abc123']))->toBe([]);
});

it('matches blocked words in any field, ignoring case, diacritics and alef forms', function () {
    qspSet(['spam_blocked_words' => "كازينو\r\nإعلان مدفوع\nCrypto\n\n"]);

    expect(qspReasons(['text' => 'أفضل كَازِينُو أونلاين']))->toBe(['blocked_word'])
        ->and(qspReasons(['text' => 'هذا اعلان مدفوع']))->toBe(['blocked_word'])
        ->and(qspReasons(['text' => 'BUY CRYPTO now']))->toBe(['blocked_word'])
        ->and(qspReasons(['text' => 'hello', 'email' => 'crypto@example.com']))->toBe(['blocked_word'])
        ->and(qspReasons(['text' => 'hello', 'url' => 'https://crypto.example']))->toBe(['blocked_word'])
        ->and(qspReasons(['text' => 'مرحباً']))->toBe([]);
});

it('blocks listed and disposable email domains', function () {
    qspSet(['spam_blocked_domains' => "spammy.test\n@bad.example"]);

    expect(qspReasons(['text' => 'hi', 'email' => 'a@spammy.test']))->toBe(['blocked_domain'])
        ->and(qspReasons(['text' => 'hi', 'email' => 'a@mail.spammy.test']))->toBe(['blocked_domain'])
        ->and(qspReasons(['text' => 'hi', 'email' => 'a@bad.example']))->toBe(['blocked_domain'])
        ->and(qspReasons(['text' => 'hi', 'email' => 'a@notspammy.test']))->toBe([])
        ->and(qspReasons(['text' => 'hi', 'email' => 'A@Mailinator.com']))->toBe(['disposable']);

    qspSet(['spam_disposable' => false]);
    expect(qspReasons(['text' => 'hi', 'email' => 'a@mailinator.com']))->toBe([]);
});

it('spots text mostly in another alphabet only when asked', function () {
    $text = 'Купите дешевые товары прямо сейчас на нашем сайте';

    expect(qspReasons(['text' => $text]))->toBe([]);

    qspSet(['spam_script_mismatch' => true]);
    expect(qspReasons(['text' => $text]))->toBe(['script'])
        ->and(qspReasons(['text' => 'نص عربي طويل بما يكفي للفحص مع some English words']))->toBe([])
        ->and(qspReasons(['text' => 'Привет']))->toBe([]);
});

it('catches the same message sent too often across the site', function () {
    $text = 'Great article, visit my profile for more';

    foreach (['forms', 'comments', 'forms'] as $i => $context) {
        expect(qspCheck(['text' => $text, 'context' => $context, 'ip' => '198.51.100.'.$i])['reasons'])->toBe([]);
    }

    expect(qspCheck(['text' => "  great   ARTICLE, visit my profile for more\n", 'ip' => '198.51.100.9'])['reasons'])->toBe(['duplicate'])
        ->and(qspReasons(['text' => 'شكراً']))->toBe([])
        ->and(qspReasons(['text' => 'شكراً']))->toBe([])
        ->and(qspReasons(['text' => 'شكراً']))->toBe([])
        ->and(qspReasons(['text' => 'شكراً']))->toBe([]);

    $this->travel(25)->hours();
    expect(qspCheck(['text' => $text, 'ip' => '198.51.100.20'])['reasons'])->toBe([]);

    app(PluginManager::class)->instance('qalam-captcha')->spam()->prune();
    expect(DB::table(Spam::HASHES)->count())->toBe(1);
});

it('limits submissions per address and form, and always refuses floods', function () {
    qspSet(['spam_rate' => 2, 'spam_duplicates' => 0]);
    $submission = ['text' => 'hello', 'hold' => true, 'ip' => '192.0.2.1'];

    expect(qspCheck($submission)['spam'])->toBeFalse()
        ->and(qspCheck($submission)['spam'])->toBeFalse()
        ->and(qspCheck($submission + ['context' => 'comments'])['spam'])->toBeFalse()
        ->and(qspCheck(['ip' => '192.0.2.2'] + $submission)['spam'])->toBeFalse();

    $flood = qspCheck($submission);
    expect($flood['reasons'])->toBe(['rate'])->and($flood['action'])->toBe('reject');

    $this->travel(11)->minutes();
    expect(qspCheck($submission)['spam'])->toBeFalse();
});

it('holds spam where the form can hold it, and refuses it otherwise', function () {
    $held = qspCheck(['text' => 'hi', 'email' => 'a@mailinator.com', 'hold' => true, 'context' => 'comments']);
    expect($held)->toMatchArray(['status' => 'spam', 'spam' => true, 'action' => 'hold', 'message' => null])
        ->and($held['labels'])->toBe(['Disposable email address']);

    $refused = qspCheck(['text' => 'hi', 'email' => 'a@mailinator.com']);
    expect($refused['action'])->toBe('reject')->and($refused['message'])->toBe(__('qalam-captcha::messages.spam_rejected'));

    qspSet(['spam_action' => 'reject']);
    expect(qspCheck(['text' => 'hi', 'email' => 'a@mailinator.com', 'hold' => true])['action'])->toBe('reject');

    expect(DB::table(Spam::LOG)->pluck('context')->all())->toBe(['comments', 'forms', 'forms'])
        ->and(DB::table(Spam::LOG)->value('reasons'))->toBe('disposable');
});

it('stays silent when the filter is off or the submission is not an array', function () {
    qspSet(['spam_filter' => false]);
    expect(qspCheck(['text' => 'hi', 'email' => 'a@mailinator.com']))->toBeNull();

    qspSet(['spam_filter' => true]);
    expect(Hooks::applyFilters('spam.check', null, 'text'))->toBeNull()
        ->and(Hooks::applyFilters('spam.check', ['spam' => false], ['text' => 'x', 'email' => 'a@mailinator.com']))->toBe(['spam' => false]);
});

it('counts blocked items per form for the last 30 days on the spam filter page', function () {
    qspCheck(['text' => 'hi', 'email' => 'a@mailinator.com', 'context' => 'comments']);
    qspCheck(['text' => 'hi', 'email' => 'b@mailinator.com', 'context' => 'comments']);
    qspCheck(['text' => 'see [url=http://x.test]x[/url]', 'context' => 'forms']);
    DB::table(Spam::LOG)->insert(['context' => 'old', 'action' => 'reject', 'reasons' => 'links', 'score' => 5, 'created_at' => now()->subDays(31)]);

    $spam = app(PluginManager::class)->instance('qalam-captcha')->spam();
    expect($spam->blockedCounts())->toBe(['comments' => 2, 'forms' => 1])
        ->and($spam->reasonCounts())->toBe(['disposable' => 2, 'bbcode' => 1]);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(SpamLog::class)->assertOk()->assertSee('3')->assertSee('comments')->assertSee('Disposable email address');

    $spam->prune();
    expect(DB::table(Spam::LOG)->count())->toBe(3);
});
