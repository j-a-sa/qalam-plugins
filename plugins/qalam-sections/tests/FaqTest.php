<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamSections\Faq\Faq;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
});

it('renders a FAQ group as an accordion with FAQPage schema', function () {
    Faq::query()->create(['group' => 'الشحن', 'question' => 'كم مدة التوصيل؟', 'answer' => "من يومين\nإلى خمسة أيام", 'sort' => 2]);
    Faq::query()->create(['group' => 'الشحن', 'question' => 'هل الشحن مجاني؟', 'answer' => 'نعم فوق 200 ريال <script>', 'sort' => 1]);
    Faq::query()->create(['group' => 'الشحن', 'question' => 'سؤال مخفي', 'answer' => 'x', 'is_active' => false]);

    $post = Post::factory()->page()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-faq', 'config' => ['group' => 'الشحن']]]]],
    ]);

    $html = $this->get('/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('<summary>هل الشحن مجاني؟</summary>')
        ->toContain('من يومين<br />')
        ->not->toContain('سؤال مخفي')
        ->not->toContain('200 ريال <script>');

    expect(strpos($html, 'هل الشحن مجاني؟'))->toBeLessThan(strpos($html, 'كم مدة التوصيل؟'));

    preg_match('#<script type="application/ld\+json">(\{"@context":"https://schema.org","@type":"FAQPage".+?)</script>#s', $html, $m);
    $schema = json_decode($m[1], true);

    expect($schema['mainEntity'])->toHaveCount(2)
        ->and($schema['mainEntity'][0]['acceptedAnswer']['text'])->toBe('نعم فوق 200 ريال <script>');
});

it('normalises group names', function () {
    $faq = Faq::query()->create(['group' => 'Payment Methods', 'question' => 'q', 'answer' => 'a']);

    expect($faq->group)->toBe('payment-methods');
});

it('shows only the questions written in the page language', function () {
    Faq::query()->create(['group' => 'shipping', 'locale' => 'ar', 'question' => 'سؤال عربي', 'answer' => 'جواب']);
    Faq::query()->create(['group' => 'shipping', 'locale' => 'en', 'question' => 'English question', 'answer' => 'Answer']);
    Faq::query()->create(['group' => 'arabic-only', 'locale' => 'ar', 'question' => 'سؤال وحيد', 'answer' => 'جواب']);

    $renderer = new QalamSections\Faq\Renderer(app(PluginManager::class)->instance('qalam-sections'));

    app()->setLocale('en');
    $en = $renderer->render('shipping');
    expect($en)->toContain('English question')->not->toContain('سؤال عربي');
    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $en, $m);
    expect(json_decode($m[1], true)['mainEntity'])->toHaveCount(1);

    // a group without questions in this language falls back to what it has
    expect($renderer->render('arabic-only'))->toContain('سؤال وحيد');

    app()->setLocale('ar');
    expect($renderer->render('shipping'))->toContain('سؤال عربي')->not->toContain('English question');
});

it('clears the page cache when FAQ items change', function () {
    $flushes = 0;
    \App\Plugins\Hooks::action('cache.site.flushed', function () use (&$flushes) {
        $flushes++;
    });

    $item = Faq::query()->create(['group' => 'الشحن', 'question' => 'كم مدة التوصيل؟', 'answer' => 'يومان']);
    $item->update(['answer' => 'ثلاثة أيام']);
    $item->delete();

    expect($flushes)->toBe(3);
});
