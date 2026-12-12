<?php

use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QalamSections\Blocks\AccordionBlock;
use QalamSections\Blocks\BeforeAfterBlock;
use QalamSections\Blocks\ComparisonBlock;
use QalamSections\Blocks\HeadingBlock;
use QalamSections\Blocks\LatestPostsBlock;
use QalamSections\Blocks\NoticeBlock;
use QalamSections\Blocks\PriceListBlock;
use QalamSections\Blocks\ProgressBlock;
use QalamSections\Blocks\SocialBlock;
use QalamSections\Blocks\TeamBlock;
use QalamSections\Blocks\TestimonialsBlock;
use QalamSections\Blocks\TimelineBlock;
use QalamSections\Icons;
use QalamSections\Plugin;
use QalamSections\Section;
use QalamSections\Visual\Blocks;
use QalamSections\Visual\Document;
use QalamSections\Visual\VisualEditor;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

const WIDGETS_T_BLOCKS = [
    'heading' => HeadingBlock::class,
    'accordion' => AccordionBlock::class,
    'team' => TeamBlock::class,
    'testimonials' => TestimonialsBlock::class,
    'progress' => ProgressBlock::class,
    'timeline' => TimelineBlock::class,
    'price-list' => PriceListBlock::class,
    'comparison' => ComparisonBlock::class,
    'latest-posts' => LatestPostsBlock::class,
    'before-after' => BeforeAfterBlock::class,
    'notice' => NoticeBlock::class,
    'social' => SocialBlock::class,
];

const WIDGETS_T_SCRIPT = '<script>alert(1)</script>';

const WIDGETS_T_ESCAPED = '&lt;script&gt;alert(1)&lt;/script&gt;';

const WIDGETS_T_JS = 'javascript:alert(1)';

function widgetsTPage(array $nodes, string $locale = 'ar'): Post
{
    return Post::factory()->page()->published()->create([
        'slug' => 'widgets-'.uniqid(),
        'title' => 'Widgets',
        'locale' => $locale,
        'content' => ['type' => 'doc', 'content' => array_values($nodes)],
    ]);
}

function widgetsTPost(array $attributes = []): Post
{
    return Post::factory()->published()->create($attributes);
}

function widgetsTHtml(string $name, array $config): string
{
    $block = WIDGETS_T_BLOCKS[$name];
    $html = $block::toHtml($config, []);

    return Section::localize(method_exists($block, 'expand') ? $block::expand($html) : $html);
}

function widgetsTMutate(array $config, Closure $leaf): array
{
    return array_map(fn ($value) => is_array($value) ? widgetsTMutate($value, $leaf) : (is_string($value) ? $leaf($value) : $value), $config);
}

function widgetsTImages(): void
{
    Storage::disk('uploads')->put('sections/2026/12/before.jpg', 'x');
    Storage::disk('uploads')->put('sections/2026/12/after.jpg', 'x');
}

function widgetsTSamples(string $locale): array
{
    $w = fn (string $ar, string $en) => $locale === 'ar' ? $ar : $en;

    return [
        'heading' => [
            ['eyebrow' => $w('تمهيد', 'Eyebrow'), 'heading' => $w('عنوان مستقل', 'Standalone heading'), 'text' => $w('نص تحت العنوان', 'Text under the heading'), 'level' => 'h3', 'align' => 'start', 'divider' => true],
            $w('عنوان مستقل', 'Standalone heading'),
        ],
        'accordion' => [
            ['heading' => $w('أسئلة', 'Questions'), 'first_open' => true, 'single' => true, 'items' => [
                ['title' => $w('السؤال الأول', 'First question'), 'body' => $w('الجواب الأول', 'First answer')],
                ['title' => $w('السؤال الثاني', 'Second question'), 'body' => $w('الجواب الثاني', 'Second answer')],
            ]],
            $w('الجواب الثاني', 'Second answer'),
        ],
        'team' => [
            ['heading' => $w('فريقنا', 'Our team'), 'columns' => 3, 'members' => [
                ['name' => $w('سارة العتيبي', 'Sarah Otaibi'), 'role' => $w('المديرة', 'Director'), 'bio' => $w('نبذة قصيرة', 'A short bio'), 'website' => 'https://example.com/sarah', 'email' => 'sarah@example.com'],
            ]],
            $w('سارة العتيبي', 'Sarah Otaibi'),
        ],
        'testimonials' => [
            ['layout' => 'slider', 'columns' => 3, 'items' => [
                ['quote' => $w('خدمة ممتازة فعلاً', 'Truly excellent service'), 'name' => $w('خالد', 'Khalid'), 'role' => $w('عميل', 'Customer'), 'stars' => '5'],
                ['quote' => $w('تجربة رائعة', 'A great experience'), 'name' => $w('نورة', 'Noura')],
            ]],
            $w('خدمة ممتازة فعلاً', 'Truly excellent service'),
        ],
        'progress' => [
            ['items' => [['label' => $w('التصميم', 'Design work'), 'percent' => 72]]],
            $w('التصميم', 'Design work'),
        ],
        'timeline' => [
            ['items' => [
                ['date' => '2020', 'title' => $w('التأسيس', 'Founded'), 'text' => $w('بداية الطريق', 'Where it began')],
                ['date' => '2024', 'title' => $w('التوسع', 'Expansion')],
            ]],
            $w('بداية الطريق', 'Where it began'),
        ],
        'price-list' => [
            ['columns' => 2, 'groups' => [
                ['title' => $w('المشروبات الساخنة', 'Hot drinks'), 'items' => [['name' => $w('قهوة عربية', 'Arabic coffee'), 'description' => $w('مع التمر', 'Served with dates'), 'price' => '12 SAR']]],
            ]],
            $w('قهوة عربية', 'Arabic coffee'),
        ],
        'comparison' => [
            ['feature_label' => $w('الميزة', 'Feature'), 'highlight' => '2', 'columns' => [['title' => $w('الأساسية', 'Basic')], ['title' => $w('المتقدمة', 'Advanced')]], 'rows' => [
                ['label' => $w('الدعم الفني', 'Technical support'), 'c1_type' => 'no', 'c2_type' => 'yes'],
                ['label' => $w('المستخدمون', 'Users'), 'c1_type' => 'text', 'c1' => '1', 'c2_type' => 'text', 'c2' => $w('بلا حد', 'No limit')],
            ]],
            $w('الدعم الفني', 'Technical support'),
        ],
        'latest-posts' => [
            ['heading' => $w('جديد المدونة', 'From the blog'), 'count' => 3, 'layout' => 'grid', 'columns' => 3, 'show_image' => true, 'show_date' => true, 'show_excerpt' => true],
            $w('مقال الودجات', 'Widgets article'),
        ],
        'before-after' => [
            ['before' => 'sections/2026/12/before.jpg', 'after' => 'sections/2026/12/after.jpg', 'start' => 40],
            'sections/2026/12/after.jpg',
        ],
        'notice' => [
            ['type' => 'warning', 'title' => $w('انتبه', 'Heads up'), 'text' => $w('تنبيه مهم للزوار', 'An important notice'), 'icon' => true, 'dismissible' => true],
            $w('تنبيه مهم للزوار', 'An important notice'),
        ],
        'social' => [
            ['align' => 'center', 'new_tab' => true, 'links' => [['network' => 'x', 'value' => 'https://x.com/qalam'], ['network' => 'email', 'value' => 'hello@example.com']]],
            'https://x.com/qalam',
        ],
    ];
}

