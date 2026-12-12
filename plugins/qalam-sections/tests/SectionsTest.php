<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamSections\Blocks\FeaturesBlock;
use QalamSections\Blocks\HeroBlock;
use QalamSections\Blocks\ImageCardsBlock;
use QalamSections\Blocks\VideoBlock;
use QalamSections\Plugin;
use QalamSections\Section;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function landing(array $blocks): Post
{
    return Post::factory()->published()->create([
        'type' => Post::TYPE_PAGE,
        'slug' => 'landing',
        'title' => 'هبوط',
        'locale' => 'ar',
        'content' => ['type' => 'doc', 'content' => array_map(fn ($b) => ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-'.$b[0], 'config' => $b[1]]], $blocks)],
    ]);
}

it('registers all section blocks in the editor', function () {
    $ids = collect(app(PluginManager::class)->editorBlocks())->map(fn ($b) => $b::getId());

    foreach (Plugin::BLOCKS as $block) {
        expect($ids)->toContain($block::getId());
    }
});

it('renders a landing page with styles once', function () {
    landing([
        ['hero', ['eyebrow' => 'جديد', 'heading' => 'موقعك جاهز خلال يوم', 'text' => "سطر أول\nسطر ثانٍ", 'primary_label' => 'ابدأ الآن', 'primary_url' => '/contact', 'secondary_label' => 'اعرف أكثر', 'secondary_url' => 'javascript:alert(1)', 'layout' => 'center', 'background' => '#0f3d3e', 'tone' => 'light', 'full_width' => true]],
        ['features', ['heading' => 'لماذا نحن', 'columns' => 3, 'items' => [['icon' => '⚡', 'title' => 'سريع', 'text' => 'تحميل فوري'], ['icon' => '🔒', 'title' => 'آمن', 'text' => '<script>x</script>']]]],
        ['stats', ['items' => [['value' => '+250', 'label' => 'عميل'], ['value' => '99%', 'label' => 'رضا']]]],
        ['steps', ['heading' => 'كيف نعمل', 'items' => [['title' => 'تواصل'], ['title' => 'تصميم'], ['title' => 'إطلاق']]]],
        ['pricing', ['plans' => [['name' => 'أساسي', 'price' => '99 ر.س', 'period' => 'شهرياً', 'features' => "نطاق مجاني\nبريد", 'button_label' => 'اشترك', 'button_url' => '/signup'], ['name' => 'احترافي', 'price' => '199 ر.س', 'featured' => true]]]],
        ['video', ['heading' => 'شاهد', 'url' => 'https://youtu.be/dQw4w9WgXcQ']],
        ['cta', ['heading' => 'جاهز تبدأ؟', 'primary_label' => 'تواصل معنا', 'primary_url' => 'https://wa.me/966500000000', 'background' => 'red;background:url(x)']],
        ['spacer', ['size' => 'lg', 'divider' => true]],
    ]);

    $html = $this->get('/landing')->assertOk()
        ->assertSee('موقعك جاهز خلال يوم')
        ->assertSee('سطر أول<br>سطر ثانٍ', false)
        ->assertSee('href="/contact"', false)
        ->assertDontSee('javascript:alert', false)
        ->assertSee('qs-full', false)
        ->assertSee('--qs-bg:#0f3d3e', false)
        ->assertSee('qs-cols-3', false)
        ->assertSee('&lt;script&gt;x&lt;/script&gt;', false)
        ->assertSee('+250')
        ->assertSee('qs-plan-featured', false)
        ->assertSee(__('qalam-sections::messages.most_popular'))
        ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0', false)
        ->assertSee('qs-spacer-lg', false)
        ->assertDontSee('red;background', false)
        ->getContent();

    expect(substr_count($html, 'id="qalam-sections-css"'))->toBe(1);
});

it('leaves pages without sections untouched', function () {
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'about', 'title' => 'من نحن', 'locale' => 'ar']);

    expect($this->get('/about')->assertOk()->getContent())->not->toContain('qalam-sections-css');
});

