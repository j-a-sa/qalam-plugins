<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\PluginManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use QalamSections\Blocks\CountdownBlock;
use QalamSections\Blocks\IconListBlock;
use QalamSections\Blocks\MapBlock;
use QalamSections\Blocks\TabsBlock;
use QalamSections\Icons;
use QalamSections\Section;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

function newBlocksPage(string $slug, array $blocks): Post
{
    return Post::factory()->published()->create([
        'type' => Post::TYPE_PAGE,
        'slug' => $slug,
        'title' => 'صفحة',
        'locale' => 'ar',
        'content' => ['type' => 'doc', 'content' => array_map(fn ($b) => ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-section-'.$b[0], 'config' => $b[1]]], $blocks)],
    ]);
}

it('renders accessible tabs with escaped titles and paragraph bodies', function () {
    $html = TabsBlock::toHtml(['heading' => 'خدماتنا', 'tabs' => [
        ['title' => 'التصميم', 'body' => "فقرة أولى\nسطر ثانٍ\n\nفقرة ثانية"],
        ['title' => '<b>x</b>', 'body' => '<script>alert(1)</script>'],
        ['title' => '', 'body' => 'بلا عنوان'],
    ]], []);

    expect($html)->toContain('data-qalam-section="tabs"')
        ->toContain('data-qs-tabs="horizontal"')
        ->toContain('role="tablist" aria-orientation="horizontal" aria-label="خدماتنا" hidden')
        ->toContain('<p>فقرة أولى<br>سطر ثانٍ</p><p>فقرة ثانية</p>')
        ->toContain('&lt;b&gt;x&lt;/b&gt;')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>')
        ->not->toContain('بلا عنوان')
        ->and(substr_count($html, 'role="tab"'))->toBe(2)
        ->and(substr_count($html, 'role="tabpanel"'))->toBe(2)
        ->and(substr_count($html, 'aria-selected="true"'))->toBe(1)
        ->and(substr_count($html, 'tabindex="-1"'))->toBe(1)
        ->and(substr_count($html, ' hidden'))->toBe(1);

    preg_match('/id="(qs-tabs-[a-f0-9]{8}(?:-\d+)?)-tab-1" aria-controls="\1-panel-1"/', $html, $m);
    expect($m)->not->toBeEmpty()
        ->and($html)->toContain('id="'.$m[1].'-panel-2" aria-labelledby="'.$m[1].'-tab-2"');
});

it('lays tabs out vertically, keeps at most eight and renders nothing without a titled tab', function () {
    $tabs = array_map(fn ($i) => ['title' => 'T'.$i, 'body' => 'B'.$i], range(1, 10));
    $html = TabsBlock::toHtml(['orientation' => 'vertical', 'tabs' => $tabs], []);

    expect($html)->toContain('qs-tabs-vertical')->toContain('data-qs-tabs="vertical"')->toContain('aria-orientation="vertical"')
        ->not->toContain('T9')
        ->and(substr_count($html, 'role="tab"'))->toBe(8)
        ->and(TabsBlock::toHtml(['orientation' => 'x"y', 'tabs' => $tabs], []))->toContain('data-qs-tabs="horizontal"')
        ->and(trim(TabsBlock::toHtml([], [])))->toBe('')
        ->and(trim(TabsBlock::toHtml(['tabs' => [['title' => ' ', 'body' => 'x']]], [])))->toBe('');

    $first = TabsBlock::toHtml(['tabs' => [['title' => 'a'], ['title' => 'b']]], []);
    $second = TabsBlock::toHtml(['tabs' => [['title' => 'a'], ['title' => 'b']]], []);
    preg_match('/id="(qs-tabs-[^"]+)-tab-1"/', $first, $a);
    preg_match('/id="(qs-tabs-[^"]+)-tab-1"/', $second, $b);
    expect($a[1])->not->toBe($b[1]);
});

it('adds the tabs and countdown script once at the end of pages that use them only', function () {
    newBlocksPage('tabs-page', [
        ['tabs', ['tabs' => [['title' => 'أ', 'body' => 'نص'], ['title' => 'ب', 'body' => 'نص']]]],
        ['countdown', ['heading' => 'العرض', 'target' => now()->addDays(3)->toDateTimeString()]],
    ]);
    newBlocksPage('plain-sections', [['icon-list', ['items' => [['title' => 'سريع']]]]]);

    $html = $this->get('/tabs-page')->assertOk()->getContent();
    $body = Str::after($html, '</head>');

    expect(substr_count($html, 'id="qalam-sections-js"'))->toBe(1)
        ->and($body)->toContain('id="qalam-sections-js"')->toContain('data-qs-tabs=')->toContain('data-qs-countdown=')
        ->and(strpos($body, 'qalam-sections-js'))->toBeGreaterThan(strpos($body, 'data-qs-countdown='))
        ->and($this->get('/plain-sections')->assertOk()->getContent())->not->toContain('qalam-sections-js');
});

it('saves the countdown as a placeholder and builds it when the page is viewed', function () {
    $page = newBlocksPage('countdown', [['countdown', ['heading' => 'ينتهي العرض', 'target' => now()->addDays(2)->toDateTimeString(), 'button_label' => 'احجز', 'button_url' => '/book']]]);

    expect($page->content_html)->toContain(CountdownBlock::PLACEHOLDER)->not->toContain('ينتهي العرض');

    $body = Str::after($this->get('/countdown')->assertOk()->getContent(), '</head>');

    expect($body)->toContain('ينتهي العرض')
        ->toContain('role="timer"')
        ->toContain('data-qs-expire="message"')
        ->toContain(__('qalam-sections::messages.countdown_days'))
        ->toContain(__('qalam-sections::messages.countdown_seconds'))
        ->toContain('<a class="qs-btn" href="/book">احجز</a>')
        ->not->toContain(CountdownBlock::PLACEHOLDER);
});

it('reads the target in the site time zone and renders the remaining time on the server', function () {
    app(Settings::class)->setMany(['datetime.timezone' => 'Asia/Riyadh', 'datetime.numerals' => 'western']);
    $target = Carbon::parse('2030-01-10 12:00:00', 'Asia/Riyadh')->getTimestamp();
    $config = ['target' => '2030-01-10 12:00', 'text' => 'قبل الإطلاق'];

    expect(CountdownBlock::target($config))->toBe($target);

    $html = CountdownBlock::countdown($config, $target - (86400 + 2 * 3600 + 3 * 60 + 4));

    expect($html)->toContain('data-qs-countdown="'.$target.'"')
        ->toContain('<b data-unit="d">1</b>')
        ->toContain('<b data-unit="h">02</b>')
        ->toContain('<b data-unit="m">03</b>')
        ->toContain('<b data-unit="s">04</b>')
        ->not->toContain('data-qs-arabic');

    app(Settings::class)->setMany(['datetime.numerals' => 'arabic']);

    expect(CountdownBlock::countdown($config, $target - 90061))->toContain('data-qs-arabic')->toContain('<b data-unit="d">١</b>')->toContain('<b data-unit="s">٠١</b>');
});

it('shows the message or hides the countdown once the time is up', function () {
    $past = now()->subDay()->toDateTimeString();

    $message = CountdownBlock::countdown(['heading' => 'انتهى', 'target' => $past, 'expired_text' => 'انتهى العرض <b>!</b>']);
    expect($message)->toContain('انتهى العرض &lt;b&gt;!&lt;/b&gt;')
        ->toContain('<p class="qs-countdown-done">')
        ->not->toContain('data-qs-countdown');

    $future = CountdownBlock::countdown(['target' => now()->addDay()->toDateTimeString(), 'expired_text' => 'انتهى']);
    expect($future)->toContain('<p class="qs-countdown-done" hidden >');

    expect(CountdownBlock::countdown(['heading' => 'x', 'target' => $past, 'expired' => 'hide']))->toBe('')
        ->and(CountdownBlock::countdown(['target' => now()->addDay()->toDateTimeString(), 'expired' => 'hide', 'expired_text' => 'x']))->toContain('data-qs-expire="hide"')->not->toContain('qs-countdown-done');
});

it('renders nothing for a countdown without a usable target and drops unsafe button links', function () {
    expect(CountdownBlock::toHtml([], []))->toBe('')
        ->and(CountdownBlock::toHtml(['target' => 'not a date at all ###'], []))->toBe('')
        ->and(CountdownBlock::expand('<div '.CountdownBlock::PLACEHOLDER.'="'.base64_encode('not json').'" hidden></div>'))->toBe('')
        ->and(CountdownBlock::toPreviewHtml(['target' => now()->addDay()->toDateTimeString()]))->toContain('qalam-sections-css')->toContain('role="timer"')
        ->and(CountdownBlock::countdown(['target' => now()->addDay()->toDateTimeString(), 'button_label' => 'x', 'button_url' => 'javascript:alert(1)']))->not->toContain('javascript:')->not->toContain('qs-btn');
});

it('renders an icon list with built-in icons, safe links and columns', function () {
    $items = [
        ['icon' => 'phone', 'title' => 'اتصل بنا', 'text' => "سطر\nثانٍ", 'url' => 'tel:+966500000000'],
        ['icon' => '<svg onload=x>', 'title' => 'أيقونة غير معروفة', 'url' => 'javascript:alert(1)'],
        ['icon' => 'star', 'title' => ''],
        ['icon' => 'mail', 'title' => '<i>بريد</i>', 'url' => '//evil.example'],
    ];
    $html = IconListBlock::toHtml(['heading' => 'تواصل', 'columns' => 3, 'items' => $items], []);

    expect($html)->toContain('data-qalam-section="icon-list"')
        ->toContain('class="qs-ilist qs-ilist-3" role="list"')
        ->toContain(Icons::ALL['phone'])
        ->toContain(Icons::ALL['check'])
        ->toContain(Icons::ALL['mail'])
        ->not->toContain(Icons::ALL['star'])
        ->toContain('<a href="tel:+966500000000">اتصل بنا</a>')
        ->toContain('<p>سطر<br>ثانٍ</p>')
        ->toContain('&lt;i&gt;بريد&lt;/i&gt;')
        ->toContain('aria-hidden="true" focusable="false"')
        ->not->toContain('javascript:')
        ->not->toContain('onload')
        ->not->toContain('evil.example')
        ->and(substr_count($html, '<li>'))->toBe(3);

    expect(IconListBlock::toHtml(['columns' => 7, 'items' => [['title' => 'x']]], []))->toContain('qs-ilist-1')
        ->and(substr_count(IconListBlock::toHtml(['items' => array_fill(0, 25, ['title' => 'x'])], []), '<li>'))->toBe(20)
        ->and(trim(IconListBlock::toHtml([], [])))->toBe('')
        ->and(trim(IconListBlock::toHtml(['items' => [['icon' => 'star']]], [])))->toBe('');
});

it('ships about thirty named icons in both languages', function () {
    expect(count(Icons::ALL))->toBeGreaterThanOrEqual(30)
        ->and(Icons::svg('nope'))->toBe('')
        ->and(Icons::svg(null))->toBe('');

    foreach (['ar', 'en'] as $locale) {
        app()->setLocale($locale);

        foreach (Icons::options() as $name => $label) {
            expect($label)->not->toBe('qalam-sections::messages.icons.'.$name);
        }
    }
});

it('embeds an OpenStreetMap map from numeric coordinates', function () {
    $html = MapBlock::toHtml(['heading' => 'موقعنا', 'lat' => '24.7136', 'lng' => '46.6753', 'zoom' => 15, 'address' => 'الرياض <b>', 'height' => 'lg'], []);
    $urls = MapBlock::urls(['lat' => 24.7136, 'lng' => 46.6753, 'zoom' => 15]);

    expect($urls['embed'])->toStartWith('https://www.openstreetmap.org/export/embed.html?bbox=')->toContain('&layer=mapnik&marker=24.713600,46.675300')
        ->and($urls['link'])->toBe('https://www.openstreetmap.org/?mlat=24.713600&mlon=46.675300#map=15/24.713600/46.675300');

    parse_str((string) parse_url($urls['embed'], PHP_URL_QUERY), $query);
    [$west, $south, $east, $north] = array_map('floatval', explode(',', $query['bbox']));
    expect($west)->toBeLessThan(46.6753)->and($east)->toBeGreaterThan(46.6753)->and($south)->toBeLessThan(24.7136)->and($north)->toBeGreaterThan(24.7136)
        ->and($east - $west)->toEqualWithDelta(1440 / 2 ** 15, 0.00001);

    expect($html)->toContain('data-qalam-section="map"')
        ->toContain('src="'.e($urls['embed']).'"')
        ->toContain('loading="lazy" referrerpolicy="no-referrer"')
        ->toContain('title="الرياض &lt;b&gt;"')
        ->toContain('qs-map-lg')
        ->toContain('href="'.e($urls['link']).'" target="_blank" rel="noopener noreferrer"')
        ->toContain(__('qalam-sections::messages.map_larger'));
});

it('clamps the zoom and height and renders nothing for missing or out-of-range coordinates', function () {
    expect(MapBlock::urls(['lat' => 1, 'lng' => 2, 'zoom' => 40])['link'])->toContain('#map=15/')
        ->and(MapBlock::urls(['lat' => 1, 'lng' => 2])['link'])->toContain('#map=15/')
        ->and(MapBlock::urls(['lat' => 1, 'lng' => 2, 'zoom' => '3'])['link'])->toContain('#map=3/')
        ->and(MapBlock::urls(['lat' => 0, 'lng' => 0]))->not->toBeNull()
        ->and(MapBlock::urls(['lat' => 89.9, 'lng' => 179.9, 'zoom' => 1])['embed'])->toContain('bbox=-180.000000,')
        ->and(MapBlock::urls(['lat' => 91, 'lng' => 0]))->toBeNull()
        ->and(MapBlock::urls(['lat' => 0, 'lng' => -181]))->toBeNull()
        ->and(MapBlock::urls(['lat' => '24.7"><script>', 'lng' => 46]))->toBeNull()
        ->and(MapBlock::urls(['lat' => '', 'lng' => '']))->toBeNull()
        ->and(MapBlock::urls(['lat' => 'NAN', 'lng' => 1]))->toBeNull()
        ->and(MapBlock::toHtml(['lat' => 1, 'lng' => 2, 'height' => 'huge'], []))->toContain('qs-map-md')->toContain('title="'.__('qalam-sections::messages.map_title').'"')
        ->and(trim(MapBlock::toHtml([], [])))->toBe('')
        ->and(trim(MapBlock::toHtml(['heading' => 'x', 'lat' => 100, 'lng' => 0], [])))->toBe('');
});

it('styles the new sections with logical properties', function () {
    expect(Section::styles())->toContain('.qs-tablist{')
        ->toContain('.qs-tabs-on .qs-tab-title{display:none}')
        ->toContain('border-inline-end:3px solid transparent')
        ->toContain('.qs-countdown-unit{')
        ->toContain('.qs .qs-ilist{')
        ->toContain('.qs-map-sm{block-size:16rem}');
});