dataset('widgetsTLocales', ['ar', 'en']);

it('lists the twelve new blocks in the normal editor and in the visual editor, named in both languages', function () {
    $ids = collect(app(PluginManager::class)->editorBlocks())->map(fn ($block) => $block::getId());

    foreach (WIDGETS_T_BLOCKS as $name => $block) {
        expect(Plugin::BLOCKS)->toContain($block)
            ->and($block::getId())->toBe('qalam-section-'.$name)
            ->and($ids)->toContain($block::getId())
            ->and(Blocks::addable())->toHaveKey($block::getId())
            ->and(Blocks::hideable($block::getId()))->toBeTrue();

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            expect($block::getLabel())->not->toContain('qalam-sections::');
        }
    }

    expect(count(WIDGETS_T_BLOCKS))->toBe(12);
});

it('renders every new block on a page', function (string $locale) {
    widgetsTImages();
    widgetsTPost(['title' => $locale === 'ar' ? 'مقال الودجات' : 'Widgets article', 'locale' => $locale]);
    $samples = widgetsTSamples($locale);
    $page = widgetsTPage(array_map(fn (string $name) => Document::block('qalam-section-'.$name, $samples[$name][0]), array_keys($samples)), $locale);

    $html = $this->get('/'.$page->slug)->assertOk()->getContent();
    $body = Str::after($html, '</head>');

    foreach ($samples as $name => [$config, $see]) {
        expect($body)->toContain('data-qalam-section="'.$name.'"')->toContain(e($see));
    }

    expect($body)->not->toContain(LatestPostsBlock::PLACEHOLDER)
        ->and(substr_count($html, 'id="qalam-sections-css"'))->toBe(1)
        ->and(substr_count($html, 'id="qalam-sections-js"'))->toBe(1)
        ->and($body)->toContain(__('qalam-sections::messages.notice_warning', [], $locale))
        ->toContain('aria-label="'.__('qalam-sections::messages.networks.email', [], $locale).'"')
        ->toContain(__('qalam-sections::messages.ba_before', [], $locale))
        ->toContain(__('qalam-sections::messages.comparison_yes', [], $locale));
})->with('widgetsTLocales');

it('applies the shared wrapper options to every new block', function () {
    widgetsTImages();
    widgetsTPost(['title' => 'مقال الودجات']);
    $shared = ['anchor' => 'My Block', 'background' => '#112233', 'tone' => 'light', 'full_width' => true, 'spacing_top' => 'lg', 'spacing_bottom' => 'none', 'hide_mobile' => true, 'css_class' => 'promo big', 'heading_size' => 'lg', 'shadow' => 'md', 'animation' => 'up', 'animation_delay' => '300'];

    foreach (widgetsTSamples('ar') as $name => [$config]) {
        $html = widgetsTHtml($name, $config + $shared);

        expect($html)->toContain('id="my-block"')
            ->toContain('qs qs-'.$name.' ')
            ->toContain('--qs-bg:#112233')
            ->toContain('qs-light')
            ->toContain('qs-full')
            ->toContain('qs-top-lg')
            ->toContain('qs-bottom-none')
            ->toContain('qdr-hide-mobile')
            ->toContain('promo big')
            ->toContain('qs-hs-lg')
            ->toContain('qs-sh-md')
            ->toContain('qs-anim-up')
            ->toContain('qs-d-300')
            ->toContain('data-qs-anim');
    }
});

it('escapes hostile text and drops javascript links in every new block', function () {
    widgetsTImages();
    widgetsTPost(['title' => WIDGETS_T_SCRIPT, 'excerpt' => WIDGETS_T_SCRIPT]);
    $x = WIDGETS_T_SCRIPT;
    $j = WIDGETS_T_JS;

    $configs = [
        'heading' => ['eyebrow' => $x, 'heading' => $x, 'text' => $x, 'level' => 'h1 onclick=x', 'align' => '"><u>'],
        'accordion' => ['heading' => $x, 'intro' => $x, 'single' => true, 'items' => [['title' => $x, 'body' => $x], ['title' => $x, 'body' => $x]]],
        'team' => ['heading' => $x, 'columns' => '"><u>', 'members' => [['name' => $x, 'role' => $x, 'bio' => $x, 'website' => $j, 'x' => $j, 'linkedin' => '//evil.example/a', 'email' => 'a@b.co"><script>']]],
        'testimonials' => ['heading' => $x, 'layout' => 'slider', 'items' => [['quote' => $x, 'name' => $x, 'role' => $x, 'stars' => '5"><script>'], ['quote' => $x, 'name' => $x]]],
        'progress' => ['heading' => $x, 'items' => [['label' => $x, 'percent' => '50"><script>']]],
        'timeline' => ['heading' => $x, 'items' => [['date' => $x, 'title' => $x, 'text' => $x], ['date' => $x, 'title' => $x]]],
        'price-list' => ['heading' => $x, 'columns' => '"><u>', 'groups' => [['title' => $x, 'items' => [['name' => $x, 'description' => $x, 'price' => $x]]]]],
        'comparison' => ['heading' => $x, 'feature_label' => $x, 'highlight' => '2"><u>', 'columns' => [['title' => $x], ['title' => $x]], 'rows' => [['label' => $x, 'c1' => $x, 'c2' => $x]]],
        'latest-posts' => ['heading' => $x, 'intro' => $x, 'layout' => '"><u>', 'button_label' => $x, 'button_url' => $j],
        'before-after' => ['heading' => $x, 'before' => 'sections/2026/12/before.jpg', 'after' => 'sections/2026/12/after.jpg', 'before_label' => $x, 'after_label' => $x, 'start' => '50"><script>'],
        'notice' => ['type' => '"><script>', 'title' => $x, 'text' => $x, 'dismissible' => true],
        'social' => ['heading' => $x, 'align' => '"><u>', 'links' => [['network' => 'x', 'value' => $j], ['network' => 'instagram', 'value' => 'https://instagram.com/a"><script>'], ['network' => '<script>', 'value' => 'https://example.com'], ['network' => 'email', 'value' => 'a@example.com']]],
    ];

    expect(array_keys($configs))->toBe(array_keys(WIDGETS_T_BLOCKS));

    foreach ($configs as $name => $config) {
        $html = widgetsTHtml($name, $config);

        expect($html)->toContain('data-qalam-section="'.$name.'"')
            ->toContain(WIDGETS_T_ESCAPED)
            ->not->toContain('<script')
            ->not->toContain('javascript:')
            ->not->toContain('"><u>')
            ->not->toContain('evil.example')
            ->not->toContain('onclick');
    }

    $page = widgetsTPage(array_map(fn (string $name) => Document::block('qalam-section-'.$name, $configs[$name]), array_keys($configs)));
    $body = Str::after($this->get('/'.$page->slug)->assertOk()->getContent(), '</head>');

    expect($body)->toContain(WIDGETS_T_ESCAPED)->not->toContain(WIDGETS_T_SCRIPT)->not->toContain('javascript:');
});