it('uses the cover layout only when an image is set', function () {
    $without = HeroBlock::toHtml(['heading' => 'عنوان', 'layout' => 'cover'], []);
    $with = HeroBlock::toHtml(['heading' => 'عنوان', 'layout' => 'cover', 'image' => 'sections/2026/11/hero.jpg', 'background' => '#111'], []);

    expect($without)->toContain('qs-hero-center')->not->toContain('background-image')
        ->and($with)->toContain('qs-hero-cover')->toContain('background-image:url(')->toContain('sections/2026/11/hero.jpg')->toContain('--qs-bg:#111')
        ->and(substr_count($with, 'style="'))->toBe(1);
});

it('accepts only YouTube and Vimeo videos', function () {
    expect(Section::video('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and(Section::video('https://vimeo.com/123456789'))->toBe('https://player.vimeo.com/video/123456789?dnt=1')
        ->and(Section::video('https://evil.example.com/watch?v=dQw4w9WgXcQ'))->toBeNull()
        ->and(VideoBlock::toHtml(['url' => 'https://example.com/x.mp4'], []))->not->toContain('<iframe');
});

it('sanitizes section anchor ids', function () {
    expect(Section::anchor('Our Services'))->toBe('our-services')
        ->and(Section::anchor('  #Services!  '))->toBe('services')
        ->and(Section::anchor('--a  b__c--'))->toBe('a-b-c')
        ->and(Section::anchor('"><script>x</script>'))->toBe('scriptxscript')
        ->and(Section::anchor('خدماتنا'))->toBeNull()
        ->and(Section::anchor(null))->toBeNull()
        ->and(Section::anchor('---'))->toBeNull();
});

it('renders the anchor id on every section wrapper', function () {
    Post::factory()->published()->create(['type' => Post::TYPE_POST, 'slug' => 'anchor-post', 'title' => 'مقال', 'locale' => app()->getLocale()]);

    foreach (array_filter(Plugin::BLOCKS, fn ($block) => is_subclass_of($block, \QalamSections\Blocks\SectionBlock::class)) as $block) {
        $html = $block::toHtml(['anchor' => 'Our Services', 'heading' => 'x', 'text' => 't', 'items' => [['title' => 't', 'quote' => 'q', 'name' => 'n', 'label' => 'l', 'percent' => 5]], 'members' => [['name' => 'n']], 'groups' => [['items' => [['name' => 'n']]]], 'columns' => [['title' => 'a'], ['title' => 'b']], 'rows' => [['label' => 'r']], 'links' => [['network' => 'x', 'value' => 'https://x.com/a']], 'before' => 'sections/2026/12/a.jpg', 'after' => 'sections/2026/12/b.jpg', 'plans' => [['name' => 'p']], 'buttons' => [['label' => 'b', 'url' => '/b']], 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'tabs' => [['title' => 'a', 'body' => 'b']], 'target' => now()->addYear()->toDateTimeString(), 'lat' => 24.7, 'lng' => 46.7], []);
        $html = method_exists($block, 'expand') ? $block::expand($html) : $html;

        expect($html)->toContain('id="our-services"');
    }

    expect(FeaturesBlock::toHtml(['heading' => 'x'], []))->not->toContain(' id="')
        ->and(FeaturesBlock::toHtml(['anchor' => '"onmouseover="x', 'heading' => 'x'], []))->toContain('id="onmouseoverx"')->not->toContain('onmouseover="');
});

it('makes feature cards clickable only for safe links', function () {
    $html = FeaturesBlock::toHtml(['items' => [
        ['title' => 'خدمات', 'url' => '/services'],
        ['title' => 'قسم', 'url' => '#contact'],
        ['title' => 'خارجي', 'url' => 'https://example.com/a'],
        ['title' => 'سيئ', 'url' => 'javascript:alert(1)'],
        ['title' => 'بروتوكول نسبي', 'url' => '//evil.example.com'],
        ['title' => 'بريد', 'url' => 'mailto:a@b.c'],
        ['title' => 'بدون'],
    ]], []);

    expect($html)->toContain('<a class="qs-card-link" href="/services">خدمات</a>')
        ->toContain('href="#contact"')
        ->toContain('href="https://example.com/a"')
        ->not->toContain('javascript:')
        ->not->toContain('evil.example.com')
        ->not->toContain('mailto:')
        ->and(substr_count($html, 'qs-card-linked'))->toBe(3)
        ->and(Section::cardUrl('/'))->toBe('/')
        ->and(Section::cardUrl('ftp://x'))->toBeNull();
});

it('takes colors and fonts from the theme with fallbacks', function () {
    $css = Section::styles();

    expect($css)->toContain('--qs-accent:var(--q-primary,var(--color-primary,var(--accent,#0f3d3e)))')
        ->toContain('var(--q-accent,')
        ->toContain('var(--q-surface,')
        ->toContain('var(--q-border,')
        ->toContain('var(--q-text,')
        ->toContain('var(--q-font-heading,')
        ->toContain('rgba(255,255,255,.85)');
});

it('renders manual image cards with lazy images, alt text and safe stretched links', function () {
    $html = ImageCardsBlock::toHtml([
        'eyebrow' => 'خدماتنا', 'heading' => 'ماذا نقدم', 'intro' => 'حلول متكاملة', 'columns' => 4,
        'items' => [
            ['image' => 'sections/2026/11/a.jpg', 'title' => 'تصميم', 'text' => 'مواقع سريعة', 'url' => '/design'],
            ['image' => 'https://cdn.example.com/b.jpg', 'title' => 'استضافة', 'url' => 'javascript:alert(1)'],
            ['title' => 'دعم'],
        ],
    ], []);

    expect($html)->toContain('data-qalam-section="image-cards"')
        ->toContain('<span class="qs-eyebrow">خدماتنا</span>')
        ->toContain('<h2>ماذا نقدم</h2>')
        ->toContain('class="qs-icards qs-icards-4"')
        ->toContain('<ul ')
        ->toContain('sections/2026/11/a.jpg')
        ->toContain('alt="تصميم" loading="lazy"')
        ->toContain('<a class="qs-icard-link" href="/design">تصميم</a>')
        ->not->toContain('javascript:')
        ->not->toContain('qs-icard-num')
        ->not->toContain('qs-btn')
        ->not->toContain('<style')
        ->and(substr_count($html, 'qs-icard-linked'))->toBe(1)
        ->and(substr_count($html, '<li>'))->toBe(3);

    expect(ImageCardsBlock::toHtml(['columns' => 9, 'items' => [['title' => 'x']]], []))->toContain('qs-icards-3');
});

it('numbers image cards and shows a button instead of a stretched link when a label is set', function () {
    $html = ImageCardsBlock::toHtml(['numbered' => true, 'button_label' => 'اقرأ المزيد', 'columns' => 2, 'items' => [
        ['image' => 'a.jpg', 'title' => 'أولى', 'url' => '/one'],
        ['image' => 'b.jpg', 'title' => 'ثانية', 'url' => 'https://example.com/two'],
        ['image' => 'c.jpg', 'title' => 'بلا رابط'],
    ]], []);

    expect($html)->toContain('<ol class="qs-icards qs-icards-2 qs-icards-numbered" role="list">')
        ->toContain('<span class="qs-icard-num" aria-hidden="true">01</span>')
        ->toContain('<span class="qs-icard-num" aria-hidden="true">03</span>')
        ->toContain('<a class="qs-btn qs-icard-btn" href="/one">اقرأ المزيد<span class="qs-sr"> — أولى</span></a>')
        ->toContain('href="https://example.com/two"')
        ->not->toContain('qs-icard-link')
        ->not->toContain('qs-icard-linked')
        ->and(substr_count($html, 'qs-icard-btn'))->toBe(2);
});

it('builds image cards from child pages when the page is viewed, ordered and limited', function () {
    $user = \App\Models\User::factory()->create();
    $media = \App\Models\Media::query()->createQuietly([
        'disk' => 'uploads', 'path' => '2026/11/web.jpg', 'filename' => 'web.jpg', 'original_name' => 'web.jpg', 'mime' => 'image/jpeg', 'size' => 1,
        'uploaded_by' => $user->id, 'width' => 1200, 'height' => 800, 'variants' => ['medium' => ['path' => '2026/11/web-768x512.jpg', 'width' => 768, 'height' => 512]],
    ]);
    $parent = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'services', 'title' => 'خدماتنا', 'locale' => 'ar']);
    $child = fn (array $a) => Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'parent_id' => $parent->id, 'locale' => 'ar'] + $a);
    $child(['slug' => 'hosting', 'title' => 'الاستضافة', 'menu_order' => 2, 'excerpt' => 'خوادم سريعة']);
    $child(['slug' => 'web', 'title' => 'المواقع', 'menu_order' => 1, 'excerpt' => 'تصميم مواقع', 'featured_media_id' => $media->id]);
    $child(['slug' => 'apps', 'title' => 'التطبيقات', 'menu_order' => 3]);
    Post::factory()->create(['type' => Post::TYPE_PAGE, 'parent_id' => $parent->id, 'locale' => 'ar', 'title' => 'مسودة', 'status' => Post::DRAFT]);

    $saved = landing([['image-cards', ['source' => 'children', 'parent_id' => $parent->id, 'limit' => 2, 'heading' => 'كل الخدمات']]]);

    // Saved as a placeholder, so pages added later show up without re-saving.
    expect($saved->content_html)->toContain(ImageCardsBlock::PLACEHOLDER)->not->toContain('الاستضافة');

    $child(['slug' => 'seo', 'title' => 'تحسين الظهور', 'menu_order' => 0]);

    $html = $this->get('/landing')->assertOk()->getContent();
    $content = \Illuminate\Support\Str::after($html, '</head>');

    expect($content)->toContain('كل الخدمات')
        ->toContain('تحسين الظهور')
        ->toContain('المواقع')
        ->not->toContain('الاستضافة')
        ->not->toContain('مسودة')
        ->not->toContain(ImageCardsBlock::PLACEHOLDER)
        ->toContain('href="'.url('/web').'"')
        ->toContain('2026/11/web-768x512.jpg')
        ->toContain('alt="المواقع" loading="lazy" decoding="async" width="768" height="512"')
        ->toContain('تصميم مواقع')
        ->and(strpos($content, 'تحسين الظهور'))->toBeLessThan(strpos($content, 'المواقع'));
});

