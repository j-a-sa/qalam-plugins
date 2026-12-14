<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamAccessibility\Checker;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-accessibility'))->toBe([]);
});

function a11yPost(string $html, array $attributes = []): Post
{
    $post = Post::factory()->published()->create($attributes);
    Post::query()->whereKey($post->id)->update(['content_html' => $html]);

    return $post->fresh();
}

it('adds the toolbar to public pages with a script nonce', function () {
    $post = Post::factory()->published()->create(['title' => 'صفحة تجريبية']);
    $url = route('post', ['slug' => $post->slug], false);

    $html = $this->get($url)->assertOk()->assertSee('data-q-dock="start"', false)->assertSee('خيارات إمكانية الوصول')->assertSee('qa-contrast', false)->getContent();
    expect($html)->toMatch('/<script nonce="[^"]+">\s*\(function \(\) \{\s*var KEY = \'qalam-a11y\'/');

    app(Settings::class)->set('plugin.qalam-accessibility', ['toolbar' => true, 'position' => 'end', 'color' => 'red;}body{display:none']);
    app(\App\Core\Cache\PageCache::class)->flush();
    $this->get($url)->assertOk()->assertSee('data-q-dock="end"', false)->assertSee('--qa11y:#1d4ed8', false)->assertDontSee('red;}body', false);

    app(Settings::class)->set('plugin.qalam-accessibility', ['toolbar' => false]);
    app(\App\Core\Cache\PageCache::class)->flush();
    $this->get($url)->assertOk()->assertDontSee('qa11y__btn', false);
});

it('finds the common content problems', function () {
    $types = collect(Checker::check(
        '<h1>عنوان زائد</h1><h2>قسم</h2><h4>قفزة</h4><h3></h3>'
        .'<p><img src="/uploads/a.jpg"><img src="/b.jpg" alt="شعار"><img src="/c.jpg" alt="" role="presentation"></p>'
        .'<p><a href="/x"></a><a href="/y">اضغط هنا</a><a href="/z">Read more.</a><a href="/w"><img src="/d.png" alt="الدليل"></a><a href="/v" aria-label="التقرير">هنا</a></p>'
        .'<table><tr><td>1</td></tr></table><table><tr><th>أ</th></tr></table>'
        .'<iframe src="https://www.youtube.com/embed/x"></iframe><iframe src="https://maps.example/x" title="الخريطة"></iframe>'
    ))->pluck('type')->all();

    expect($types)->toBe(['img_alt', 'extra_h1', 'skipped_heading', 'empty_heading', 'empty_link', 'vague_link', 'vague_link', 'table_headers', 'iframe_title'])
        ->and(Checker::check('<h2>عنوان</h2><h3>فرعي</h3><p><img src="/a.jpg" alt="وصف"> <a href="/x">تقرير المبيعات</a></p>'))->toBe([])
        ->and(Checker::check(''))->toBe([]);
});

it('lists only published posts and pages that need work, for editors', function () {
    $bad = a11yPost('<p><img src="/a.jpg"></p>', ['title' => 'مقالة فيها صورة']);
    a11yPost('<p>نص سليم</p>', ['title' => 'مقالة سليمة']);
    $page = a11yPost('<h1>عنوان</h1>', ['title' => 'صفحة من نحن', 'type' => Post::TYPE_PAGE]);
    $draft = Post::factory()->create(['title' => 'مسودة فيها مشكلة']);
    Post::query()->whereKey($draft->id)->update(['content_html' => '<img src="/x.jpg">']);

    $results = collect(Checker::scan());
    expect($results->pluck('post.id')->all())->toEqualCanonicalizing([$bad->id, $page->id]);

    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/qalam-accessibility')->assertOk()
        ->assertSee('مقالة فيها صورة')->assertSee('صفحة من نحن')->assertSee('صورة بلا نص بديل')->assertDontSee('مقالة سليمة')->assertDontSee('مسودة فيها مشكلة')
        ->assertSee(\App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => $page]), false);

    $this->actingAs(User::factory()->role('author')->create());
    expect(\QalamAccessibility\Filament\CheckerPage::canAccess())->toBeFalse();
});

it('says so when nothing needs fixing', function () {
    a11yPost('<h2>قسم</h2><p>نص</p>');

    $this->actingAs(User::factory()->role('admin')->create())->get('/admin/qalam-accessibility')->assertOk()->assertSee('لم نجد مشكلات');
});
