<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    app(ThemeManager::class)->activate('qalam-sarh');
    app(PageCache::class)->flush();
});

afterEach(function () {
    app(PageCache::class)->flush();
    File::deleteDirectory(base_path('themes/sarh-options-child'));
});

function srPosts(int $count = 8): array
{
    $news = Category::query()->create(['name' => 'أعمال', 'slug' => 'business']);
    $tag = Tag::query()->create(['name' => 'نمو', 'slug' => 'growth']);
    $posts = [];

    for ($i = 1; $i <= $count; $i++) {
        $post = Post::factory()->published()->create(['title' => 'مقال رقم '.$i, 'slug' => 'article-'.$i, 'excerpt' => 'ملخص المقال '.$i, 'published_at' => now()->subMinutes($i)]);
        if ($i % 2) {
            $post->categories()->attach($news);
            $post->tags()->attach($tag);
        }
        $posts[] = $post;
    }

    return $posts;
}

function srMenu(int $count): void
{
    $menu = Menu::query()->create(['name' => 'رئيسية', 'location' => 'primary', 'locale' => 'ar']);

    for ($i = 1; $i <= $count; $i++) {
        $menu->rootItems()->create(['type' => 'custom', 'label' => 'عنصر '.$i, 'url' => '/item-'.$i, 'sort' => $i]);
    }
}

function srChildTheme(array $options): void
{
    File::ensureDirectoryExists(base_path('themes/sarh-options-child'));
    File::put(base_path('themes/sarh-options-child/theme.json'), json_encode(['name' => 'Sarh child', 'version' => '1.0.0', 'parent' => 'qalam-sarh', 'tokens' => ['options' => $options]]));
    app()->forgetInstance(ThemeManager::class);
    app(ThemeManager::class)->activate('sarh-options-child');
}

function sCss(): string
{
    return (string) file_get_contents(app(ThemeManager::class)->find('qalam-sarh')->path.'/assets/style.css');
}

it('renders every template of qalam-sarh', function () {
    srPosts(12);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => 'landing', 'template' => 'full']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-sarh/style.min.css', false)->assertSee('مقال رقم 1')->assertDontSee('theme.');
    $this->get('/?page=2')->assertOk();
    $this->get('/blog/article-1')->assertOk()->assertSee('مقال رقم 1')->assertSee('#نمو')->assertDontSee('theme.');
    $this->get('/category/business')->assertOk()->assertSee('أعمال');
    $this->get('/tag/growth')->assertOk();
    $this->get('/search?q=مقال')->assertOk()->assertSee('مقال رقم 2');
    $this->get('/about')->assertOk()->assertSee('من نحن');
    $this->get('/landing')->assertOk()->assertSee('s-page--full', false);
    $this->get('/missing-page')->assertNotFound();
});

it('renders qalam-sarh with a page as the front page', function () {
    srPosts(3);
    $front = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'الرئيسية', 'slug' => 'home', 'content' => '<p>مرحباً بكم</p>']);
    app(Settings::class)->setMany(['reading.front_page' => 'page', 'reading.front_page_id' => $front->id]);

    $this->get('/')->assertOk()->assertSee('مرحباً بكم');
});

it('ships the fonts it declares', function () {
    $theme = app(ThemeManager::class)->find('qalam-sarh');

    foreach ($theme->manifest['tokens']['fonts'] ?? [] as $font) {
        $slug = ThemeManager::FONTS[$font];
        foreach (['regular', 'medium', 'bold'] as $weight) {
            expect(is_file($theme->path.'/assets/fonts/'.$slug.'/'.$weight.'.woff2'))->toBeTrue();
        }
    }

    $this->get('/')->assertSee('@font-face', false);
});

it('exposes its extra colours as CSS variables', function () {
    $this->get('/')->assertOk()->assertSee('--q-highlight:#B8A9D8', false)->assertSee('--q-warm:#FFE9B3', false);
});

it('puts the header over the blue page head on blog, post and page views', function () {
    srPosts(2);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'من نحن', 'slug' => 'about']);

    $this->get('/')->assertOk()->assertSee('class="s-body s-overlay', false);
    $this->get('/blog/article-1')->assertOk()->assertSee('class="s-body s-overlay', false);
    $this->get('/about')->assertOk()->assertSee('class="s-body s-overlay', false);
    $this->get('/missing-page')->assertNotFound()->assertDontSee('s-overlay', false);
});

