<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamTestimonials\Models\Logo;
use QalamTestimonials\Models\Testimonial;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-testimonials'))->toBe([]);
});

it('renders testimonials and logos from editor blocks', function () {
    Testimonial::query()->create(['name' => 'خالد', 'role' => 'مدير شركة الريشة', 'quote' => 'خدمة ممتازة <b>جداً</b>', 'rating' => 4, 'locale' => 'ar']);
    Testimonial::query()->create(['name' => 'مخفي', 'quote' => 'x', 'is_active' => false]);
    Logo::query()->create(['name' => 'شركة أ', 'image' => 'testimonials/logos/a.png', 'url' => 'https://a.example.com']);

    $post = Post::factory()->page()->published()->create([
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-testimonials-reviews', 'config' => ['limit' => 3, 'columns' => 2]]],
            ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-testimonials-logos', 'config' => ['grayscale' => true]]],
        ]],
    ]);

    $html = $this->get('/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('--qr-cols:2')
        ->toContain('★★★★☆')
        ->toContain('خدمة ممتازة &lt;b&gt;جداً&lt;/b&gt;')
        ->toContain('مدير شركة الريشة')
        ->not->toContain('مخفي')
        ->toContain('qalam-logos-gray')
        ->toContain('alt="شركة أ"')
        ->toContain('href="https://a.example.com"')
        ->toContain('<a class="ql-item" href="https://a.example.com"');
});

it('puts the block styles in the head once and never inside the content', function () {
    Testimonial::query()->create(['name' => 'خالد', 'quote' => 'ممتاز', 'rating' => 5, 'locale' => 'ar']);
    Logo::query()->create(['name' => 'شركة أ', 'image' => 'testimonials/logos/a.png']);

    $page = fn (array $blocks) => Post::factory()->page()->published()->create([
        'content' => ['type' => 'doc', 'content' => array_map(fn ($id) => ['type' => 'customBlock', 'attrs' => ['id' => 'qalam-testimonials-'.$id, 'config' => []]], $blocks)],
    ]);

    $html = $this->get('/'.$page(['logos', 'reviews', 'logos'])->slug)->assertOk()->getContent();
    [$head, $body] = explode('</head>', $html, 2);

    expect(substr_count($html, 'id="qalam-testimonials-css"'))->toBe(1)
        ->and($head)->toContain('id="qalam-testimonials-css"')->toContain('.qalam-logos{')->toContain('.ql-item picture{display:contents}')->toContain('.qalam-reviews{')
        ->and($body)->toContain('class="qalam-logos')->not->toContain('.qalam-logos{')->not->toContain('.qalam-reviews{');

    // Only the styles of the blocks on the page, and nothing on pages without them.
    $logosOnly = $this->get('/'.$page(['logos'])->slug)->getContent();
    expect($logosOnly)->toContain('.qalam-logos{')->not->toContain('.qalam-reviews{');

    $plain = Post::factory()->page()->published()->create();
    expect($this->get('/'.$plain->slug)->getContent())->not->toContain('qalam-testimonials-css');
});

function logosPage(): string
{
    return '/'.Post::factory()->page()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-testimonials-logos', 'config' => []]]]],
    ])->slug;
}

it('uses the client name in the visitor language as the logo alt text, with fallbacks', function () {
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);

    Logo::query()->create(['names' => ['ar' => 'شركة الريشة', 'en' => 'Feather Co'], 'image' => 'testimonials/logos/a.png', 'url' => 'https://a.example.com']);
    Logo::query()->create(['names' => ['ar' => 'بلو وي'], 'image' => 'testimonials/logos/b.png']);
    Logo::query()->create(['name' => '', 'image' => 'testimonials/logos/c.png']);

    $page = logosPage();
    $ar = $this->get($page)->assertOk()->getContent();
    expect($ar)->toContain('alt="شركة الريشة"')->toContain('alt="بلو وي"')->toContain('alt="'.__('qalam-testimonials::messages.client_logo', [], 'ar').'"');

    // English: own name, else the default-language name, else the built-in text in English.
    $post = Post::query()->where('slug', ltrim($page, '/'))->first();
    $post->update(['locale' => 'en']);
    $en = $this->get('/en'.$page)->assertOk()->getContent();
    expect($en)->toContain('alt="Feather Co"')->toContain('alt="بلو وي"')->toContain('alt="Client logo"')
        ->not->toContain('alt="شركة الريشة"');
});