it('builds an accordion from native details that works without JavaScript', function () {
    $items = [['title' => 'س١', 'body' => "سطر\nثانٍ\n\nفقرة"], ['title' => 'س٢', 'body' => 'ج٢'], ['title' => ' ', 'body' => 'بلا عنوان']];
    $html = AccordionBlock::toHtml(['items' => $items], []);

    expect($html)->toContain('<summary>س١</summary>')
        ->toContain('<p>سطر<br>ثانٍ</p><p>فقرة</p>')
        ->not->toContain('بلا عنوان')
        ->not->toContain('data-qs-acc')
        ->not->toContain(' name="')
        ->and(substr_count($html, '<details'))->toBe(2)
        ->and(substr_count($html, ' open '))->toBe(1)
        ->and(strpos($html, ' open '))->toBeLessThan(strpos($html, 'س٢'));

    $single = AccordionBlock::toHtml(['items' => $items, 'single' => true, 'first_open' => false], []);
    preg_match_all('/<details class="qs-acc-item" name="(qs-acc-[a-f0-9]{8}(?:-\d+)?)"/', $single, $m);

    expect($single)->toContain('data-qs-acc')->not->toContain(' open ')
        ->and($m[1])->toHaveCount(2)
        ->and($m[1][0])->toBe($m[1][1]);

    preg_match('/name="(qs-acc-[^"]+)"/', AccordionBlock::toHtml(['items' => $items, 'single' => true], []), $again);
    expect($again[1])->not->toBe($m[1][0]);

    $many = AccordionBlock::toHtml(['items' => array_map(fn ($i) => ['title' => 'T'.$i, 'body' => 'B'], range(1, 25))], []);

    expect(substr_count($many, '<details'))->toBe(AccordionBlock::MAX_ITEMS)
        ->and($many)->not->toContain('T21')
        ->and(trim(AccordionBlock::toHtml([], [])))->toBe('')
        ->and(trim(AccordionBlock::toHtml(['heading' => 'x', 'items' => [['body' => 'x']]], [])))->toBe('');
});

it('shows team members with initials when there is no photo and only safe links', function () {
    $html = widgetsTHtml('team', ['columns' => 4, 'members' => [
        ['name' => 'سارة العتيبي', 'role' => 'المديرة', 'bio' => "سطر\nثانٍ", 'website' => 'https://example.com/s', 'x' => 'https://x.com/s', 'linkedin' => 'ftp://example.com', 'email' => 'sarah@example.com'],
        ['name' => 'Omar Zahrani', 'photo' => 'sections/2026/12/omar.jpg', 'website' => '/relative', 'email' => 'not an email'],
        ['name' => '', 'role' => 'بلا اسم'],
    ]]);

    expect($html)->toContain('class="qs-team qs-team-4" role="list"')
        ->toContain('aria-hidden="true">سا</span>')
        ->toContain('<img src="'.e(Storage::disk('uploads')->url('sections/2026/12/omar.jpg')).'" alt="Omar Zahrani"')
        ->toContain('<p class="qs-member-bio">سطر<br>ثانٍ</p>')
        ->toContain('href="https://example.com/s" aria-label="'.__('qalam-sections::messages.networks.website').': سارة العتيبي"')
        ->toContain('href="https://x.com/s"')
        ->toContain('href="mailto:sarah@example.com"')
        ->toContain(Icons::SOCIAL['x'])
        ->not->toContain('ftp://')
        ->not->toContain('/relative')
        ->not->toContain('not an email')
        ->not->toContain('بلا اسم')
        ->and(substr_count($html, '<article'))->toBe(2)
        ->and(substr_count($html, 'target="_blank" rel="noopener noreferrer"'))->toBe(2)
        ->and(substr_count($html, 'class="qs-links"'))->toBe(1);

    expect(Section::initials('  خالد   بن   سعد  '))->toBe('خب')
        ->and(Section::initials('omar'))->toBe('O')
        ->and(Section::initials(''))->toBe('')
        ->and(substr_count(TeamBlock::toHtml(['members' => array_fill(0, 20, ['name' => 'x'])], []), '<article'))->toBe(TeamBlock::MAX_MEMBERS)
        ->and(TeamBlock::toHtml(['columns' => 9, 'members' => [['name' => 'x']]], []))->toContain('qs-team-3')
        ->and(trim(TeamBlock::toHtml(['heading' => 'x'], [])))->toBe('');
});

it('renders testimonials as a grid or a scroll-snap slider with optional stars', function () {
    app(Settings::class)->setMany(['datetime.numerals' => 'western']);
    $items = [
        ['quote' => "رائع\nجداً", 'name' => 'خالد', 'role' => 'عميل', 'stars' => 4],
        ['quote' => 'جيد', 'name' => 'نورة', 'stars' => 9],
        ['quote' => 'بلا اسم', 'name' => ''],
        ['quote' => '', 'name' => 'بلا نص'],
    ];
    $grid = widgetsTHtml('testimonials', ['columns' => 2, 'items' => $items]);

    expect($grid)->toContain('class="qs-tst qs-tst-2" role="list"')
        ->toContain('<blockquote><p>رائع<br>جداً</p></blockquote>')
        ->toContain('role="img" aria-label="'.__('qalam-sections::messages.stars_label', ['stars' => '4', 'max' => '5']).'"')
        ->not->toContain('data-qs-slider')
        ->not->toContain('qs-tst-nav')
        ->not->toContain('بلا اسم')
        ->not->toContain('بلا نص')
        ->and(substr_count($grid, '<figure'))->toBe(2)
        ->and(substr_count($grid, 'class="qs-stars"'))->toBe(1)
        ->and(substr_count($grid, 'qs-star-on'))->toBe(4);

    $slider = widgetsTHtml('testimonials', ['layout' => 'slider', 'items' => $items]);

    expect($slider)->toContain('qs-tst-slider')
        ->toContain('data-qs-slider')
        ->toContain('<div class="qs-tst-nav" hidden>')
        ->toContain('data-qs-prev aria-label="'.__('qalam-sections::messages.slider_previous').'"')
        ->toContain('tabindex="0" aria-label="'.__('qalam-sections::messages.testimonials').'"');

    app(Settings::class)->setMany(['datetime.numerals' => 'arabic']);

    expect(widgetsTHtml('testimonials', ['items' => $items]))->toContain(__('qalam-sections::messages.stars_label', ['stars' => '٤', 'max' => '٥']))
        ->and(TestimonialsBlock::toHtml(['layout' => 'slider', 'items' => [$items[0]]], []))->not->toContain('qs-tst-nav')
        ->and(substr_count(TestimonialsBlock::toHtml(['items' => array_fill(0, 20, ['quote' => 'q', 'name' => 'n'])], []), '<figure'))->toBe(TestimonialsBlock::MAX_ITEMS)
        ->and(trim(TestimonialsBlock::toHtml([], [])))->toBe('');
});

it('draws progress bars clamped to 0-100 in the site numerals', function () {
    app(Settings::class)->setMany(['datetime.numerals' => 'western']);
    $items = [['label' => 'التصميم', 'percent' => 72], ['label' => 'أكثر', 'percent' => 250], ['label' => 'أقل', 'percent' => -5], ['label' => 'نص', 'percent' => 'abc'], ['label' => '', 'percent' => 10]];
    $html = ProgressBlock::toHtml(['items' => $items], []);

    expect($html)->toContain('role="progressbar" aria-label="التصميم" aria-valuemin="0" aria-valuemax="100" aria-valuenow="72" aria-valuetext="72%"')
        ->toContain('style="--qs-p:72%"')
        ->toContain('<b aria-hidden="true">72%</b>')
        ->toContain('aria-valuenow="100"')
        ->toContain('aria-valuenow="0"')
        ->not->toContain('250')
        ->not->toContain('abc')
        ->and(substr_count($html, 'role="progressbar"'))->toBe(4);

    app(Settings::class)->setMany(['datetime.numerals' => 'arabic']);
    $arabic = ProgressBlock::toHtml(['items' => $items], []);

    expect($arabic)->toContain('<b aria-hidden="true">٧٢٪</b>')
        ->toContain('aria-valuenow="72" aria-valuetext="٧٢٪"')
        ->toContain('style="--qs-p:72%"')
        ->and(substr_count(ProgressBlock::toHtml(['items' => array_fill(0, 15, ['label' => 'x', 'percent' => 5])], []), 'role="progressbar"'))->toBe(ProgressBlock::MAX_ITEMS)
        ->and(trim(ProgressBlock::toHtml([], [])))->toBe('');
});

