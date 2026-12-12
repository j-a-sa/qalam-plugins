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
    app(ThemeManager::class)->activate('qalam-wajha');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/wajha-options-child'));
});

function wPosts(int $count = 8): array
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

it('renders every template of qalam-wajha', function () {
    wPosts(12); // more than one page (10 per page): /?page=2 past the end is a 404
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-wajha/style.min.css', false)->assertSee('خبر رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/story-1')->assertOk()->assertSee('خبر رقم 1')->assertSee('#سوق')->assertDontSee('theme.');
    $this->get('/category/economy')->assertOk()->assertSee('اقتصاد');
    $this->get('/tag/market')->assertOk();
    $this->get('/search?q=خبر')->assertOk()->assertSee('خبر رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('w-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-wajha with a page as the front page', function () {
    wPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-wajha');

    foreach ($theme->manifest['tokens']['fonts'] ?? [] as $font) {
        $slug = ThemeManager::FONTS[$font];
        foreach (['regular', 'medium', 'bold'] as $weight) {
            expect(is_file($theme->path.'/assets/fonts/'.$slug.'/'.$weight.'.woff2'))->toBeTrue();
        }
    }

    $this->get('/')->assertSee('@font-face', false);
});

function wMenu(int $count): void
{
    $menu = Menu::query()->create(['name' => 'رئيسية', 'location' => 'primary', 'locale' => 'ar']);

    for ($i = 1; $i <= $count; $i++) {
        $menu->rootItems()->create(['type' => 'custom', 'label' => 'عنصر '.$i, 'url' => '/item-'.$i, 'sort' => $i]);
    }
}

function wChildTheme(array $options): void
{
    File::ensureDirectoryExists(base_path('themes/wajha-options-child'));
    File::put(base_path('themes/wajha-options-child/theme.json'), json_encode(['name' => 'Wajha child', 'version' => '1.0.0', 'parent' => 'qalam-wajha', 'tokens' => ['options' => $options]]));
    app()->forgetInstance(ThemeManager::class);
    app(ThemeManager::class)->activate('wajha-options-child');
}

it('opens the mobile menu from a real, keyboard-reachable button', function () {
    $this->get('/')->assertOk()
        ->assertSee('<input type="checkbox" id="w-nav-toggle" class="w-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="w-nav-open" class="w-nav-button" aria-expanded="false" aria-controls="w-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="w-nav" id="w-nav"', false)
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
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-wajha')->path.'/assets/style.css');

    expect($css)->toContain('inset:calc(var(--q-dock-top,0px) + var(--w-header-h)) 0 0;overscroll-behavior:contain')
        ->toContain(':root{--w-header-h:66px}')
        ->toContain('body.w-locked{overflow:hidden;position:fixed')
        ->not->toContain('inset:76px')
        ->not->toContain('inset:66px');
});

it('labels the pagination in the site language', function () {
    wPosts(12);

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
    wMenu(3);
    $this->get('/')->assertOk()->assertSee('w-nav__item--cta', false);
});

it('keeps a short primary menu without a call-to-action', function () {
    wMenu(2);
    $this->get('/')->assertOk()->assertDontSee('w-nav__item--cta', false);
});

it('renders the logo white on the dark footer by default', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');

    $this->get('/')->assertOk()
        ->assertSee('class="w-brand__logo"', false)
        ->assertSee('class="w-footer__logo w-footer__logo--invert"', false);
});

it('lets a child theme switch the header call-to-action off and the footer logo to text', function () {
    wMenu(3);
    app(Settings::class)->setMany(['general.logo' => 'brand/logo.png', 'general.site_title' => 'شركة النور']);
    wChildTheme(['header_cta' => false, 'footer_logo' => 'text']);

    $this->get('/')->assertOk()
        ->assertSee('themes/qalam-wajha/style.min.css', false)
        ->assertDontSee('w-nav__item--cta', false)
        ->assertDontSee('w-footer__logo', false)
        ->assertSee('شركة النور');
});

it('keeps the uploaded logo as is when the footer logo option is original', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');
    wChildTheme(['footer_logo' => 'original']);

    $this->get('/')->assertOk()
        ->assertSee('class="w-footer__logo"', false)
        ->assertDontSee('w-footer__logo--invert', false);
});

it('drops the bottom gap when a full-width section ends a landing page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-wajha')->path.'/assets/style.css');

    expect($css)->toContain('.w-prose--full>.qs-full:last-child{margin-bottom:0}')
        ->toContain('.w-prose--full:has(>.qs-full:last-child){padding-bottom:0}')
        ->toContain('@supports not selector(:has(*))');
});

it('keeps the closed mobile menu sub-menus from catching taps on the page', function () {
    $css = (string) file_get_contents(app(ThemeManager::class)->find('qalam-wajha')->path.'/assets/style.css');

    expect($css)->toContain('.w-nav__sub,.w-nav__item--parent:hover>.w-nav__sub,.w-nav__item--parent:focus-within>.w-nav__sub{position:static;opacity:1;visibility:inherit;')
        ->not->toContain('.w-nav__sub{position:static;opacity:1;visibility:visible');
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
    $theme = app(ThemeManager::class)->find('qalam-wajha');

    expect($theme->customizerOptions())->toHaveKey('dark_mode')
        ->and($theme->tokens()['options']['dark_mode'])->toBeTrue();
    $this->get('/')->assertOk()->assertSee('data-qalam-mode', false)->assertSee("localStorage.getItem('qalam-mode')", false);

    app(Settings::class)->set('theme.qalam-wajha', ['options' => ['dark_mode' => false]]);
    app(PageCache::class)->flush();

    $this->get('/')->assertOk()->assertDontSee('data-qalam-mode aria-pressed', false)->assertDontSee("localStorage.getItem('qalam-mode')", false);
});

it('shows the footer text from the settings instead of the copyright line', function () {
    app(\App\Core\Settings\Settings::class)->set('general.footer_text', "جميع الحقوق محفوظة\n<b>لنا</b>");

    $this->get('/')->assertOk()->assertSee('جميع الحقوق محفوظة<br />', false)->assertSee('&lt;b&gt;لنا&lt;/b&gt;', false)->assertDontSee('<b>لنا</b>', false);
});
