<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function sectionsRulePost(array ...$blocks): Post
{
    return Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => array_map(fn ($config) => ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-display-rule', 'config' => $config]], $blocks)],
    ]);
}

it('applies device, language and date rules', function () {
    $post = sectionsRulePost(
        ['content' => '<p>للجوال فقط</p>', 'devices' => ['mobile']],
        ['content' => '<p>English only</p>', 'locales' => ['en']],
        ['content' => '<p>عرض منتهي</p>', 'ends_at' => now()->subDay()->toDateTimeString()],
        ['content' => '<p>عرض قادم</p>', 'starts_at' => now()->addMinutes(30)->toDateTimeString()],
    );

    $this->get('/blog/'.$post->slug)->assertOk()
        ->assertSee('للجوال فقط')
        ->assertSee('qdr-hide-tablet qdr-hide-desktop', false)
        ->assertDontSee('English only')
        ->assertDontSee('عرض منتهي')
        ->assertSee('عرض قادم')
        ->assertSee('data-qdr-from', false)
        ->assertDontSee('data-qalam-rule', false);
});

it('separates visitors from members', function () {
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([]);
    $post = sectionsRulePost(['content' => '<p>للزوار</p>', 'audience' => 'visitors'], ['content' => '<p>للأعضاء</p>', 'audience' => 'members']);

    $this->get('/blog/'.$post->slug)->assertSee('للزوار')->assertDontSee('للأعضاء');

    $member = \QalamMemberships\Models\Member::query()->create(['name' => 'م', 'email' => 'm@example.com', 'password' => 'secret-pass', 'status' => 'active']);
    $this->actingAs($member, 'member')->get('/blog/'.$post->slug)->assertSee('للأعضاء')->assertDontSee('للزوار');
});

it('strips script vectors from rule content on save and on render', function () {
    $evil = '<p>آمن</p><img src=x onerror="alert(1)"><a href="javascript:alert(2)">رابط</a><script>alert(3)</script><a href="https://example.com" onclick=alert(4)>ok</a>';
    $post = sectionsRulePost(['content' => $evil]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->assertSee('آمن')->getContent();
    expect($html)->not->toContain('onerror')->not->toContain('javascript:alert')
        ->not->toContain('<script>alert(3)')->not->toContain('onclick');

    // A payload that bypassed encode() (e.g. a forged, already-encrypted rule) is still cleaned on render.
    $out = \QalamSections\DisplayRules\Rules::render(['html' => $evil]);
    expect($out)->toContain('آمن')->not->toContain('onerror')->not->toContain('javascript:')
        ->not->toContain('<script')->not->toContain('onclick')
        ->and(\QalamSections\DisplayRules\Rules::sanitize('<a href=" jav&#x09;ascript:alert(1)">x</a>'))->not->toContain('ascript:');
});

it('cleans attributes that follow a quote or slash and strips inline styles', function () {
    // The tag-level fallback runs whatever sanitizer the core provides; test it directly too.
    $clean = fn (string $tag) => (new ReflectionMethod(\QalamSections\DisplayRules\Rules::class, 'cleanTag'))->invoke(null, $tag);

    expect($clean('<img/onerror=alert(1) src="a.png">'))->not->toContain('onerror')->toContain('src="a.png"')
        ->and($clean('<a href="https://example.com"onclick="alert(1)"title="t">'))->not->toContain('onclick')->toContain('href="https://example.com"')->toContain('title="t"')
        ->and($clean("<a title='x'onmouseover=alert(1)>"))->not->toContain('onmouseover')
        ->and($clean('<a title="x"href="javascript:alert(1)">'))->not->toContain('javascript')
        ->and($clean('<a/href="javascript:alert(1)">'))->not->toContain('javascript')
        ->and($clean('<div style="position:fixed;inset:0">'))->not->toContain('style')
        ->and($clean('<p class="a"style="background:url(x)">'))->not->toContain('style')->toContain('class="a"');

    $out = \QalamSections\DisplayRules\Rules::sanitize('<p style="position:fixed;inset:0;z-index:9999">غطاء</p><a href="https://example.com/"onclick="alert(1)">ok</a> نص "online=yes" يبقى');
    expect($out)->toContain('غطاء')->not->toContain('style=')->not->toContain('position:fixed')->not->toContain('onclick')
        ->and(html_entity_decode($out, ENT_QUOTES | ENT_HTML5))->toContain('"online=yes"');

    $html = $this->get('/blog/'.sectionsRulePost(['content' => '<p style="position:fixed;inset:0">غطاء</p>'])->slug)->assertOk()->getContent();
    expect($html)->toContain('غطاء')->not->toContain('position:fixed;inset:0');
});