it('lists timeline entries in order, at most twenty', function () {
    $html = TimelineBlock::toHtml(['heading' => 'مسيرتنا', 'items' => [
        ['date' => '2019', 'title' => 'البداية', 'text' => "سطر\nثانٍ"],
        ['date' => '', 'title' => 'بلا تاريخ'],
        ['date' => '2021', 'title' => ''],
    ]], []);

    expect($html)->toContain('<ol class="qs-tl" role="list">')
        ->toContain('<span class="qs-tl-date">2019</span>')
        ->toContain('<h3>البداية</h3>')
        ->toContain('<p>سطر<br>ثانٍ</p>')
        ->not->toContain('2021')
        ->and(substr_count($html, '<li>'))->toBe(2)
        ->and(substr_count($html, 'qs-tl-date'))->toBe(1)
        ->and(strpos($html, 'البداية'))->toBeLessThan(strpos($html, 'بلا تاريخ'))
        ->and(substr_count(TimelineBlock::toHtml(['items' => array_fill(0, 30, ['title' => 'x'])], []), '<li>'))->toBe(TimelineBlock::MAX_ITEMS)
        ->and(trim(TimelineBlock::toHtml([], [])))->toBe('');
});

it('groups a price list and keeps prices as text', function () {
    $html = PriceListBlock::toHtml(['columns' => 1, 'groups' => [
        ['title' => 'المشروبات', 'items' => [['name' => 'قهوة', 'description' => 'مع التمر', 'price' => '12 ر.س'], ['name' => 'شاي'], ['name' => '', 'price' => '99']]],
        ['title' => 'فارغة', 'items' => []],
        ['items' => [['name' => 'بلا مجموعة', 'price' => 'مجاناً']]],
    ]], []);

    expect($html)->toContain('class="qs-pl qs-pl-1"')
        ->toContain('<h3>المشروبات</h3>')
        ->toContain('<span class="qs-pl-name">قهوة</span>')
        ->toContain('<span class="qs-pl-price">12 ر.س</span>')
        ->toContain('<p class="qs-pl-desc">مع التمر</p>')
        ->toContain('مجاناً')
        ->not->toContain('فارغة')
        ->not->toContain('99')
        ->and(substr_count($html, 'class="qs-pl-group"'))->toBe(2)
        ->and(substr_count($html, '<li>'))->toBe(3)
        ->and(substr_count($html, 'class="qs-pl-price"'))->toBe(2);

    $big = PriceListBlock::groups(['groups' => array_fill(0, 12, ['title' => 'g', 'items' => array_fill(0, 40, ['name' => 'n'])])]);

    expect($big)->toHaveCount(PriceListBlock::MAX_GROUPS)
        ->and($big[0]['items'])->toHaveCount(PriceListBlock::MAX_ITEMS)
        ->and(PriceListBlock::toHtml(['columns' => 7, 'groups' => [['items' => [['name' => 'n']]]]], []))->toContain('qs-pl-2')
        ->and(trim(PriceListBlock::toHtml(['groups' => [['title' => 'x']]], [])))->toBe('');
});

it('builds a comparison table with header scopes, yes and no cells and a highlighted column', function () {
    $html = widgetsTHtml('comparison', [
        'heading' => 'قارن',
        'feature_label' => 'الميزة',
        'highlight' => 2,
        'columns' => [['title' => 'أساسية'], ['title' => 'متقدمة'], ['title' => 'شاملة']],
        'rows' => [
            ['label' => 'الدعم', 'c1_type' => 'no', 'c2_type' => 'yes', 'c3_type' => 'yes', 'c4_type' => 'text', 'c4' => 'خارج الأعمدة'],
            ['label' => 'المستخدمون', 'c1' => '1', 'c2' => 'حتى 10'],
            ['label' => '', 'c1' => 'صف بلا عنوان'],
        ],
    ]);

    expect($html)->toContain('<div class="qs-cmp-scroll" role="region" aria-label="قارن" tabindex="0">')
        ->toContain('<th scope="col">الميزة</th>')
        ->toContain('<th scope="col" class="qs-cmp-hl">متقدمة</th>')
        ->toContain('<th scope="row">الدعم</th>')
        ->toContain('<span class="qs-cmp-yes" role="img" aria-label="'.__('qalam-sections::messages.comparison_yes').'">')
        ->toContain('<span class="qs-cmp-no" role="img" aria-label="'.__('qalam-sections::messages.comparison_no').'">')
        ->toContain('حتى 10')
        ->not->toContain('خارج الأعمدة')
        ->not->toContain('صف بلا عنوان')
        ->and(substr_count($html, 'scope="col"'))->toBe(4)
        ->and(substr_count($html, 'scope="row"'))->toBe(2)
        ->and(substr_count($html, 'class="qs-cmp-yes"'))->toBe(2)
        ->and(substr_count($html, 'class="qs-cmp-no"'))->toBe(1)
        ->and(substr_count($html, 'qs-cmp-hl'))->toBe(3)
        ->and(substr_count($html, '<td'))->toBe(6);

    $wide = ComparisonBlock::table(['columns' => array_map(fn ($i) => ['title' => 'C'.$i], range(1, 8)), 'rows' => array_fill(0, 30, ['label' => 'r']), 'highlight' => 7]);

    expect($wide['columns'])->toHaveCount(ComparisonBlock::MAX_COLUMNS)
        ->and($wide['rows'])->toHaveCount(ComparisonBlock::MAX_ROWS)
        ->and($wide['highlight'])->toBeNull()
        ->and(ComparisonBlock::cell('', 'no')['type'])->toBe('no')
        ->and(ComparisonBlock::cell('')['type'])->toBe('empty')
        ->and(ComparisonBlock::cell('نعم، مجاناً'))->toBe(['type' => 'text', 'text' => 'نعم، مجاناً'])
        ->and(ComparisonBlock::table(['columns' => [['title' => 'واحد']], 'rows' => [['label' => 'r']]]))->toBeNull()
        ->and(ComparisonBlock::table(['columns' => [['title' => 'a'], ['title' => 'b']], 'rows' => []]))->toBeNull()
        ->and(trim(ComparisonBlock::toHtml(['heading' => 'x', 'columns' => [['title' => 'a']]], [])))->toBe('')
        ->and(widgetsTHtml('comparison', ['columns' => [['title' => 'a'], ['title' => 'b']], 'rows' => [['label' => 'r']]]))
        ->toContain('role="region" aria-label="'.__('qalam-sections::messages.comparison_caption').'"')
        ->toContain('<td></td>')
        ->not->toContain('__qs:');
});

