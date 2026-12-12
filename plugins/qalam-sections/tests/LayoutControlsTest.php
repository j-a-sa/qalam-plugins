<?php

use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamSections\Blocks\ButtonsBlock;
use QalamSections\Blocks\CtaBlock;
use QalamSections\Blocks\HeroBlock;
use QalamSections\Blocks\SpacerBlock;
use QalamSections\DisplayRules\Rules;
use QalamSections\Section;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

it('renders sections saved before the layout controls exactly as before', function () {
    $html = CtaBlock::toHtml(['heading' => 'جاهز؟', 'background' => '#123456', 'tone' => 'light'], []);

    expect($html)->toContain('<section class="qs qs-cta qs-light qs-filled" data-qalam-section="cta" style="--qs-bg:#123456;">')
        ->and(CtaBlock::toHtml(['heading' => 'x', 'spacing_top' => 'md', 'spacing_bottom' => 'md', 'hide_mobile' => false, 'css_class' => null], []))
        ->toContain('<section class="qs qs-cta" data-qalam-section="cta">');
});

it('adds spacing, device hiding and custom classes to the section wrapper', function () {
    $html = HeroBlock::toHtml(['heading' => 'x', 'spacing_top' => 'none', 'spacing_bottom' => 'lg', 'hide_mobile' => true, 'hide_desktop' => true, 'css_class' => 'promo  promo big_one'], []);

    expect($html)->toContain('class="qs qs-hero qs-hero-center qs-top-none qs-bottom-lg qdr-hide-mobile qdr-hide-desktop promo big_one"')
        ->not->toContain('qdr-hide-tablet');
});

it('drops unsafe custom class tokens and unknown spacing values', function () {
    $html = CtaBlock::toHtml(['heading' => 'x', 'spacing_top' => 'huge', 'spacing_bottom' => ['lg'], 'css_class' => 'ok "onmouseover=x <b> fine-1'], []);

    expect($html)->toContain('class="qs qs-cta ok fine-1"')
        ->not->toContain('onmouseover')
        ->not->toContain('huge');

    expect(Section::cssClasses(['a']))->toBe('')
        ->and(preg_match(Section::CSS_CLASS_RULE, 'card hero_2 x-y'))->toBe(1)
        ->and(preg_match(Section::CSS_CLASS_RULE, 'a"b'))->toBe(0);
});

it('hides spacers by device and keeps old spacers unchanged', function () {
    expect(SpacerBlock::toHtml(['size' => 'sm'], []))->toContain('class="qs qs-spacer qs-spacer-sm"')
        ->and(SpacerBlock::toHtml(['size' => 'sm', 'hide_tablet' => true, 'css_class' => 'gap'], []))->toContain('class="qs qs-spacer qs-spacer-sm qdr-hide-tablet gap"');
});

it('ships the spacing and device rules in the section stylesheet', function () {
    expect(Section::styles())->toContain(Rules::HIDE_CSS)
        ->toContain('.qs.qs-top-none{')
        ->toContain('.qs.qs-bottom-lg{')
        ->and(Rules::assets())->toContain(Rules::HIDE_CSS);
});

it('renders up to four buttons with safe links, styles and alignment', function () {
    $html = ButtonsBlock::toHtml(['align' => 'end', 'buttons' => [
        ['label' => 'ابدأ', 'url' => '/start', 'style' => 'primary'],
        ['label' => 'المزيد', 'url' => 'https://example.com', 'style' => 'outline', 'new_tab' => true],
        ['label' => 'سيء', 'url' => 'javascript:alert(1)'],
        ['label' => '', 'url' => '/empty'],
        ['label' => 'ثالث', 'url' => '#c'],
        ['label' => 'رابع', 'url' => 'tel:+966500000000'],
        ['label' => 'خامس', 'url' => '/five'],
    ], 'css_class' => 'cta-row'], []);

    expect($html)->toContain('class="qs qs-buttons qs-align-end cta-row"')
        ->toContain('<a class="qs-btn" href="/start">ابدأ</a>')
        ->toContain('<a class="qs-btn qs-btn-ghost" href="https://example.com" target="_blank" rel="noopener noreferrer">المزيد</a>')
        ->toContain('href="tel:+966500000000"')
        ->not->toContain('javascript:')
        ->not->toContain('/empty')
        ->not->toContain('خامس')
        ->and(substr_count($html, 'class="qs-btn'))->toBe(4);
});

it('centers buttons by default and renders nothing without a usable button', function () {
    expect(ButtonsBlock::toHtml(['buttons' => [['label' => 'x', 'url' => '/x']]], []))->toContain('qs-align-center')
        ->and(ButtonsBlock::toHtml(['align' => 'left;x', 'buttons' => [['label' => 'x', 'url' => '/x']]], []))->toContain('qs-align-center')
        ->and(trim(ButtonsBlock::toHtml(['buttons' => [['label' => 'x', 'url' => 'data:text/html,x']]], [])))->toBe('')
        ->and(trim(ButtonsBlock::toHtml([], [])))->toBe('');
});

it('refuses protocol-relative links', function () {
    expect(Section::url('//evil.example/x'))->toBeNull()
        ->and(Section::url('/about'))->toBe('/about')
        ->and(Section::url('https://example.com'))->toBe('https://example.com');
});
