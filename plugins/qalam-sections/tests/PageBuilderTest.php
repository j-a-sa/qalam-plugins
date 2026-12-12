<?php

use App\Core\Settings\Settings;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSections\Blocks\CountdownBlock;
use QalamSections\Blocks\CtaBlock;
use QalamSections\Blocks\HeroBlock;
use QalamSections\Blocks\ImageCardsBlock;
use QalamSections\Blocks\SiteMenuBlock;
use QalamSections\Patterns\Pattern;
use QalamSections\Section;
use QalamSections\SiteParts\SiteParts;
use QalamSections\SiteParts\SitePartsPage;
use QalamSections\Style;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function builderDoc(array ...$nodes): array
{
    return ['type' => 'doc', 'content' => $nodes];
}

function builderBlock(string $id, array $config): array
{
    return ['type' => 'customBlock', 'attrs' => ['id' => $id, 'config' => $config]];
}

function builderPage(array $content, string $locale = 'ar'): Post
{
    return Post::factory()->page()->published()->create(['slug' => 'builder-'.uniqid(), 'locale' => $locale, 'content' => $content]);
}

function builderMenu(string $locale = 'ar'): Menu
{
    $menu = Menu::query()->create(['name' => 'Main '.$locale, 'location' => 'primary', 'locale' => $locale]);
    $about = MenuItem::query()->create(['menu_id' => $menu->id, 'sort' => 1, 'type' => 'custom', 'label' => 'من نحن '.$locale, 'url' => '/about']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'parent_id' => $about->id, 'sort' => 1, 'type' => 'custom', 'label' => 'فريقنا', 'url' => '/team']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'sort' => 2, 'type' => 'custom', 'label' => 'تواصل', 'url' => 'https://example.org/contact', 'open_new_tab' => true]);

    return $menu;
}

it('turns valid style choices into classes and scoped custom properties on the wrapper only', function () {
    $html = HeroBlock::toHtml([
        'heading' => 'مرحبا', 'heading_size' => 'xl', 'text_size' => 'lg', 'text_align' => 'start', 'heading_font' => 'arabic',
        'text_color' => '#FFFFFF', 'accent_color' => '#e3a23b', 'content_width' => 'narrow', 'padding' => 'lg',
        'radius' => 'none', 'border' => 'thin', 'shadow' => 'md',
    ], []);

    expect($html)->toContain('class="qs qs-hero qs-hero-center qs-hs-xl qs-ts-lg qs-ta-start qs-hf-arabic qs-tc qs-w-narrow qs-pad-lg qs-r-none qs-b-thin qs-sh-md qs-boxed"')
        ->toContain('style="--qs-text:#ffffff;--qs-accent:#e3a23b;"')
        ->and(substr_count($html, 'style="'))->toBe(1);
});

it('leaves defaults out so a section keeps the theme look', function () {
    $html = CtaBlock::toHtml(['heading' => 'x', 'heading_size' => 'md', 'text_size' => 'md', 'heading_font' => 'theme', 'content_width' => 'normal', 'radius' => 'md', 'border' => 'none', 'shadow' => 'none', 'animation' => 'none', 'overlay_opacity' => '30'], []);

    expect($html)->toContain('<section class="qs qs-cta" data-qalam-section="cta">');
});

it('rejects injection attempts in every style value', function () {
    $html = CtaBlock::toHtml([
        'heading' => 'x',
        'text_color' => 'red;background:url(//evil)',
        'accent_color' => '#fff;}body{display:none',
        'gradient_to' => 'expression(alert(1))',
        'overlay_color' => '#12345"><script>',
        'bg_image' => 'javascript:alert(1)',
        'heading_size' => '"><img src=x onerror=alert(1)>',
        'text_align' => 'left;position:fixed',
        'padding' => ['lg'],
        'animation' => 'fade" onmouseover="x',
        'animation_delay' => '1000',
        'content_width' => 'calc(100%)',
    ], []);

    expect($html)->toContain('<section class="qs qs-cta" data-qalam-section="cta">')
        ->not->toContain('evil')->not->toContain('expression')->not->toContain('javascript')
        ->not->toContain('onerror')->not->toContain('onmouseover')->not->toContain('data-qs-anim')
        ->and(Style::hex('#abcd'))->toBe('#abcd')
        ->and(Style::hex('#abcde'))->toBeNull()
        ->and(Style::hex('rgb(0,0,0)'))->toBeNull()
        ->and(preg_match(Style::HEX_RULE, '#12'))->toBe(0);
});

