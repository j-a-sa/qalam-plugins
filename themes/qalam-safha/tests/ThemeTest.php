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
    app(ThemeManager::class)->activate('qalam-safha');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/safha-options-child'));
});

function shPosts(int $count = 8): array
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

it('renders every template of qalam-safha', function () {
    shPosts(12); // more than one page (10 per page): /?page=2 past the end is a 404
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-safha/style.min.css', false)->assertSee('خبر رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/story-1')->assertOk()->assertSee('خبر رقم 1')->assertSee('#سوق')->assertDontSee('theme.');
    $this->get('/category/economy')->assertOk()->assertSee('اقتصاد');
    $this->get('/tag/market')->assertOk();
    $this->get('/search?q=خبر')->assertOk()->assertSee('خبر رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('sh-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-safha with a page as the front page', function () {
    shPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-safha');

    foreach ($theme->manifest['tokens']['fonts'] ?? [] as $font) {
        $slug = ThemeManager::FONTS[$font];
        foreach (['regular', 'medium', 'bold'] as $weight) {
            expect(is_file($theme->path.'/assets/fonts/'.$slug.'/'.$weight.'.woff2'))->toBeTrue();
        }
    }

    $this->get('/')->assertSee('@font-face', false);
});

function shMenu(int $count): void
{
    $menu = Menu::query()->create(['name' => 'رئيسية', 'location' => 'primary', 'locale' => 'ar']);

    for ($i = 1; $i <= $count; $i++) {
        $menu->rootItems()->create(['type' => 'custom', 'label' => 'عنصر '.$i, 'url' => '/item-'.$i, 'sort' => $i]);
    }
}

function shChildTheme(array $options): void
{
    File::ensureDirectoryExists(base_path('themes/safha-options-child'));
    File::put(base_path('themes/safha-options-child/theme.json'), json_encode(['name' => 'Safha child', 'version' => '1.0.0', 'parent' => 'qalam-safha', 'tokens' => ['options' => $options]]));
    app()->forgetInstance(ThemeManager::class);
    app(ThemeManager::class)->activate('safha-options-child');
}

it('opens the mobile menu from a real, keyboard-reachable button', function () {
    $this->get('/')->assertOk()
        ->assertSee('<input type="checkbox" id="sh-nav-toggle" class="sh-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="sh-nav-open" class="sh-nav-button" aria-expanded="false" aria-controls="sh-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="sh-nav" id="sh-nav"', false)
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
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-safha')->path.'/assets/style.css');

    expect($css)->toContain('inset:calc(var(--q-dock-top,0px) + var(--sh-header-h)) 0 0;overscroll-behavior:contain')
        ->toContain(':root{--sh-header-h:58px}')
        ->toContain('body.sh-locked{overflow:hidden;position:fixed')
        ->not->toContain('inset:76px')
        ->not->toContain('inset:66px');
});

it('labels the pagination in the site language', function () {
    shPosts(12);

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
    shMenu(3);
    $this->get('/')->assertOk()->assertSee('sh-nav__item--cta', false);
});

it('keeps a short primary menu without a call-to-action', function () {
    shMenu(2);
    $this->get('/')->assertOk()->assertDontSee('sh-nav__item--cta', false);
});

it('renders the logo white on the dark footer by default', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');

    $this->get('/')->assertOk()
        ->assertSee('class="sh-brand__logo"', false)
        ->assertSee('class="sh-footer__logo sh-footer__logo--invert"', false);
});

it('lets a child theme switch the header call-to-action off and the footer logo to text', function () {
    shMenu(3);
    app(Settings::class)->setMany(['general.logo' => 'brand/logo.png', 'general.site_title' => 'شركة النور']);
    shChildTheme(['header_cta' => false, 'footer_logo' => 'text']);

    $this->get('/')->assertOk()
        ->assertSee('themes/qalam-safha/style.min.css', false)
        ->assertDontSee('sh-nav__item--cta', false)
        ->assertDontSee('sh-footer__logo', false)
        ->assertSee('شركة النور');
});

it('keeps the uploaded logo as is when the footer logo option is original', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');
    shChildTheme(['footer_logo' => 'original']);

    $this->get('/')->assertOk()
        ->assertSee('class="sh-footer__logo"', false)
        ->assertDontSee('sh-footer__logo--invert', false);
});

