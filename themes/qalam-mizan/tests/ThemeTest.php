<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Post;
use App\Models\Tag;
use App\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    app(ThemeManager::class)->activate('qalam-mizan');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/mizan-options-child'));
});

function mzPosts(int $count = 8): array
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

it('renders every template of qalam-mizan', function () {
    mzPosts(12); // more than one page (10 per page): /?page=2 past the end is a 404
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-mizan/style.min.css', false)->assertSee('خبر رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/story-1')->assertOk()->assertSee('خبر رقم 1')->assertSee('#سوق')->assertDontSee('theme.');
    $this->get('/category/economy')->assertOk()->assertSee('اقتصاد');
    $this->get('/tag/market')->assertOk();
    $this->get('/search?q=خبر')->assertOk()->assertSee('خبر رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('mz-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-mizan with a page as the front page', function () {
    mzPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-mizan');

    foreach ($theme->manifest['tokens']['fonts'] ?? [] as $font) {
        $slug = ThemeManager::FONTS[$font];
        foreach (['regular', 'medium', 'bold'] as $weight) {
            expect(is_file($theme->path.'/assets/fonts/'.$slug.'/'.$weight.'.woff2'))->toBeTrue();
        }
    }

    $this->get('/')->assertSee('@font-face', false);
});

function mzMenu(int $count): void
{
    $menu = Menu::query()->create(['name' => 'رئيسية', 'location' => 'primary', 'locale' => 'ar']);

    for ($i = 1; $i <= $count; $i++) {
        $menu->rootItems()->create(['type' => 'custom', 'label' => 'عنصر '.$i, 'url' => '/item-'.$i, 'sort' => $i]);
    }
}

function mzChildTheme(array $options): void
{
    File::ensureDirectoryExists(base_path('themes/mizan-options-child'));
    File::put(base_path('themes/mizan-options-child/theme.json'), json_encode(['name' => 'Mizan child', 'version' => '1.0.0', 'parent' => 'qalam-mizan', 'tokens' => ['options' => $options]]));
    app()->forgetInstance(ThemeManager::class);
    app(ThemeManager::class)->activate('mizan-options-child');
}

it('opens the mobile menu from a real, keyboard-reachable button', function () {
    $this->get('/')->assertOk()
        ->assertSee('<input type="checkbox" id="mz-nav-toggle" class="mz-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="mz-nav-open" class="mz-nav-button" aria-expanded="false" aria-controls="mz-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="mz-nav" id="mz-nav"', false)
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
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-mizan')->path.'/assets/style.css');

    expect($css)->toContain('inset:calc(var(--q-dock-top,0px) + var(--mz-header-h)) 0 0;overscroll-behavior:contain')
        ->toContain(':root{--mz-header-h:66px}')
        ->toContain('body.mz-locked{overflow:hidden;position:fixed')
        ->not->toContain('inset:76px')
        ->not->toContain('inset:66px');
});

it('labels the pagination in the site language', function () {
    mzPosts(12);

    $this->get('/?page=2')->assertOk()
        ->assertSee('aria-label="التنقل بين الصفحات"', false)
        ->assertDontSee('aria-label="pagination"', false);
});

it('reserves the page featured image size to avoid layout shift', function () {
    $media = \App\Models\Media::query()->createQuietly(['disk' => 'uploads', 'path' => '2026/11/cover.jpg', 'filename' => 'cover.jpg', 'original_name' => 'cover.jpg', 'mime' => 'image/jpeg', 'size' => 1000, 'width' => 1600, 'height' => 900]);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about', 'featured_media_id' => $media->id]);

    $this->get('/about')->assertOk()->assertSee('width="1536" height="864"', false);
});

it('turns the last primary menu item into the header call-to-action when the menu has three items', function () {
    mzMenu(3);
    $this->get('/')->assertOk()->assertSee('mz-nav__item--cta', false);
});

it('keeps a short primary menu without a call-to-action', function () {
    mzMenu(2);
    $this->get('/')->assertOk()->assertDontSee('mz-nav__item--cta', false);
});

it('renders the logo white on the dark footer by default', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');

    $this->get('/')->assertOk()
        ->assertSee('class="mz-brand__logo"', false)
        ->assertSee('class="mz-footer__logo mz-footer__logo--invert"', false);
});