it('lists only published posts of the current language, as the blog does', function () {
    $category = Category::query()->create(['name' => 'أخبار', 'slug' => 'news', 'locale' => 'ar']);
    $media = Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/cover.jpg', 'filename' => 'cover.jpg', 'original_name' => 'cover.jpg', 'mime' => 'image/jpeg', 'size' => 5, 'width' => 800, 'height' => 600]);

    widgetsTPost(['title' => 'منشور قديم', 'published_at' => now()->subDays(5), 'excerpt' => 'مقتطف قديم']);
    $news = widgetsTPost(['title' => 'منشور حديث', 'published_at' => now()->subDay(), 'featured_media_id' => $media->id]);
    $news->categories()->attach($category->id);
    Post::factory()->create(['title' => 'مسودة سرية']);
    Post::factory()->create(['title' => 'مقال مستقبلي', 'status' => Post::PUBLISHED, 'published_at' => now()->addDay()]);
    Post::factory()->create(['title' => 'مقال مجدول', 'status' => Post::SCHEDULED, 'published_at' => now()->addDay()]);
    Post::factory()->create(['title' => 'مقال خاص', 'status' => Post::PRIVATE, 'published_at' => now()->subDay()]);
    widgetsTPost(['title' => 'English only post', 'locale' => 'en']);
    Post::factory()->page()->published()->create(['title' => 'صفحة عادية', 'slug' => 'plain-page']);
    widgetsTPost(['title' => 'مقال محذوف'])->delete();
    widgetsTPost(['title' => 'مقال غير مفهرس', 'noindex' => true]);

    app()->setLocale('ar');

    expect(array_column(LatestPostsBlock::items(['count' => 12]), 'title'))->toBe(['منشور حديث', 'منشور قديم'])
        ->and(array_column(LatestPostsBlock::items(['count' => 1]), 'title'))->toBe(['منشور حديث'])
        ->and(array_column(LatestPostsBlock::items(['category' => $category->id]), 'title'))->toBe(['منشور حديث'])
        ->and(LatestPostsBlock::items(['category' => 999999]))->toBe([])
        ->and(LatestPostsBlock::count(['count' => 500]))->toBe(LatestPostsBlock::MAX_POSTS)
        ->and(LatestPostsBlock::count(['count' => 0]))->toBe(1)
        ->and(LatestPostsBlock::count([]))->toBe(3);

    $page = widgetsTPage([Document::block('qalam-section-latest-posts', ['heading' => 'جديدنا', 'count' => 6, 'button_label' => 'كل المقالات', 'button_url' => '/blog'])]);

    expect($page->content_html)->toContain(LatestPostsBlock::PLACEHOLDER)->not->toContain('منشور حديث');

    $section = LatestPostsBlock::expand($page->content_html);

    expect($section)->toContain('data-qalam-section="latest-posts"')
        ->toContain('جديدنا')
        ->toContain('منشور حديث')
        ->toContain('منشور قديم')
        ->toContain('مقتطف قديم')
        ->toContain('<time class="qs-post-date" datetime="'.now()->subDay()->toDateString().'">')
        ->toContain('href="'.e(App\Themes\ViewData::postUrl($news)).'"')
        ->toContain('2026/12/cover.jpg')
        ->toContain('width="800" height="600"')
        ->toContain('<a class="qs-btn qs-btn-ghost" href="/blog">كل المقالات</a>')
        ->not->toContain('مسودة سرية')
        ->not->toContain('مقال مستقبلي')
        ->not->toContain('مقال مجدول')
        ->not->toContain('مقال خاص')
        ->not->toContain('English only post')
        ->not->toContain('صفحة عادية')
        ->not->toContain('مقال محذوف')
        ->not->toContain('مقال غير مفهرس')
        ->and(substr_count($section, '<article'))->toBe(2);

    $this->get('/'.$page->slug)->assertOk()->assertSee('منشور حديث')->assertSee('منشور قديم')->assertDontSee(LatestPostsBlock::PLACEHOLDER, false);

    $list = LatestPostsBlock::posts(['layout' => 'list', 'show_image' => false, 'show_date' => false, 'show_excerpt' => false]);

    expect($list)->toContain('qs-posts-list')
        ->not->toContain('qs-icard-media')
        ->not->toContain('<time')
        ->not->toContain('مقتطف قديم')
        ->not->toContain('cover.jpg');

    app()->setLocale('en');

    expect(array_column(LatestPostsBlock::items([]), 'title'))->toBe(['English only post']);
});

it('reads latest posts with the same few queries however many it shows, and shows nothing when there are none', function () {
    expect(LatestPostsBlock::posts(['heading' => 'فارغ']))->toBe('')
        ->and(LatestPostsBlock::toPreviewHtml(['heading' => 'فارغ']))->toContain(__('qalam-sections::messages.posts_empty'))->toContain('qalam-sections-css')
        ->and(LatestPostsBlock::expand('<div '.LatestPostsBlock::PLACEHOLDER.'="'.base64_encode('not json').'" hidden></div>'))->toBe('');

    foreach (range(1, 12) as $i) {
        $media = Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/p'.$i.'.jpg', 'filename' => 'p'.$i.'.jpg', 'original_name' => 'p'.$i.'.jpg', 'mime' => 'image/jpeg', 'size' => 5]);
        $post = widgetsTPost(['title' => 'مقال رقم '.$i, 'published_at' => now()->subMinutes($i), 'featured_media_id' => $media->id]);
        $post->categories()->attach(Category::query()->create(['name' => 'تصنيف '.$i, 'slug' => 'cat-'.$i, 'locale' => 'ar'])->id);
    }

    app()->setLocale('ar');
    LatestPostsBlock::posts(['count' => 1]);

    $queries = function (int $count): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $html = LatestPostsBlock::posts(['count' => $count]);
        DB::disableQueryLog();

        expect(substr_count($html, '<article'))->toBe($count);

        return count(DB::getQueryLog());
    };

    $two = $queries(2);
    $twelve = $queries(12);

    expect($twelve)->toBe($two)->and($twelve)->toBeLessThanOrEqual(3);

    $forged = '<div '.LatestPostsBlock::PLACEHOLDER.'="'.base64_encode((string) json_encode(['_items' => [['title' => 'forged', 'url' => 'javascript:alert(1)']], 'count' => 1])).'" hidden></div>';

    expect(LatestPostsBlock::expand($forged))->toContain('مقال رقم 1')->not->toContain('forged')->not->toContain('javascript:');
});