it('drops the bottom gap when a full-width section ends a landing page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-safha')->path.'/assets/style.css');

    expect($css)->toContain('.sh-prose--full>.qs-full:last-child{margin-bottom:0}')
        ->toContain('.sh-prose--full:has(>.qs-full:last-child){padding-bottom:0}')
        ->toContain('@supports not selector(:has(*))');
});

it('keeps the closed mobile menu sub-menus from catching taps on the page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-safha')->path.'/assets/style.css');

    expect($css)->toContain('.sh-nav__sub,.sh-nav__item--parent:hover>.sh-nav__sub,.sh-nav__item--parent:focus-within>.sh-nav__sub{position:static;opacity:1;visibility:inherit;')
        ->not->toContain('.sh-nav__sub{position:static;opacity:1;visibility:visible');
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
    $theme = app(ThemeManager::class)->find('qalam-safha');

    expect($theme->customizerOptions())->toHaveKey('dark_mode')
        ->and($theme->tokens()['options']['dark_mode'])->toBeTrue();
    $this->get('/')->assertOk()->assertSee('data-qalam-mode', false)->assertSee("localStorage.getItem('qalam-mode')", false);

    app(Settings::class)->set('theme.qalam-safha', ['options' => ['dark_mode' => false]]);
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()->assertDontSee('data-qalam-mode aria-pressed', false)->assertDontSee("localStorage.getItem('qalam-mode')", false);
});

it('opens the home page with the centred hero in Arabic and English', function () {
    shPosts(3);

    $this->get('/')->assertOk()
        ->assertSee('sh-hero__shapes', false)
        ->assertSee('كل ما تحتاجه في صفحة واحدة')
        ->assertSee('آخر التحديثات')
        ->assertSee('خبر رقم 1');

    app(Settings::class)->set('general.default_locale', 'en');
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()
        ->assertSee('Everything you need on one page')
        ->assertSee('Learn more')
        ->assertDontSee('theme.');
});

it('keeps the call-to-action in the slim header and in a phone bar that links to the last menu item', function () {
    shMenu(3);

    $this->get('/')->assertOk()
        ->assertSee('<a class="sh-header__cta" href="/item-3">عنصر 3</a>', false)
        ->assertSee('<footer class="sh-footer sh-footer--bar">', false)
        ->assertSee('<a class="sh-button sh-cta-bar__link" href="/item-3">عنصر 3</a>', false)
        ->assertSee('<a class="sh-button" href="/item-3">عنصر 3</a>', false);

    $css = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__).'/assets/style.css'));

    expect($css)->toContain("\n.sh-cta-bar{display:none}\n")
        ->toContain('.sh-footer--bar{padding-bottom:calc(78px + env(safe-area-inset-bottom,0px))}')
        ->toContain('.sh-cta-bar{display:block;position:fixed;inset-inline:0;bottom:0;');
});

it('shows the phone call-to-action bar for a one-item menu and hides it without a menu', function () {
    $this->get('/')->assertOk()
        ->assertSee('<footer class="sh-footer">', false)
        ->assertDontSee('sh-cta-bar', false)
        ->assertDontSee('sh-header__cta', false);

    shMenu(1);
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()
        ->assertSee('<a class="sh-button sh-cta-bar__link" href="/item-1">عنصر 1</a>', false)
        ->assertDontSee('sh-header__cta', false);
});

it('alternates background bands and centres headings on full-width pages', function () {
    $css = (string) file_get_contents(dirname(__DIR__).'/assets/style.css');

    expect($css)->toContain('.sh-prose--full>:is(section,.qs):nth-child(even):not(.qs-full):not(.qs-light):not([style*=background]){')
        ->toContain('.sh-prose--full>h2{max-width:20em;margin-top:2.6em;text-align:center;');
});

it('shows the footer text from the settings instead of the copyright line', function () {
    app(\App\Core\Settings\Settings::class)->set('general.footer_text', "جميع الحقوق محفوظة\n<b>لنا</b>");

    $this->get('/')->assertOk()->assertSee('جميع الحقوق محفوظة<br />', false)->assertSee('&lt;b&gt;لنا&lt;/b&gt;', false)->assertDontSee('<b>لنا</b>', false);
});