it('lets a child theme switch the header call-to-action off and the footer logo to text', function () {
    mzMenu(3);
    app(Settings::class)->setMany(['general.logo' => 'brand/logo.png', 'general.site_title' => 'شركة النور']);
    mzChildTheme(['header_cta' => false, 'footer_logo' => 'text']);

    $this->get('/')->assertOk()
        ->assertSee('themes/qalam-mizan/style.min.css', false)
        ->assertDontSee('mz-nav__item--cta', false)
        ->assertDontSee('mz-footer__logo', false)
        ->assertSee('شركة النور');
});

it('keeps the uploaded logo as is when the footer logo option is original', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');
    mzChildTheme(['footer_logo' => 'original']);

    $this->get('/')->assertOk()
        ->assertSee('class="mz-footer__logo"', false)
        ->assertDontSee('mz-footer__logo--invert', false);
});

it('drops the bottom gap when a full-width section ends a landing page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-mizan')->path.'/assets/style.css');

    expect($css)->toContain('.mz-prose--full>.qs-full:last-child{margin-bottom:0}')
        ->toContain('.mz-prose--full:has(>.qs-full:last-child){padding-bottom:0}')
        ->toContain('@supports not selector(:has(*))');
});

it('keeps the closed mobile menu sub-menus from catching taps on the page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-mizan')->path.'/assets/style.css');

    expect($css)->toContain('.mz-nav__sub,.mz-nav__item--parent:hover>.mz-nav__sub,.mz-nav__item--parent:focus-within>.mz-nav__sub{position:static;opacity:1;visibility:inherit;')
        ->not->toContain('.mz-nav__sub{position:static;opacity:1;visibility:visible');
});

it('offers a dark mode that follows the device and remembers the visitor choice', function () {
    $this->get('/')->assertOk()
        ->assertSee("localStorage.getItem('qalam-mode')", false)
        ->assertSee("matchMedia('(prefers-color-scheme: dark)')", false)
        ->assertSee('data-qalam-mode aria-pressed="false" aria-label="الوضع الليلي"', false)
        ->assertSee("localStorage.setItem('qalam-mode', dark ? 'dark' : 'light')", false);

    expect(file_get_contents(dirname(__DIR__).'/assets/style.css'))->toContain('html[data-mode=dark]{--q-background:');
});

it('offers dark mode as a theme option and drops its button and script when switched off', function () {
    $theme = app(ThemeManager::class)->find('qalam-mizan');

    expect($theme->customizerOptions())->toHaveKey('dark_mode')
        ->and($theme->tokens()['options']['dark_mode'])->toBeTrue();
    $this->get('/')->assertOk()->assertSee('data-qalam-mode', false)->assertSee("localStorage.getItem('qalam-mode')", false);

    app(Settings::class)->set('theme.qalam-mizan', ['options' => ['dark_mode' => false]]);
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()->assertDontSee('data-qalam-mode aria-pressed', false)->assertDontSee("localStorage.getItem('qalam-mode')", false);
});

it('opens the home page with the firm statement and scales motif in Arabic and English', function () {
    mzPosts(3);

    $this->get('/')->assertOk()
        ->assertSee('mz-hero__art', false)
        ->assertSee('خبرة مهنية تحفظ حقوقك وتدعم قراراتك')
        ->assertSee('مقالات ورؤى')
        ->assertSee('خبر رقم 1')
        ->assertDontSee('mz-button--ghost', false);

    app(Settings::class)->set('general.default_locale', 'en');
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()
        ->assertSee('Professional counsel that protects your rights and supports your decisions')
        ->assertSee('Read our articles')
        ->assertDontSee('theme.');
});

it('points the hero consultation button to the last primary menu item', function () {
    mzMenu(3);

    $this->get('/')->assertOk()
        ->assertSee('<a class="mz-button" href="/item-3">عنصر 3</a>', false)
        ->assertSee('class="mz-button mz-button--ghost" href="#mz-news"', false);
});

it('styles blockquotes as pull quotes and ordered lists as numbered clauses', function () {
    $css = (string) file_get_contents(dirname(__DIR__).'/assets/style.css');

    expect($css)->toContain(':is(.mz-prose,.q-prose) blockquote::before{content:"\201D"')
        ->toContain('counter-increment:mz-clause')
        ->toContain('content:counters(mz-clause,".")');
});

it('shows the footer text from the settings instead of the copyright line', function () {
    app(\App\Core\Settings\Settings::class)->set('general.footer_text', "جميع الحقوق محفوظة\n<b>لنا</b>");

    $this->get('/')->assertOk()->assertSee('جميع الحقوق محفوظة<br />', false)->assertSee('&lt;b&gt;لنا&lt;/b&gt;', false)->assertDontSee('<b>لنا</b>', false);
});
