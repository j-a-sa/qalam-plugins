<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSections\Faq\Resources\FaqResource;
use QalamSections\Patterns\Resources\PatternResource;
use QalamSections\Templates\Gallery;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

afterEach(fn () => Livewire::flushState());

it('shows one Content library item under Content, with the FAQ, saved sections and page templates as tabs', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());

    $nav = $this->adminNav();
    $library = __('qalam-sections::library.title');

    expect(array_count_values($nav[__('admin.nav.content')] ?? [])[$library] ?? 0)->toBe(1)
        ->and(array_keys($nav))->not->toContain($library)
        ->and($this->adminNavLabels())
        ->not->toContain(__('qalam-sections::faq.title'))
        ->not->toContain(__('qalam-sections::patterns.title'))
        ->not->toContain(__('qalam-sections::templates.title'));

    foreach ([FaqResource::getUrl(), PatternResource::getUrl(), Gallery::getUrl()] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/qalam-faq')
            ->assertSee('/admin/qalam-saved-sections')
            ->assertSee('/admin/qalam-sections/templates')
            ->assertDontSee(__('qalam-testimonials::messages.logos'));
    }
});

it('adds testimonials and client logos to the Content library when that plugin is active too', function () {
    expect(app(PluginManager::class)->activate('qalam-sections'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-testimonials'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());

    $testimonials = \QalamTestimonials\Filament\Resources\Testimonials\TestimonialResource::class;
    $logos = \QalamTestimonials\Filament\Resources\Logos\LogoResource::class;

    expect($this->adminNav()[__('admin.nav.content')] ?? [])->toContain(__('qalam-sections::library.title'))
        ->and($this->adminNavLabels())
        ->not->toContain(__('qalam-testimonials::messages.title'))
        ->not->toContain(__('qalam-testimonials::messages.logos'))
        ->not->toContain(__('qalam-sections::faq.title'));

    foreach ([$testimonials::getUrl(), $logos::getUrl(), FaqResource::getUrl()] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee(parse_url($testimonials::getUrl(), PHP_URL_PATH))
            ->assertSee(parse_url($logos::getUrl(), PHP_URL_PATH))
            ->assertSee('/admin/qalam-saved-sections');
    }
});

it('leaves testimonials and client logos as their own items when the sections plugin is off', function () {
    expect(app(PluginManager::class)->activate('qalam-testimonials'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());

    expect($this->adminNavLabels())
        ->toContain(__('qalam-testimonials::messages.title'))
        ->toContain(__('qalam-testimonials::messages.logos'))
        ->not->toContain('qalam-sections::library.title');

    $this->get(\QalamTestimonials\Filament\Resources\Testimonials\TestimonialResource::getUrl())->assertOk()->assertDontSee('qa-hub-tabs');
});