it('adds a gradient and an image overlay as custom properties and marks the section filled', function () {
    $html = CtaBlock::toHtml(['heading' => 'x', 'background' => '#112233', 'gradient_to' => '#445566', 'gradient_direction' => 'end', 'bg_image' => 'sections/2026/12/a b(1).jpg', 'overlay_color' => '#000000', 'overlay_opacity' => '60'], []);

    expect($html)->toContain('class="qs qs-cta qs-filled qs-grad qs-grad-end qs-img qs-ov"')
        ->toContain('--qs-bg:#112233;--qs-bg2:#445566;--qs-img:url(&#039;')
        ->toContain('a%20b%281%29.jpg&#039;);--qs-ov:#000000;--qs-ovo:0.6;"')
        ->and(CtaBlock::toHtml(['heading' => 'x', 'bg_image' => 'https://cdn.example.com/x.jpg', 'overlay_color' => '#000'], []))
        ->toContain('class="qs qs-cta qs-filled qs-img qs-ov"')
        ->toContain("--qs-img:url(&#039;https://cdn.example.com/x.jpg&#039;);--qs-ov:#000;--qs-ovo:0.5;");

    expect(Section::styles())->toContain('.qs.qs-grad{')->toContain('.qs-ov::after{')->toContain('.qs-grad-end:dir(rtl){--qs-gdir:270deg}');
});

it('joins a hero cover image and style properties into one valid style attribute', function () {
    $html = HeroBlock::toHtml(['heading' => 'x', 'layout' => 'cover', 'image' => 'https://cdn.example.com/c.jpg', 'accent_color' => '#ff0000'], []);

    expect($html)->toContain('style="background-image:url(&#039;https://cdn.example.com/c.jpg&#039;);--qs-accent:#ff0000;"');
});

it('renders content saved before styling exactly as before', function () {
    expect(CtaBlock::toHtml(['heading' => 'جاهز؟', 'background' => '#123456', 'tone' => 'light'], []))
        ->toContain('<section class="qs qs-cta qs-light qs-filled" data-qalam-section="cta" style="--qs-bg:#123456;">')
        ->and(HeroBlock::toHtml(['heading' => 'x', 'layout' => 'cover', 'image' => 'https://cdn.example.com/c.jpg'], []))
        ->toContain('style="background-image:url(&#039;https://cdn.example.com/c.jpg&#039;)">');
});

it('carries style settings through child-page cards and countdown placeholders', function () {
    $cards = ImageCardsBlock::toHtml(['source' => 'children', 'parent_id' => 1, 'accent_color' => '#00ff00', 'animation' => 'up', 'evil' => 'x'], []);
    $settings = json_decode(base64_decode(preg_replace('~.*="([^"]+)".*~s', '$1', $cards)), true);

    expect($settings)->toHaveKeys(['accent_color', 'animation'])->not->toHaveKey('evil');

    $countdown = CountdownBlock::toHtml(['target' => now()->addDay()->format('Y-m-d H:i'), 'heading_size' => 'lg', 'shadow' => 'sm'], []);

    expect(CountdownBlock::expand($countdown))->toContain('qs-hs-lg')->toContain('qs-sh-sm');
});