it('reads the post body only when excerpts are shown and asks once per request for the same list', function () {
    foreach (range(1, 3) as $i) {
        widgetsTPost(['title' => 'مقال '.$i, 'excerpt' => '', 'published_at' => now()->subMinutes($i)]);
    }

    app()->setLocale('ar');

    $run = function (array $config): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $html = LatestPostsBlock::posts($config);
        DB::disableQueryLog();

        return [$html, array_column(DB::getQueryLog(), 'query')];
    };

    [$with, $first] = $run(['count' => 3]);
    [$again, $second] = $run(['count' => 3, 'heading' => 'عنوان آخر', 'spacing_top' => 'lg']);
    [$without, $third] = $run(['count' => 3, 'show_excerpt' => false]);
    [, $fourth] = $run(['count' => 2]);

    $posts = fn (array $queries) => array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "posts"')));

    expect($posts($first))->toHaveCount(1)
        ->and($posts($first)[0])->toContain('content_html')->toContain('noindex')
        ->and($with)->toContain('مرحباً بالعالم')
        ->and($second)->toBe([])
        ->and($again)->toContain('عنوان آخر')->toContain('qs-top-lg')->toContain('مقال 3')
        ->and($posts($third))->toHaveCount(1)
        ->and($posts($third)[0])->not->toContain('content_html')
        ->and($without)->toContain('مقال 1')->not->toContain('مرحباً بالعالم')
        ->and($posts($fourth))->toHaveCount(1);

    $page = widgetsTPage([
        Document::block('qalam-section-latest-posts', ['count' => 3, 'heading' => 'أعلى']),
        Document::block('qalam-section-latest-posts', ['count' => 3, 'heading' => 'أسفل']),
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $html = $this->get('/'.$page->slug)->assertOk()->getContent();
    DB::disableQueryLog();

    $listing = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql) => str_contains($sql, 'from "posts"') && str_contains($sql, '"posts"."noindex"') && str_contains($sql, 'limit 3'));

    expect($listing)->toHaveCount(1)
        ->and(substr_count($html, 'data-qalam-section="latest-posts"'))->toBe(2);
});

it('survives tampered settings: arrays where text is expected, text where lists are expected and oversized values', function () {
    widgetsTImages();
    widgetsTPost(['title' => 'مقال الودجات']);
    $samples = widgetsTSamples('ar');
    $long = str_repeat('ض', 6000);
    $wrapper = ['anchor' => ['x' => ['y']], 'background' => ['#fff'], 'bg_image' => [['a' => 'b']], 'css_class' => ['x'], 'tone' => ['light'], 'spacing_top' => ['lg'], 'heading_size' => ['lg'], 'text_color' => ['#fff']];

    $variants = [
        'arrays' => fn (array $config) => widgetsTMutate($config, fn (string $value) => ['nested' => [$value]]) + $wrapper,
        'oversized' => fn (array $config) => widgetsTMutate($config, fn (string $value) => $long) + ['anchor' => $long, 'background' => $long, 'css_class' => $long],
        'scalars' => fn (array $config) => array_map(fn ($value) => is_array($value) ? 'not a list' : [$value], $config),
        'lists of text' => fn (array $config) => array_map(fn ($value) => is_array($value) ? ['text', 5, null, ['items' => 'text', 'title' => ['x']]] : $value, $config),
    ];

    foreach ($variants as $label => $variant) {
        $nodes = [];

        foreach ($samples as $name => [$config]) {
            $bad = $variant($config);
            $html = widgetsTHtml($name, $bad);

            expect($html)->toBeString()
                ->and(mb_substr_count($html, 'ض'))->toBeLessThan(40000, $label.' '.$name);

            $nodes[] = Document::block('qalam-section-'.$name, $bad);
        }

        $page = widgetsTPage($nodes);
        $this->get('/'.$page->slug)->assertOk();
    }

    $heading = HeadingBlock::toHtml(['eyebrow' => $long, 'heading' => $long, 'text' => $long], []);

    expect(mb_substr_count($heading, 'ض'))->toBe(80 + 160 + 600)
        ->and(Section::str(['a']))->toBe('')
        ->and(Section::str(null))->toBe('')
        ->and(Section::str(new stdClass))->toBe('')
        ->and(Section::str('  نص  '))->toBe('نص')
        ->and(Section::str(12))->toBe('12')
        ->and(Section::str('abcdef', 3))->toBe('abc')
        ->and(Section::path([['x']]))->toBe('')
        ->and(Section::path(['a.jpg']))->toBe('a.jpg')
        ->and(AccordionBlock::items(['items' => 'x']))->toBe([])
        ->and(TeamBlock::members(['members' => [['name' => ['x']], 'text', ['name' => 'سارة', 'role' => ['x'], 'photo' => [['x']], 'website' => ['https://example.com']]]]))
        ->toBe([['name' => 'سارة', 'role' => '', 'bio' => '', 'photo' => null, 'initials' => 'س', 'links' => []]])
        ->and(PriceListBlock::groups(['groups' => ['text', ['title' => ['x'], 'items' => 'text'], ['title' => ['x'], 'items' => [['name' => 'قهوة', 'price' => ['1']]]]]]))
        ->toBe([['title' => '', 'items' => [['name' => 'قهوة', 'description' => '', 'price' => '']]]])
        ->and(ComparisonBlock::table(['columns' => 'x', 'rows' => 'y']))->toBeNull();
});

it('shows before and after images side by side until the script turns on the divider', function () {
    $html = widgetsTHtml('before-after', ['heading' => 'التجديد', 'before' => 'sections/2026/12/before.jpg', 'after' => ['sections/2026/12/after.jpg'], 'after_label' => 'النتيجة', 'start' => 30]);
    $before = e(Storage::disk('uploads')->url('sections/2026/12/before.jpg'));
    $after = e(Storage::disk('uploads')->url('sections/2026/12/after.jpg'));

    expect($html)->toContain('<div class="qs-ba-box" dir="ltr" data-qs-ba>')
        ->toContain('<img src="'.$before.'" alt="'.__('qalam-sections::messages.ba_before').'"')
        ->toContain('<img src="'.$after.'" alt="النتيجة"')
        ->toContain('<figcaption class="qs-ba-tag" dir="auto">النتيجة</figcaption>')
        ->toContain('type="range" min="0" max="100" step="1" value="30" aria-label="'.__('qalam-sections::messages.ba_slider').'" hidden>')
        ->and(substr_count($html, '<img '))->toBe(2)
        ->and(substr_count($html, '<figcaption'))->toBe(1);

    expect(BeforeAfterBlock::start(['start' => 400]))->toBe(100)
        ->and(BeforeAfterBlock::start(['start' => -3]))->toBe(0)
        ->and(BeforeAfterBlock::start(['start' => 'x']))->toBe(50)
        ->and(BeforeAfterBlock::start([]))->toBe(50)
        ->and(trim(BeforeAfterBlock::toHtml(['before' => 'sections/a.jpg'], [])))->toBe('')
        ->and(trim(BeforeAfterBlock::toHtml(['before' => 'sections/a.jpg', 'after' => '../../secret.jpg'], [])))->toBe('')
        ->and(trim(BeforeAfterBlock::toHtml([], [])))->toBe('');

    expect(Section::styles())->toContain('.qs-ba-on .qs-ba-after{position:absolute;inset:0;clip-path:inset(0 0 0 var(--qs-pos))}')
        ->toContain('.qs-ba-range[hidden]{display:none}');
});

it('renders a heading with a safe level, alignment and divider', function () {
    $html = HeadingBlock::toHtml(['eyebrow' => 'تمهيد', 'heading' => 'عنوان', 'text' => "سطر\nثانٍ", 'level' => 'h4', 'align' => 'end', 'divider' => true], []);

    expect($html)->toContain('qs-heading-end')
        ->toContain('<span class="qs-eyebrow">تمهيد</span>')
        ->toContain('<h4 class="qs-heading-title">عنوان</h4>')
        ->toContain('<p class="qs-heading-text">سطر<br>ثانٍ</p>')
        ->toContain('<span class="qs-heading-line" aria-hidden="true"></span>');

    $plain = HeadingBlock::toHtml(['heading' => 'عنوان', 'level' => 'h1', 'align' => 'justify'], []);

    expect($plain)->toContain('<h2 class="qs-heading-title">عنوان</h2>')
        ->toContain('qs-heading-center')
        ->not->toContain('qs-heading-line')
        ->not->toContain('qs-eyebrow')
        ->and(HeadingBlock::toHtml(['heading' => 'x', 'level' => 'h3'], []))->toContain('<h3 class="qs-heading-title">x</h3>')
        ->and(trim(HeadingBlock::toHtml(['eyebrow' => 'x', 'text' => 'y'], [])))->toBe('');
});