it('renders nothing for a parent without children, with a hint in the editor only', function () {
    $parent = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'empty', 'title' => 'فارغة', 'locale' => 'ar']);
    $config = ['source' => 'children', 'parent_id' => $parent->id, 'heading' => 'بطاقات'];

    expect(ImageCardsBlock::expand(ImageCardsBlock::toHtml($config, [])))->toBe('')
        ->and(ImageCardsBlock::toPreviewHtml($config))->toContain(__('qalam-sections::messages.cards_empty_children'))
        ->and(ImageCardsBlock::expand(ImageCardsBlock::toHtml(['source' => 'children', 'parent_id' => 999999], [])))->toBe('');
});

it('lists only child pages in the visitor language with locale-aware links', function () {
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);

    $ar = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'khadamat', 'title' => 'خدماتنا', 'locale' => 'ar', 'translation_group' => 'svc']);
    $en = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'services', 'title' => 'Services', 'locale' => 'en', 'translation_group' => 'svc']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'tasmim', 'title' => 'تصميم', 'locale' => 'ar', 'parent_id' => $ar->id]);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'design', 'title' => 'Web design', 'locale' => 'en', 'parent_id' => $en->id]);
    // A stray Arabic page filed under the English parent stays out of the English list.
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'shared', 'title' => 'صفحة عربية', 'locale' => 'ar', 'parent_id' => $en->id]);

    $block = ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-image-cards', 'config' => ['source' => 'children', 'parent_id' => $ar->id]]]]];
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'home-en', 'title' => 'Home', 'locale' => 'en', 'content' => $block]);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'home-ar', 'title' => 'الرئيسية', 'locale' => 'ar', 'content' => $block]);

    $english = \Illuminate\Support\Str::after($this->get('/en/home-en')->assertOk()->getContent(), '</head>');
    expect($english)->toContain('Web design')->toContain('href="'.url('/en/design').'"')->not->toContain('تصميم')->not->toContain('صفحة عربية');

    $arabic = \Illuminate\Support\Str::after($this->get('/home-ar')->assertOk()->getContent(), '</head>');
    expect($arabic)->toContain('تصميم')->toContain('href="'.url('/tasmim').'"')->not->toContain('Web design');
});