it('marks animated sections and adds the animation script once, only on pages that use it', function () {
    $html = CtaBlock::toHtml(['heading' => 'x', 'animation' => 'start', 'animation_delay' => '300'], []);

    expect($html)->toContain('class="qs qs-cta qs-anim qs-anim-start qs-d-300" data-qalam-section="cta" data-qs-anim');

    $page = builderPage(builderDoc(
        builderBlock('qalam-section-cta', ['heading' => 'أول', 'animation' => 'fade']),
        builderBlock('qalam-section-cta', ['heading' => 'ثان', 'animation' => 'zoom']),
    ));
    $body = $this->get('/'.$page->slug)->assertOk()->getContent();

    expect(substr_count($body, 'id="qalam-sections-anim-js"'))->toBe(1)
        ->and($body)->toContain('IntersectionObserver')->toContain('prefers-reduced-motion: reduce');

    $plain = builderPage(builderDoc(builderBlock('qalam-section-cta', ['heading' => 'ساكن'])));

    $this->get('/'.$plain->slug)->assertOk()->assertDontSee('qalam-sections-anim-js', false);
});

it('never hides content without JavaScript and turns animation off for reduced motion', function () {
    $css = Section::styles();

    expect($css)->toContain('.qs-anim-on .qs-anim:not(.qs-in){opacity:0}')
        ->toContain('@media (prefers-reduced-motion:reduce){.qs-anim{transition:none}.qs-anim-on .qs-anim:not(.qs-in){opacity:1;transform:none}}')
        ->not->toMatch('/(^|\})\.qs-anim(-[a-z]+)?\{[^}]*opacity:0/m');
});

it('keeps the theme header and footer byte for byte when no saved section is chosen', function () {
    $page = builderPage(builderDoc(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص']]]));
    $before = $this->get('/'.$page->slug)->assertOk()->assertSee('class="q-header"', false)->assertSee('class="q-footer"', false)->getContent();

    $missing = Pattern::query()->create(['name' => 'Gone', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'محذوف']))]);
    $missingId = $missing->id;
    $missing->delete();
    app(Settings::class)->set(SiteParts::KEY, ['header' => ['all' => $missingId], 'footer' => ['en' => 99]]);

    $withoutNonce = fn (string $html) => preg_replace('/ nonce="[^"]+"/', '', $html);

    expect($withoutNonce($this->get('/'.$page->slug)->assertOk()->getContent()))->toBe($withoutNonce($before))
        ->and(SiteParts::replace('header', '<header>x</header>'))->toBe('<header>x</header>');
});

it('replaces the theme header and footer with the chosen saved sections', function () {
    builderMenu();
    $header = Pattern::query()->create(['name' => 'Header', 'content' => builderDoc(builderBlock('qalam-section-site-menu', ['location' => 'primary', 'brand' => true]))]);
    $footer = Pattern::query()->create(['name' => 'Footer', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'تذييل مخصص', 'animation' => 'fade']))]);
    app(Settings::class)->set(SiteParts::KEY, ['header' => ['all' => $header->id], 'footer' => ['all' => $footer->id]]);

    $page = builderPage(builderDoc(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص']]]));
    $html = $this->get('/'.$page->slug)->assertOk()->getContent();

    expect($html)->not->toContain('class="q-header"')->not->toContain('class="q-footer"')
        ->toContain('<header class="qs-site-header"><nav ')
        ->toContain('من نحن ar')
        ->toContain('<footer class="qs-site-footer">')
        ->toContain('تذييل مخصص')
        ->not->toContain('data-qalam-section-menu')
        ->and(substr_count($html, 'id="qalam-sections-css"'))->toBe(1)
        ->and(substr_count($html, 'id="qalam-sections-js"'))->toBe(1)
        ->and(substr_count($html, 'id="qalam-sections-anim-js"'))->toBe(1)
        ->and(strpos($html, 'id="qalam-sections-css"'))->toBeLessThan(strpos($html, '</head>'));
});