it('renders a notice of a known type with an optional icon and a dismiss button that needs JavaScript', function () {
    $html = widgetsTHtml('notice', ['type' => 'danger', 'title' => 'تنبيه', 'text' => "فقرة أولى\n\nفقرة ثانية", 'dismissible' => true]);

    expect($html)->toContain('<div class="qs-notice-box qs-notice-danger" role="note" aria-label="'.__('qalam-sections::messages.notice_danger').'">')
        ->toContain(Icons::ALL['x-circle'])
        ->toContain('<p class="qs-notice-title">تنبيه</p>')
        ->toContain('<p>فقرة أولى</p><p>فقرة ثانية</p>')
        ->toContain('<button type="button" class="qs-notice-close" data-qs-dismiss aria-label="'.__('qalam-sections::messages.notice_close').'" hidden>');

    $plain = NoticeBlock::toHtml(['type' => 'nope', 'text' => 'نص', 'icon' => false], []);

    expect($plain)->toContain('qs-notice-info')
        ->not->toContain('qs-notice-icon')
        ->not->toContain('qs-notice-title')
        ->not->toContain('data-qs-dismiss')
        ->and(NoticeBlock::toHtml(['type' => 'success', 'text' => 'x'], []))->toContain(Icons::ALL['check-circle'])
        ->and(NoticeBlock::toHtml(['type' => 'warning', 'text' => 'x'], []))->toContain(Icons::ALL['alert'])
        ->and(trim(NoticeBlock::toHtml(['title' => 'x', 'text' => '  '], [])))->toBe('');
});

it('links social networks with accessible names and only safe addresses', function () {
    expect(SocialBlock::href('x', 'https://x.com/qalam'))->toBe('https://x.com/qalam')
        ->and(SocialBlock::href('x', 'x.com/qalam'))->toBeNull()
        ->and(SocialBlock::href('x', WIDGETS_T_JS))->toBeNull()
        ->and(SocialBlock::href('instagram', '//instagram.com/a'))->toBeNull()
        ->and(SocialBlock::href('youtube', 'https://youtube.com/@a b'))->toBeNull()
        ->and(SocialBlock::href('facebook', 'data:text/html,x'))->toBeNull()
        ->and(SocialBlock::href('email', 'hello@example.com'))->toBe('mailto:hello@example.com')
        ->and(SocialBlock::href('email', 'mailto:hello@example.com'))->toBe('mailto:hello@example.com')
        ->and(SocialBlock::href('email', 'hello@example.com?bcc=x@y.z'))->toBeNull()
        ->and(SocialBlock::href('email', WIDGETS_T_JS))->toBeNull()
        ->and(SocialBlock::href('phone', '+966 50 000 0000'))->toBe('tel:+966500000000')
        ->and(SocialBlock::href('phone', 'tel:0500000000'))->toBe('tel:0500000000')
        ->and(SocialBlock::href('phone', '12'))->toBeNull()
        ->and(SocialBlock::href('phone', WIDGETS_T_JS))->toBeNull()
        ->and(SocialBlock::href('whatsapp', '+966 50 000 0000'))->toBe('https://wa.me/966500000000')
        ->and(SocialBlock::href('whatsapp', 'https://wa.me/966500000000'))->toBe('https://wa.me/966500000000')
        ->and(SocialBlock::href('whatsapp', WIDGETS_T_JS))->toBeNull()
        ->and(SocialBlock::href('myspace', 'https://example.com'))->toBeNull()
        ->and(SocialBlock::href(['x'], 'https://example.com'))->toBeNull()
        ->and(SocialBlock::href('x', ['https://example.com']))->toBeNull();

    $links = array_map(fn (string $network) => ['network' => $network, 'value' => match ($network) {
        'email' => 'hello@example.com',
        'phone', 'whatsapp' => '+966500000000',
        default => 'https://example.com/'.$network,
    }], array_keys(SocialBlock::NETWORKS));

    foreach (['ar', 'en'] as $locale) {
        app()->setLocale($locale);
        $html = widgetsTHtml('social', ['heading' => 'تابعنا', 'align' => 'end', 'links' => $links]);

        expect($html)->toContain('qs-align-end')->toContain('<h2 class="qs-social-title">تابعنا</h2>')
            ->and(substr_count($html, '<li>'))->toBe(11)
            ->and(substr_count($html, 'target="_blank" rel="noopener noreferrer"'))->toBe(9)
            ->and(substr_count($html, 'aria-hidden="true" focusable="false"'))->toBe(11);

        foreach (SocialBlock::NETWORKS as $network => $icon) {
            $label = __('qalam-sections::messages.networks.'.$network);

            expect($label)->not->toContain('qalam-sections::')
                ->and($html)->toContain('aria-label="'.e($label).'"')
                ->and(Icons::svg($icon))->not->toBe('');
        }
    }

    $same = SocialBlock::toHtml(['new_tab' => false, 'links' => [['network' => 'x', 'value' => 'https://x.com/a'], ['network' => 'x', 'value' => WIDGETS_T_JS]]], []);

    expect($same)->not->toContain('target=')
        ->and(substr_count($same, '<li>'))->toBe(1)
        ->and(substr_count(SocialBlock::toHtml(['links' => array_fill(0, 20, ['network' => 'x', 'value' => 'https://x.com/a'])], []), '<li>'))->toBe(SocialBlock::MAX_LINKS)
        ->and(trim(SocialBlock::toHtml(['heading' => 'x', 'links' => [['network' => 'x', 'value' => WIDGETS_T_JS]]], [])))->toBe('');
});

it('writes interface labels in the language of the page being viewed, not the one it was saved in', function () {
    widgetsTImages();
    app()->setLocale('ar');
    $saved = SocialBlock::toHtml(['links' => [['network' => 'email', 'value' => 'a@example.com']]], [])
        .NoticeBlock::toHtml(['text' => 'x', 'dismissible' => true], [])
        .TestimonialsBlock::toHtml(['items' => [['quote' => 'q', 'name' => 'n', 'stars' => 3]]], []);

    expect($saved)->toContain('aria-label="__qs:networks.email__"')->toContain('aria-label="__qs:stars_label:3__"')
        ->not->toContain(__('qalam-sections::messages.networks.email'))
        ->and(strip_tags($saved))->not->toContain('__qs:');

    app()->setLocale('en');
    $english = Section::localize($saved);
    app()->setLocale('ar');
    $arabic = Section::localize($saved);

    expect($english)->toContain('aria-label="Email"')->toContain('aria-label="Close"')->toContain('aria-label="Information"')->not->toContain('__qs:')
        ->and($arabic)->toContain('aria-label="'.__('qalam-sections::messages.networks.email').'"')->not->toContain('aria-label="Email"')->not->toContain('__qs:')
        ->and(Section::localize('<p>__qs:nope__ __qs:networks__ __qs:icons__ __qs:../x__</p>'))->toBe('<p>__qs:nope__ __qs:networks__ __qs:icons__ __qs:../x__</p>')
        ->and(SocialBlock::toPreviewHtml(['links' => [['network' => 'email', 'value' => 'a@example.com']]]))->not->toContain('__qs:')
        ->and(Section::localize('plain'))->toBe('plain');
});