it('keeps style elements out of the content and puts the stylesheet in the head once', function () {
    landing([
        ['features', ['items' => [['title' => 'سريع']]]],
        ['image-cards', ['items' => [['title' => 'بطاقة', 'url' => '/a']]]],
    ]);

    $html = $this->get('/landing')->assertOk()->getContent();
    $head = \Illuminate\Support\Str::between($html, '<head>', '</head>');
    $body = \Illuminate\Support\Str::after($html, '</head>');

    expect($head)->toContain('<style id="qalam-sections-css">')->toContain('.qs-icard')
        ->and($body)->not->toContain('qalam-sections-css')->toContain('data-qalam-section="image-cards"')
        ->and(substr_count($html, 'id="qalam-sections-css"'))->toBe(1);

    $page = \App\Themes\ViewData::post(Post::query()->where('slug', 'landing')->firstOrFail());
    expect($page['content'])->not->toContain('<style')->toContain('qs-icards');
});

it('styles image cards from theme variables without underlined links', function () {
    $css = Section::styles();

    expect($css)->toContain('--qs-accent:var(--q-primary,var(--color-primary,var(--accent,#0f3d3e)))')
        ->toContain('.qs-icard{')
        ->toContain('.qs .qs-icard a,.qs .qs-icard a:hover,.qs .qs-icard a:focus,.qs .qs-icard a:active{text-decoration:none}')
        ->toContain('object-fit:cover')
        ->toContain('aspect-ratio:4/3')
        ->toContain('inset-inline-start:.75rem')
        ->toContain('.qs-icard-linked:focus-within')
        ->toContain('@media (min-width:600px){.qs .qs-icards{grid-template-columns:repeat(2,minmax(0,1fr))}}')
        ->toContain('@media (min-width:1024px)')
        ->toContain('prefers-reduced-motion');
});

it('puts the anchor id on image cards from either source', function () {
    expect(ImageCardsBlock::toHtml(['anchor' => 'Our Work', 'items' => [['title' => 'x']]], []))->toContain('id="our-work"');

    $parent = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'أب', 'locale' => 'ar']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'title' => 'ابن', 'locale' => 'ar', 'parent_id' => $parent->id]);

    expect(ImageCardsBlock::expand(ImageCardsBlock::toHtml(['source' => 'children', 'parent_id' => $parent->id, 'anchor' => 'services'], [])))
        ->toContain('id="services"')->toContain('ابن');
});

it('keeps layout controls on image cards built from child pages', function () {
    $parent = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'slug' => 'services', 'title' => 'خدماتنا', 'locale' => 'ar']);
    Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'parent_id' => $parent->id, 'locale' => 'ar', 'slug' => 'web', 'title' => 'المواقع']);

    landing([['image-cards', ['source' => 'children', 'parent_id' => $parent->id, 'hide_mobile' => true, 'css_class' => 'promo-cards']]]);

    $content = \Illuminate\Support\Str::after($this->get('/landing')->assertOk()->getContent(), '</head>');

    expect($content)->toContain('المواقع')->toContain('qdr-hide-mobile')->toContain('promo-cards');
});
