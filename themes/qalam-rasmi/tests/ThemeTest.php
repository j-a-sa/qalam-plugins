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
    app(ThemeManager::class)->activate('qalam-rasmi');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
});

function rsPosts(int $count = 8): array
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

it('renders every template of qalam-rasmi', function () {
    rsPosts(12); // more than one page (10 per page): /?page=2 past the end is a 404
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-rasmi/style.min.css', false)->assertSee('خبر رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/story-1')->assertOk()->assertSee('خبر رقم 1')->assertSee('#سوق')->assertDontSee('theme.');
    $this->get('/category/economy')->assertOk()->assertSee('اقتصاد');
    $this->get('/tag/market')->assertOk();
    $this->get('/search?q=خبر')->assertOk()->assertSee('خبر رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('rs-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-rasmi with a page as the front page', function () {
    rsPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-rasmi');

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
        ->assertSee('<input type="checkbox" id="rs-nav-toggle" class="rs-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="rs-nav-open" class="rs-nav-button" aria-expanded="false" aria-controls="rs-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="rs-nav" id="rs-nav"', false)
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
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-rasmi')->path.'/assets/style.css');

    expect($css)->toContain('inset:calc(var(--q-dock-top,0px) + var(--rs-header-h)) 0 0;overscroll-behavior:contain')
        ->toContain(':root{--rs-header-h:66px}')
        ->toContain('body.rs-locked{overflow:hidden;position:fixed')
        ->not->toContain('inset:76px')
        ->not->toContain('inset:66px');
});

it('labels the pagination in the site language', function () {
    rsPosts(12);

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
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-rasmi')->path.'/assets/style.css');

    expect($css)->toContain('.rs-nav__sub,.rs-nav__item--parent:hover>.rs-nav__sub,.rs-nav__item--parent:focus-within>.rs-nav__sub{position:static;opacity:1;visibility:inherit;')
        ->not->toContain('.rs-nav__sub{position:static;opacity:1;visibility:visible');
});

it('offers a dark mode that follows the device and remembers the visitor choice', function () {
    $this->get('/')->assertOk()
        ->assertSee("localStorage.getItem('qalam-mode')", false)
        ->assertSee("matchMedia('(prefers-color-scheme: dark)')", false)
        ->assertSee('data-qalam-mode aria-pressed="false" aria-label="الوضع الليلي"', false)
        ->assertSee("localStorage.setItem('qalam-mode', dark ? 'dark' : 'light')", false);

    expect(file_get_contents(dirname(__DIR__).'/assets/style.css'))->toContain('html[data-mode=dark]{--q-background:');
});

it('opens the home page with the organisation name, a statement and the site search', function () {
    rsPosts(3);

    $this->get('/')->assertOk()
        ->assertSee('موقع إلكتروني رسمي')
        ->assertSee('البوابة الإلكترونية')
        ->assertSee('نخدمكم بوضوح وشفافية')
        ->assertSee('<label class="rs-hero__label" for="rs-hero-q">ابحث في الأخبار والتعاميم والأنظمة والنماذج</label>', false)
        ->assertSee('<button class="rs-button" type="submit">بحث</button>', false)
        ->assertSee('class="rs-hero__band"', false)
        ->assertSee('class="rs-card__date"', false)
        ->assertDontSee('rs-hero__cross', false);
});

it('prints the home page strings in English', function () {
    app(Settings::class)->set('general.default_locale', 'en');
    rsPosts(2);

    $this->get('/')->assertOk()
        ->assertSee('An official website')
        ->assertSee('Serving you with clarity and transparency')
        ->assertSee('Search news, circulars, regulations and forms')
        ->assertSee('News and announcements')
        ->assertDontSee('theme.');
});

it('shows a home link above the title on inner pages', function () {
    rsPosts(1);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);

    $this->get('/about')->assertOk()
        ->assertSee('<nav class="rs-crumb" aria-label="مسار التصفح">', false)
        ->assertSee('<span aria-current="page">من نحن</span>', false);
    $this->get('/blog/story-1')->assertOk()->assertSee('class="rs-crumb"', false)->assertSee('اقتصاد');
    $this->get('/category/economy')->assertOk()->assertSee('class="rs-crumb"', false);
});

it('marks document links and sets tables as formal document tables', function () {
    $css = (string) file_get_contents(dirname(__DIR__).'/assets/style.css');

    expect($css)->toContain('[href$=".pdf" i]')
        ->toContain('[href$=".docx" i]')
        ->toContain('[href$=".xlsx" i]')
        ->toContain(':is(.rs-prose,.q-prose) th{background:var(--q-primary);color:#fff')
        ->not->toContain('@keyframes');
});

it('shows the footer text from the settings instead of the copyright line', function () {
    app(\App\Core\Settings\Settings::class)->set('general.footer_text', "جميع الحقوق محفوظة\n<b>لنا</b>");

    $this->get('/')->assertOk()->assertSee('جميع الحقوق محفوظة<br />', false)->assertSee('&lt;b&gt;لنا&lt;/b&gt;', false)->assertDontSee('<b>لنا</b>', false);
});