it('adds the script only for blocks that need it and keeps content usable without it', function () {
    widgetsTImages();
    $static = widgetsTPage([
        Document::block('qalam-section-heading', ['heading' => 'عنوان']),
        Document::block('qalam-section-accordion', ['items' => [['title' => 'أ', 'body' => 'ب'], ['title' => 'ج', 'body' => 'د']]]),
        Document::block('qalam-section-progress', ['items' => [['label' => 'x', 'percent' => 5]]]),
        Document::block('qalam-section-testimonials', ['items' => [['quote' => 'q', 'name' => 'n']]]),
        Document::block('qalam-section-notice', ['text' => 'نص']),
    ]);

    expect($this->get('/'.$static->slug)->assertOk()->getContent())->toContain('<details')->not->toContain('qalam-sections-js');

    foreach ([
        ['accordion', ['single' => true, 'items' => [['title' => 'أ', 'body' => 'ب'], ['title' => 'ج', 'body' => 'د']]]],
        ['testimonials', ['layout' => 'slider', 'items' => [['quote' => 'q', 'name' => 'n'], ['quote' => 'q2', 'name' => 'n2']]]],
        ['before-after', ['before' => 'sections/2026/12/before.jpg', 'after' => 'sections/2026/12/after.jpg']],
        ['notice', ['text' => 'نص', 'dismissible' => true]],
    ] as [$name, $config]) {
        $page = widgetsTPage([Document::block('qalam-section-'.$name, $config)]);
        $html = $this->get('/'.$page->slug)->assertOk()->getContent();

        expect(substr_count($html, 'id="qalam-sections-js"'))->toBe(1, $name);
    }

    $script = view('qalam-sections::scripts')->render();

    expect($script)->toContain('[data-qs-acc]')->toContain('[data-qs-slider]')->toContain('[data-qs-ba]')->toContain('[data-qs-dismiss]')
        ->toContain('prefers-reduced-motion')
        ->not->toContain('http')
        ->not->toContain('import ')
        ->not->toContain('//');
});

it('styles the new blocks with logical properties, theme colours and reduced motion', function () {
    $css = Section::styles();
    $added = Str::after($css, '.qs h4{');

    expect($css)->toContain('.qs-acc-item>summary{')
        ->toContain('.qs .qs-tl>li:nth-child(even){margin-inline-start:50%;padding-inline:2.5rem 0;text-align:start}')
        ->toContain('.qs-tst-slider .qs-tst{display:flex;overflow-x:auto;scroll-snap-type:inline mandatory')
        ->toContain('.qs-cmp-scroll{overflow-x:auto')
        ->toContain('.qs-prog-bar span{display:block;block-size:100%;inline-size:var(--qs-p,0%)')
        ->toContain('border-inline-start:4px solid var(--qs-note)')
        ->toContain('.qs-tst-slider .qs-tst{scroll-behavior:auto}')
        ->toContain('.qs .qs-links a,.qs-acc-item>summary::after{transition:none}')
        ->and($added)->toContain('var(--qs-accent)')
        ->not->toContain('url(')
        ->not->toContain('@import')
        ->not->toContain('margin-left:auto')
        ->not->toContain('padding-left')
        ->not->toContain('padding-right')
        ->not->toContain('text-align:left')
        ->not->toContain('text-align:right');
});

it('passes each new block through its own form in the visual editor', function (string $locale) {
    widgetsTImages();
    widgetsTPost(['title' => 'مقال الودجات', 'locale' => $locale]);
    $this->actingAs(User::factory()->role('editor')->create());
    $samples = widgetsTSamples($locale);
    $names = array_keys($samples);
    $page = widgetsTPage(array_map(fn (string $name) => Document::block('qalam-section-'.$name, $samples[$name][0]), $names), $locale);

    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->assertOk();

    foreach ($names as $index => $name) {
        $component->call('selectNode', $index)
            ->assertSet('editingBlock', 'qalam-section-'.$name)
            ->call('applyBlock')
            ->assertHasNoErrors();

        $config = Document::from($component->get('document'))->config($index);

        foreach ($samples[$name][0] as $key => $value) {
            if (! is_array($value)) {
                expect((string) ($config[$key] ?? ''))->toBe(is_bool($value) ? ($value ? '1' : '') : (string) $value, $name.'.'.$key);
            } else {
                expect($config[$key] ?? null)->toHaveCount(count($value), $name.'.'.$key);
            }
        }
    }

    app()->setLocale($locale);
    $html = app(App\Core\Content\ContentRenderer::class)->render($component->get('document'));

    foreach ($names as $name) {
        expect(WIDGETS_T_BLOCKS[$name] === LatestPostsBlock::class ? LatestPostsBlock::expand($html) : $html)->toContain('data-qalam-section="'.$name.'"');
    }
})->with('widgetsTLocales');

it('refuses invalid settings for each new block in the visual editor', function () {
    widgetsTImages();
    $this->actingAs(User::factory()->role('editor')->create());

    $invalid = [
        'heading' => ['heading' => ''],
        'accordion' => ['items' => [['title' => 'واحد فقط', 'body' => 'x']]],
        'team' => ['members' => [['name' => 'x', 'website' => WIDGETS_T_JS]]],
        'testimonials' => ['items' => [['quote' => 'q', 'name' => 'n', 'stars' => '9']]],
        'progress' => ['items' => [['label' => 'x', 'percent' => 150]]],
        'timeline' => ['items' => [['title' => 'واحد فقط']]],
        'price-list' => ['groups' => [['title' => 'بلا أصناف', 'items' => []]]],
        'comparison' => ['columns' => [['title' => 'واحد']], 'rows' => [['label' => 'r']]],
        'latest-posts' => ['count' => 50],
        'before-after' => ['before' => null, 'after' => null],
        'notice' => ['type' => 'info', 'text' => ''],
        'social' => ['links' => [['network' => 'x', 'value' => WIDGETS_T_JS]]],
    ];

    expect(array_keys($invalid))->toBe(array_keys(WIDGETS_T_BLOCKS));

    $names = array_keys($invalid);
    $page = widgetsTPage(array_map(fn (string $name) => Document::block('qalam-section-'.$name, $invalid[$name]), $names));
    $component = Livewire::test(VisualEditor::class, ['record' => $page->id])->assertOk();
    $before = $component->get('document');

    foreach ($names as $index => $name) {
        $component->call('selectNode', $index)
            ->assertSet('editingBlock', 'qalam-section-'.$name)
            ->call('applyBlock');

        expect($component->errors()->isNotEmpty())->toBeTrue($name)
            ->and($component->get('document'))->toBe($before, $name);
    }

    $component->set('newBlock', 'qalam-section-social')->set('newPosition', 'end')->call('addNode')
        ->assertSet('editingBlock', 'qalam-section-social')
        ->call('applyBlock')
        ->assertHasErrors(['blockData.links']);
});

it('keeps test uploads on the fake disk', function () {
    widgetsTImages();

    expect(Storage::disk('uploads')->exists('sections/2026/12/before.jpg'))->toBeTrue()
        ->and(str_contains(Storage::disk('uploads')->path(''), 'testing'))->toBeTrue();
});