it('uses a language’s own header before the one for every language', function () {
    $all = Pattern::query()->create(['name' => 'All', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'ترويسة عامة']))]);
    $english = Pattern::query()->create(['name' => 'English', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'English header']))]);
    app(Settings::class)->set(SiteParts::KEY, ['header' => ['all' => $all->id, 'en' => $english->id]]);

    expect(SiteParts::chosen('header', 'ar'))->toBe($all->id)
        ->and(SiteParts::chosen('header', 'en'))->toBe($english->id)
        ->and(SiteParts::chosen('footer', 'en'))->toBe(0);

    app()->setLocale('en');
    expect(SiteParts::replace('header', 'theme'))->toContain('English header')->not->toContain('ترويسة عامة');

    app()->setLocale('ar');
    expect(SiteParts::replace('header', 'theme'))->toContain('ترويسة عامة');

    $page = builderPage(builderDoc(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص']]]));
    $this->get('/'.$page->slug)->assertOk()->assertSee('ترويسة عامة')->assertDontSee('English header');
});

it('guards a header that embeds itself', function () {
    $pattern = Pattern::query()->create(['name' => 'Loop', 'content' => builderDoc()]);
    $pattern->update(['content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'مرة واحدة']), builderBlock('qalam-section-saved', ['pattern' => $pattern->id]))]);
    app(Settings::class)->set(SiteParts::KEY, ['header' => ['all' => $pattern->id]]);

    expect(substr_count(SiteParts::replace('header', 'theme'), 'مرة واحدة'))->toBe(1);
});

it('renders the site menu with an accessible mobile toggle, in the current language', function () {
    builderMenu('ar');
    builderMenu('en');
    app(Settings::class)->set('general.site_title', 'موقعي');

    $html = SiteMenuBlock::expand(SiteMenuBlock::toHtml(['location' => 'primary', 'align' => 'center'], []));

    expect($html)->toContain('<nav class="qs qs-site-menu qs-menu-center" data-qalam-section="site-menu" aria-label="'.__('qalam-sections::site.menu_label').'" data-qs-menu>')
        ->toMatch('~<button type="button" class="qs-menu-toggle" aria-expanded="false" aria-controls="(qs-menu-\d+)" hidden>.*<ul class="qs-menu-list" id="\1">~s')
        ->toContain('من نحن ar')->not->toContain('من نحن en')
        ->toContain('<ul class="qs-menu-sub">')
        ->toContain('<li class="qs-menu-parent">')
        ->toContain('<a href="/about">من نحن ar</a>')
        ->toContain('<a href="https://example.org/contact" target="_blank" rel="noopener">تواصل</a>')
        ->toContain('<span>موقعي</span>');

    app()->setLocale('en');
    expect(SiteMenuBlock::menu(['brand' => false]))->toContain('من نحن en')->not->toContain('qs-menu-brand');

    expect(SiteMenuBlock::menu(['location' => 'nowhere"><x']))->not->toContain('nowhere')
        ->and(view('qalam-sections::scripts')->render())->toContain('[data-qs-menu]')
        ->and(collect(app(PluginManager::class)->editorBlocks())->map(fn ($b) => $b::getId()))->toContain('qalam-section-site-menu');
});

it('starts a new page from a saved section marked as a template', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $content = builderDoc(builderBlock('qalam-section-cta', ['heading' => 'من القالب']));
    $template = Pattern::query()->create(['name' => 'Landing', 'content' => $content, 'is_template' => true]);
    $other = Pattern::query()->create(['name' => 'Not a template', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'ليس قالبًا']))]);

    expect(Pattern::templateOptions())->toBe([$template->id => 'Landing'])
        ->and(\QalamSections\Patterns\Templates::content($other->id))->toBeNull()
        ->and(\QalamSections\Patterns\Templates::content($template->id))->toBe($content);

    Livewire::test(CreatePage::class)
        ->assertSee(__('qalam-sections::site.start_template'))
        ->fillForm(['qalam_sections_template' => $template->id])
        ->assertSchemaStateSet(['content' => $content])
        ->fillForm(['title' => 'صفحة من قالب', 'status' => Post::PUBLISHED, 'locale' => 'ar'])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Post::query()->where('title', 'صفحة من قالب')->firstOrFail();

    expect($page->content)->toBe($content);
    $this->get('/'.$page->slug)->assertOk()->assertSee('من القالب');
});