it('keeps the plain name in the default language', function () {
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');

    $logo = Logo::query()->create(['name' => 'شركة أ', 'image' => 'testimonials/logos/a.png']);
    expect($logo->fresh()->names)->toBe(['ar' => 'شركة أ'])->and($logo->fresh()->name)->toBe('شركة أ');

    $logo->update(['names' => ['ar' => 'شركة ب', 'en' => 'Company B']]);
    expect($logo->fresh()->name)->toBe('شركة ب')
        ->and($logo->fresh()->names)->toBe(['ar' => 'شركة ب', 'en' => 'Company B']);
});

it('shows one name field per language only with multilingual and keeps hidden names on save', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    app(\App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    \Illuminate\Support\Facades\Storage::fake('uploads')->put('testimonials/logos/a.png', 'png');
    $logo = Logo::query()->create(['names' => ['ar' => 'شركة', 'en' => 'Company'], 'image' => 'testimonials/logos/a.png']);

    \Livewire\Livewire::test(\QalamTestimonials\Filament\Resources\Logos\Pages\EditLogo::class, ['record' => $logo->getKey()])
        ->assertFormFieldExists('names.ar')
        ->assertFormFieldDoesNotExist('names.en')
        ->fillForm(['names' => ['ar' => 'شركة جديدة']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($logo->fresh()->names)->toBe(['ar' => 'شركة جديدة', 'en' => 'Company'])->and($logo->fresh()->name)->toBe('شركة جديدة');

    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    \Livewire\Livewire::test(\QalamTestimonials\Filament\Resources\Logos\Pages\EditLogo::class, ['record' => $logo->getKey()])
        ->assertFormFieldExists('names.en')
        ->assertFormSet(['names.en' => 'Company']);
});

it('only links client logos to http(s) URLs', function () {
    Logo::query()->create(['name' => 'شركة أ', 'image' => 'testimonials/logos/a.png', 'url' => 'javascript://x%0aalert(1)']);
    Logo::query()->create(['name' => 'شركة ب', 'image' => 'testimonials/logos/b.png', 'url' => 'https://b.example.com']);

    $post = Post::factory()->page()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-testimonials-logos', 'config' => []]]]],
    ]);

    $this->get('/'.$post->slug)->assertOk()
        ->assertDontSee('javascript:', false)
        ->assertSee('href="https://b.example.com"', false);

    expect(\QalamTestimonials\Renderer::safeUrl('JAVASCRIPT://x%0aalert(1)'))->toBeFalse()
        ->and(\QalamTestimonials\Renderer::safeUrl('ftp://example.com'))->toBeFalse()
        ->and(\QalamTestimonials\Renderer::safeUrl('HTTPS://example.com'))->toBeTrue();
});

it('clears the page cache when testimonials change', function () {
    $flushes = 0;
    \App\Plugins\Hooks::action('cache.site.flushed', function () use (&$flushes) {
        $flushes++;
    });

    $item = Testimonial::query()->create(['name' => 'خالد', 'quote' => 'خدمة ممتازة', 'rating' => 5]);
    $item->update(['quote' => 'خدمة رائعة']);
    $item->delete();

    expect($flushes)->toBe(3);
});

it('clears the page cache when client logos change', function () {
    $flushes = 0;
    \App\Plugins\Hooks::action('cache.site.flushed', function () use (&$flushes) {
        $flushes++;
    });

    $item = Logo::query()->create(['name' => 'شركة أ', 'image' => 'testimonials/logos/a.png']);
    $item->update(['url' => 'https://a.example.com']);
    $item->delete();

    expect($flushes)->toBe(3);
});
