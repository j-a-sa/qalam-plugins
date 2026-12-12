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
    app(ThemeManager::class)->activate('qalam-manara');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
});

function mnPosts(int $count = 8): array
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

it('renders every template of qalam-manara', function () {
    mnPosts(12); // more than one page (10 per page): /?page=2 past the end is a 404
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-manara/style.min.css', false)->assertSee('خبر رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/story-1')->assertOk()->assertSee('خبر رقم 1')->assertSee('#سوق')->assertDontSee('theme.');
    $this->get('/category/economy')->assertOk()->assertSee('اقتصاد');
    $this->get('/tag/market')->assertOk();
    $this->get('/search?q=خبر')->assertOk()->assertSee('خبر رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('mn-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-manara with a page as the front page', function () {
    mnPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-manara');

    foreach ($theme->manifest['tokens']['fonts'] ?? [] as $font) {
        $slug = ThemeManager::FONTS[$font];
        foreach (['regular', 'medium', 'bold'] as $weight) {
            expect(is_file($theme->path.'/assets/fonts/'.$slug.'/'.$weight.'.woff2'))->toBeTrue();
        }
    }

    $this->get('/')->assertSee('@font-face', false);
});

it('opens the mobile menu from a real, keyboard-reachable button', function () {
    $this->get('/')->assertOk()
        ->assertSee('<input type="checkbox" id="mn-nav-toggle" class="mn-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="mn-nav-open" class="mn-nav-button" aria-expanded="false" aria-controls="mn-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="mn-nav" id="mn-nav"', false)
        ->assertSee("button.setAttribute('aria-expanded', open ? 'true' : 'false')", false)
        ->assertSee("e.key === 'Escape' && toggle.checked) { close(); button.focus(); }", false);
});

it('never restores the mobile menu open after back, forward, reload, a link or a search', function () {
    $this->get('/')->assertOk()
        ->assertSee("addEventListener('pageshow', close)", false)
        ->assertSee("addEventListener('pagehide', close)", false)
        ->assertSee("a.addEventListener('click', close)", false)
        ->assertSee("f.addEventListener('submit', close)", false);
});

it('places the mobile menu under the header and admin dock at every breakpoint', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-manara')->path.'/assets/style.css');

    expect($css)->toContain('inset:calc(var(--q-dock-top,0px) + var(--mn-header-h)) 0 0;overscroll-behavior:contain')
        ->toContain(':root{--mn-header-h:66px}')
        ->toContain('body.mn-locked{overflow:hidden;position:fixed')
        ->not->toContain('inset:76px')
        ->not->toContain('inset:66px');
});

it('labels the pagination in the site language', function () {
    mnPosts(12);

    $this->get('/?page=2')->assertOk()
        ->assertSee('aria-label="التنقل بين الصفحات"', false)
        ->assertDontSee('aria-label="pagination"', false);
});

it('reserves the page featured image size to avoid layout shift', function () {
    $media = \App\Models\Media::query()->createQuietly(['disk' => 'uploads', 'path' => '2026/11/cover.jpg', 'filename' => 'cover.jpg', 'original_name' => 'cover.jpg', 'mime' => 'image/jpeg', 'size' => 1000, 'width' => 1600, 'height' => 900]);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about', 'featured_media_id' => $media->id]);

    $this->get('/about')->assertOk()->assertSee('width="1536" height="864"', false);
});

it('keeps the closed mobile menu sub-menus from catching taps on the page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-manara')->path.'/assets/style.css');

    expect($css)->toContain('.mn-nav__sub,.mn-nav__item--parent:hover>.mn-nav__sub,.mn-nav__item--parent:focus-within>.mn-nav__sub{position:static;opacity:1;visibility:inherit;')
        ->not->toContain('.mn-nav__sub{position:static;opacity:1;visibility:visible');
});

it('offers a dark mode that follows the device and remembers the visitor choice', function () {
    $this->get('/')->assertOk()
        ->assertSee("localStorage.getItem('qalam-mode')", false)
        ->assertSee("matchMedia('(prefers-color-scheme: dark)')", false)
        ->assertSee('data-qalam-mode aria-pressed="false" aria-label="الوضع الليلي"', false)
        ->assertSee("localStorage.setItem('qalam-mode', dark ? 'dark' : 'light')", false);

    expect(file_get_contents(dirname(__DIR__).'/assets/style.css'))->toContain('html[data-mode=dark]{--q-background:');
});

it('welcomes visitors with the mosque hero and announcement bar in both languages', function () {
    $this->get('/')->assertOk()
        ->assertSee('حيّاكم الله في رحاب المسجد')
        ->assertSee('class="mn-topbar__label">إعلان<', false)
        ->assertSee('<svg class="mn-hero__art"', false)
        ->assertSee('href="#mn-news"', false);

    app(Settings::class)->set('general.default_locale', 'en');
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()->assertSee('Welcome to the mosque')->assertSee('Lessons and announcements');
});

it('shows the date first on lesson cards', function () {
    mnPosts(2);

    $this->get('/')->assertOk()->assertSee('<time class="mn-card__date" datetime="', false);
});

it('shows the footer text from the settings instead of the copyright line', function () {
    app(\App\Core\Settings\Settings::class)->set('general.footer_text', "جميع الحقوق محفوظة\n<b>لنا</b>");

    $this->get('/')->assertOk()->assertSee('جميع الحقوق محفوظة<br />', false)->assertSee('&lt;b&gt;لنا&lt;/b&gt;', false)->assertDontSee('<b>لنا</b>', false);
});