it('keeps the header and footer settings away from users who cannot manage settings', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    expect(SitePartsPage::canAccess())->toBeFalse();
    $this->get(SitePartsPage::getUrl())->assertForbidden();
    Livewire::test(SitePartsPage::class)->assertForbidden();

    expect(SiteParts::settings())->toBe(['header' => [], 'footer' => []]);
});

it('lets users who manage settings choose the header and footer', function () {
    $pattern = Pattern::query()->create(['name' => 'Header', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'x']))]);

    $this->actingAs(User::factory()->role('admin')->create());
    $this->get(SitePartsPage::getUrl())->assertOk()->assertSee(__('qalam-sections::site.header'));

    Livewire::test(SitePartsPage::class)
        ->fillForm(['header' => ['all' => (string) $pattern->id, 'en' => null], 'footer' => ['all' => null, 'ar' => (string) $pattern->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteParts::settings())->toBe(['header' => ['all' => $pattern->id], 'footer' => ['ar' => $pattern->id]]);

    Livewire::test(SitePartsPage::class)
        ->fillForm(['header' => ['all' => '999999']])
        ->call('save')
        ->assertHasFormErrors(['header.all']);
});

it('validates style colours and choices in the section editor', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $action = fn () => Filament\Actions\Testing\TestAction::make('customBlock')->schemaComponent('content')
        ->arguments(['id' => 'qalam-section-cta', 'config' => [], 'mode' => 'insert', 'editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]]);

    Livewire::test(QalamSections\Patterns\Resources\Pages\CreatePattern::class)
        ->callAction($action(), ['heading' => 'x', 'text_color' => 'red;x:y', 'animation' => 'spin'])
        ->assertHasErrors();

    Livewire::test(QalamSections\Patterns\Resources\Pages\CreatePattern::class)
        ->callAction($action(), ['heading' => 'x', 'text_color' => '#ffffff', 'heading_size' => 'lg', 'animation' => 'up', 'animation_delay' => '150'])
        ->assertHasNoErrors();
});

it('keeps the site menu items and brand out of reach of the placeholder', function () {
    builderMenu('ar');
    $forged = '<div data-qalam-section-menu="'.base64_encode(json_encode(['_items' => [['label' => 'x', 'url' => 'javascript:alert(1)', 'target' => null, 'active' => false, 'children' => []]], '_label' => 'forged'])).'" hidden></div>';

    expect(SiteMenuBlock::expand($forged))->toContain('من نحن ar')->not->toContain('javascript:')->not->toContain('forged');
});

it('runs every plugin’s blocks in the site header and footer, but none of the post-only filters', function () {
    \App\Plugins\Hooks::filter('content.blocks', fn (string $html) => str_replace('NEWSLETTER-SLOT', '<form class="signup">signup</form>', $html));
    \App\Plugins\Hooks::filter('post.content', fn (string $html) => $html.'<ins class="ad">ad</ins>', 30);
    $footer = Pattern::query()->create(['name' => 'Footer', 'content' => builderDoc(builderBlock('qalam-section-cta', ['heading' => 'NEWSLETTER-SLOT']))]);
    app(Settings::class)->set(SiteParts::KEY, ['footer' => ['all' => $footer->id]]);

    $html = SiteParts::replace('footer', '<footer>theme</footer>');

    expect($html)->toStartWith('<footer class="qs-site-footer">')
        ->toContain('<form class="signup">signup</form>')
        ->not->toContain('NEWSLETTER-SLOT')
        ->not->toContain('<ins class="ad">');
});
