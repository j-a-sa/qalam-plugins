<?php

use App\Core\Settings\Settings;
use App\Kits\SiteKits;
use App\Models\Menu;
use App\Models\Post;
use App\Plugins\PluginManager;
use App\Themes\Reading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use QalamSections\Faq\Faq;
use QalamStore\Models\Product;
use QalamTestimonials\Models\Testimonial;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('turns a site into a shop with the store kit, once', function () {
    $result = app(SiteKits::class)->apply('store');

    expect($result['theme'])->toBe('qalam-souq')
        ->and($result['skipped'])->toBe([])
        ->and(app(PluginManager::class)->isActive('qalam-invoice'))->toBeTrue()
        ->and(app(PluginManager::class)->isActive('qalam-chat'))->toBeTrue()
        ->and(app(Settings::class)->get('kits.current'))->toBe('store')
        ->and($result['samples']['qalam-store'])->toBe(8)
        ->and(Product::query()->where('name', 'قهوة عربية مختصة')->firstOrFail()->variants()->orderBy('sort')->pluck('name')->all())->toBe(['250 غرام', '500 غرام', '1 كيلو'])
        ->and(Product::query()->where('name', 'دهن عود ملكي')->firstOrFail()->variants()->where('name', '6 مل')->value('price'))->toBe(59000)
        ->and(md5_file(Storage::disk('uploads')->path(Product::query()->where('name', 'تمر سكري فاخر')->value('cover'))))->toBe(md5_file(resource_path('demo-images/store-dates.jpg')))
        ->and(Faq::query()->where('locale', 'en')->count())->toBe(3)
        ->and(Testimonial::query()->count())->toBe(6)
        ->and(Reading::mode())->toBe(Reading::PAGE)
        ->and(Menu::query()->where('location', 'primary')->where('locale', 'ar')->firstOrFail()->items()->where('url', '/store')->value('label'))->toBe('المتجر');

    $this->get('/')->assertOk()
        ->assertSee('تسوّق ما تحب بسهولة')
        ->assertSee('دلة قهوة نحاسية')
        ->assertSee('كم يستغرق التوصيل؟')
        ->assertSee('نورة العتيبي');

    app(SiteKits::class)->apply('store');

    expect(Product::query()->count())->toBe(8)
        ->and(Faq::query()->count())->toBe(6)
        ->and(Post::query()->where('type', Post::TYPE_PAGE)->count())->toBe(2)
        ->and(Menu::query()->where('location', 'primary')->where('locale', 'ar')->firstOrFail()->items()->where('url', '/store')->count())->toBe(1);
});

it('builds every ready-made site with all its plugins, sections and home page', function (string $slug) {
    $kit = app(SiteKits::class)->find($slug);

    $result = app(SiteKits::class)->apply($slug);

    $blocks = collect(app(PluginManager::class)->editorBlocks())->map(fn (string $class) => $class::getId())->all();
    $used = collect($kit['pages'])->flatMap(fn ($page) => collect($page['blocks'])->flatten(1)->pluck('id'))->unique()->all();

    expect($result['skipped'])->toBe([])
        ->and(array_diff($used, $blocks))->toBe([])
        ->and(collect($kit['content'])->keys()->every(fn ($plugin) => $result['samples'][$plugin] > 0))->toBeTrue();

    $front = collect($kit['pages'])->firstWhere('front', true);
    $response = $this->get('/')->assertOk();

    if ($front) {
        $response->assertSee($front['blocks']['ar'][0]['config']['heading']);
    } else {
        expect(Reading::mode())->toBe(Reading::POSTS);
    }

    foreach ($kit['pages'] as $page) {
        if (! ($page['front'] ?? false)) {
            $this->get('/'.$page['slug'])->assertOk();
        }
    }

    if (isset($kit['content']['qalam-bookings'])) {
        $this->get('/book')->assertOk()->assertSee($kit['content']['qalam-bookings'][0]['name']);
    }
})->with(['store', 'clinic', 'restaurant', 'charity', 'education', 'company', 'news']);

it('switches the home page when another kit is applied, and back', function () {
    $kits = app(SiteKits::class);

    $kits->apply('clinic');
    $clinicHome = Reading::frontPageId();
    $kits->apply('store');

    expect(Reading::frontPageId())->not->toBe($clinicHome)
        ->and(app(Settings::class)->get('kits.current'))->toBe('store');
    $this->get('/')->assertOk()->assertSee('تسوّق ما تحب بسهولة')->assertDontSee('صحتك أولاً، احجز موعدك أونلاين');

    $kits->apply('clinic');

    expect(Reading::frontPageId())->toBe($clinicHome)
        ->and(Post::query()->where('type', Post::TYPE_PAGE)->count())->toBe(6);
});

it('switches on every plugin of the kit, invoices included, with no registration', function () {
    $result = app(SiteKits::class)->apply('store');

    expect($result['skipped'])->not->toHaveKey('qalam-invoice')
        ->and(app(PluginManager::class)->isActive('qalam-invoice'))->toBeTrue()
        ->and(app(PluginManager::class)->isActive('qalam-store'))->toBeTrue()
        ->and($result['samples']['qalam-store'])->toBe(8);
});

it('leaves an existing catalogue alone', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    Product::query()->create(['name' => 'منتجي', 'price' => 1000]);

    $result = app(SiteKits::class)->apply('store');

    expect($result['samples']['qalam-store'])->toBe(0)
        ->and(Product::query()->pluck('name')->all())->toBe(['منتجي']);
});