it('puts the header over a landing page only when it starts with an unfilled hero', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);

    $hero = fn (array $config) => ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-hero', 'config' => ['heading' => 'أهلاً'] + $config]];
    $page = fn (string $slug, array $content) => Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'هبوط', 'slug' => $slug, 'template' => 'full', 'content' => ['type' => 'doc', 'content' => $content]]);

    $page('hero-first', [$hero(['layout' => 'center'])]);
    $page('hero-filled', [$hero(['layout' => 'center', 'background' => '#ffffff'])]);
    $page('hero-light', [$hero(['layout' => 'split', 'background' => '#0F2385', 'tone' => 'light'])]);
    $page('hero-cover', [$hero(['layout' => 'cover', 'background' => '#ffffff', 'image' => 'https://example.com/team.jpg'])]);
    $page('text-first', [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'مقدمة']]], $hero(['layout' => 'center'])]);

    $this->get('/hero-first')->assertOk()->assertSee('class="s-body s-overlay', false);
    $this->get('/hero-light')->assertOk()->assertSee('class="s-body s-overlay', false);
    $this->get('/hero-cover')->assertOk()->assertSee('class="s-body s-overlay', false);
    $this->get('/hero-filled')->assertOk()->assertDontSee('s-overlay', false);
    $this->get('/text-first')->assertOk()->assertDontSee('s-overlay', false);
});

it('keeps the header solid when header_style is solid', function () {
    srPosts(2);
    srChildTheme(['header_style' => 'solid']);

    $this->get('/')->assertOk()->assertSee('themes/qalam-sarh/style.min.css', false)->assertDontSee('s-overlay', false);
});

it('opens the mobile menu from a real, keyboard-reachable button', function () {
    $this->get('/')->assertOk()
        ->assertSee('<input type="checkbox" id="s-nav-toggle" class="s-nav-toggle" aria-label="القائمة" autocomplete="off">', false)
        ->assertSee('<button type="button" id="s-nav-open" class="s-nav-button" aria-expanded="false" aria-controls="s-nav" aria-label="القائمة" hidden>', false)
        ->assertSee('<nav class="s-nav" id="s-nav"', false)
        ->assertSee("button.setAttribute('aria-expanded', open ? 'true' : 'false')", false)
        ->assertSee("e.key === 'Escape' && toggle.checked) { close(); button.focus(); }", false)
        ->assertSee("addEventListener('pageshow', close)", false)
        ->assertSee("addEventListener('pagehide', close)", false);
});

it('places the mobile menu under the header and admin dock', function () {
    expect(sCss())->toContain('inset:calc(var(--q-dock-top,0px) + var(--s-head-h)) 0 0;overscroll-behavior:contain')
        ->toContain('body.s-locked{overflow:hidden;position:fixed')
        ->toContain('.s-nav__sub,.s-nav__item--parent:hover>.s-nav__sub,.s-nav__item--parent:focus-within>.s-nav__sub{position:static;opacity:1;visibility:inherit;');
});

it('labels the pagination in the site language', function () {
    srPosts(12);

    $this->get('/?page=2')->assertOk()->assertSee('aria-label="التنقل بين الصفحات"', false);
});

it('turns the last primary menu item into the header call-to-action when the menu has three items', function () {
    srMenu(3);
    $this->get('/')->assertOk()->assertSee('s-nav__item--cta', false);
});

it('keeps a short primary menu without a call-to-action', function () {
    srMenu(2);
    $this->get('/')->assertOk()->assertDontSee('s-nav__item--cta', false);
});

it('renders the logo white over the hero and on the dark footer by default', function () {
    app(Settings::class)->set('general.logo', 'brand/logo.png');

    $this->get('/')->assertOk()
        ->assertSee('class="s-brand__logo s-brand__logo--main"', false)
        ->assertSee('class="s-brand__logo s-brand__logo--light s-invert"', false)
        ->assertSee('class="s-footer__logo s-invert"', false);
});

it('uses the light logo when one is uploaded', function () {
    app(Settings::class)->setMany(['general.logo' => 'brand/logo.png', 'general.logo_light' => 'brand/logo-light.png']);

    $this->get('/')->assertOk()
        ->assertSee('logo-light.png', false)
        ->assertDontSee('s-invert', false);
});

it('lets a child theme switch the header call-to-action off and the logo to text', function () {
    srMenu(3);
    app(Settings::class)->setMany(['general.logo' => 'brand/logo.png', 'general.site_title' => 'شركة النور']);
    srChildTheme(['header_cta' => false, 'footer_logo' => 'text']);

    $this->get('/')->assertOk()
        ->assertDontSee('s-nav__item--cta', false)
        ->assertDontSee('s-footer__logo', false)
        ->assertSee('شركة النور');
});

it('drops the bottom gap when a full-width section ends a landing page', function () {
    expect(sCss())->toContain('.s-prose--full>.qs-full:last-child{margin-bottom:0}')
        ->toContain('.s-prose--full:has(>.qs-full:last-child){padding-bottom:0}')
        ->toContain('@supports not selector(:has(*))');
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
