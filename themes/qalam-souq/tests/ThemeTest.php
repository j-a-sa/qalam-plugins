<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    app(ThemeManager::class)->activate('qalam-souq');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
});

function kPosts(int $count = 8): array
{
    $news = Category::query()->create(['name' => 'اقتصاد', 'slug' => 'economy']);
    $tag = Tag::query()->create(['name' => 'سوق', 'slug' => 'market']);
    $posts = [];

    for ($i = 1; $i <= $count; $i++) {
        $post = Post::factory()->published()->create(['title' => 'خبر رقم '.$i, 'slug' => 'story-'.$i, 'excerpt' => 'ملخص الخبر '.$i, 'published_at' => now()->subMinutes($i)]);
        if ($i % 2) {
            $post->categories()->attach($news);
            $post->tags()->attach($tag);
        }
        $posts[] = $post;
    }

    return $posts;
}

it('renders every template of qalam-souq', function () {
    kPosts(12); // more than one page (10 per page): /?page=2 past the end is a 404
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-souq/style.min.css', false)->assertSee('خبر رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/story-1')->assertOk()->assertSee('خبر رقم 1')->assertSee('سوق')->assertDontSee('theme.');
    $this->get('/category/economy')->assertOk()->assertSee('اقتصاد');
    $this->get('/tag/market')->assertOk();
    $this->get('/search?q=خبر')->assertOk()->assertSee('خبر رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('k-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-souq with a page as the front page', function () {
    kPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-souq');

    foreach ($theme->manifest['tokens']['fonts'] ?? [] as $font) {
        $slug = ThemeManager::FONTS[$font];
        foreach (['regular', 'medium', 'bold'] as $weight) {
            expect(is_file($theme->path.'/assets/fonts/'.$slug.'/'.$weight.'.woff2'))->toBeTrue();
        }
    }

    $this->get('/')->assertSee('@font-face', false);
});

function kCover(): int
{
    return \App\Models\Media::query()->createQuietly(['disk' => 'uploads', 'path' => '2026/11/cover.jpg', 'filename' => 'cover.jpg', 'original_name' => 'cover.jpg', 'mime' => 'image/jpeg', 'size' => 1000, 'width' => 1600, 'height' => 900])->id;
}

it('opens the mobile menu from a real, keyboard-reachable button', function () {
    $this->get('/')->assertOk()
        ->assertSee('<input type="checkbox" id="k-nav-toggle" class="k-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="k-nav-open" class="k-icon k-nav-button" aria-expanded="false" aria-controls="k-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="k-nav" id="k-nav"', false)
        ->assertSee("button.setAttribute('aria-expanded', open ? 'true' : 'false')", false)
        ->assertSee("e.key === 'Escape' && toggle.checked) { close(); button.focus(); }", false);
});

it('never restores the mobile menu open after back, forward, reload, a link or a search', function () {
    $this->get('/')->assertOk()
        ->assertSee("addEventListener('pageshow', close)", false)
        ->assertSee("addEventListener('pagehide', close)", false)
        ->assertSee("e.target.closest('a')) close();", false)
        ->assertSee("nav.addEventListener('submit', close)", false);
});

it('renders the header hook once and moves it into the drawer on small screens', function () {
    \App\Plugins\Hooks::filter('theme.header', fn (string $html) => $html.'<a class="k-test-hook" href="/x">X</a>');

    $html = $this->get('/')->assertOk()->assertSee('<div class="k-hook k-hook--drawer" data-k-drawer></div>', false)->getContent();

    expect(substr_count($html, 'k-test-hook'))->toBe(1);
});

it('hardens the header grid and places the drawer under the header and admin dock', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-souq')->path.'/assets/style.css');

    expect($css)->toContain('grid-template-columns:minmax(0,1fr) auto minmax(0,1fr)')
        ->toContain('inset:calc(var(--q-dock-top,0px) + var(--k-header-h)) 0 0;overscroll-behavior:contain')
        ->toContain('body.k-locked{overflow:hidden;position:fixed')
        ->not->toContain('inset:68px')
        ->not->toContain('grid-template-columns:1fr auto 1fr');
});

it('has exactly one h1 on the home page without a featured post and on later pages', function () {
    kPosts(12);

    expect(substr_count($this->get('/')->assertOk()->getContent(), '<h1'))->toBe(1)
        ->and(substr_count($this->get('/?page=2')->assertOk()->getContent(), '<h1'))->toBe(1);
});

it('shows a lone featured post without a "no posts" message under it', function () {
    Post::factory()->published()->create(['title' => 'منتج وحيد', 'slug' => 'only', 'featured_media_id' => kCover()]);

    $html = $this->get('/')->assertOk()
        ->assertSee('منتج وحيد')
        ->assertSee('width="1536" height="864"', false)
        ->assertDontSee('k-empty', false)
        ->getContent();

    expect(substr_count($html, '<h1'))->toBe(1);
});

it('labels the pagination in the site language', function () {
    kPosts(12);

    $this->get('/?page=2')->assertOk()
        ->assertSee('aria-label="التنقل بين الصفحات"', false)
        ->assertDontSee('aria-label="pagination"', false);
});

it('reserves the page featured image size to avoid layout shift', function () {
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about', 'featured_media_id' => kCover()]);

    $this->get('/about')->assertOk()->assertSee('width="1536" height="864"', false);
});

it('offers a dark mode that follows the device and remembers the visitor choice', function () {
    $this->get('/')->assertOk()
        ->assertSee("localStorage.getItem('qalam-mode')", false)
        ->assertSee("matchMedia('(prefers-color-scheme: dark)')", false)
        ->assertSee('data-qalam-mode aria-pressed="false" aria-label="الوضع الليلي"', false)
        ->assertSee("localStorage.setItem('qalam-mode', dark ? 'dark' : 'light')", false);

    expect(file_get_contents(dirname(__DIR__).'/assets/style.css'))->toContain('html[data-mode=dark]{--q-background:');
});

it('shows the footer text from the settings instead of the copyright line', function () {
    app(\App\Core\Settings\Settings::class)->set('general.footer_text', "جميع الحقوق محفوظة\n<b>لنا</b>");

    $this->get('/')->assertOk()->assertSee('جميع الحقوق محفوظة<br />', false)->assertSee('&lt;b&gt;لنا&lt;/b&gt;', false)->assertDontSee('<b>لنا</b>', false);
});
