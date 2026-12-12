<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamListings\Models\Listing;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-listings'))->toBe([]);
});

function qlsSamples(): array
{
    return [
        Listing::query()->create(['title' => 'فيلا في حي الملقا', 'kind' => 'فيلا', 'offer' => 'sale', 'price' => 2500000, 'city' => 'الرياض', 'district' => 'الملقا', 'area' => 420, 'cover' => 'listings/a.jpg', 'specs' => [['label' => 'غرف النوم', 'value' => '5'], ['label' => '', 'value' => 'x']], 'is_featured' => true]),
        Listing::query()->create(['title' => 'شقة في حي الروضة', 'kind' => 'شقة', 'offer' => 'rent', 'period' => 'year', 'price' => 45000, 'city' => 'جدة', 'district' => 'الروضة', 'area' => 140]),
        Listing::query()->create(['title' => 'أرض تجارية', 'kind' => 'أرض', 'offer' => 'sale', 'city' => 'الرياض']),
        Listing::query()->create(['title' => 'مسودة سرية', 'is_published' => false]),
    ];
}

it('lists published listings with prices inside the theme', function () {
    qlsSamples();

    $this->get('/listings')
        ->assertOk()
        ->assertSee('العروض')
        ->assertSee('فيلا في حي الملقا')
        ->assertSee('2,500,000 ر.س')
        ->assertSee('45,000 ر.س')
        ->assertSee('سنوياً')
        ->assertSee('السعر عند الطلب')
        ->assertSee('الملقا، الرياض')
        ->assertSee('420 م²')
        ->assertSee('غرف النوم')
        ->assertSee('/uploads/listings/a.jpg', false)
        ->assertSee('<option value="جدة">', false)
        ->assertSee('q-header', false)
        ->assertSee('3 عروض')
        ->assertDontSee('مسودة سرية');
});

it('filters by type, city, offer, price range and words', function () {
    qlsSamples();

    $this->get('/listings?city='.rawurlencode('جدة'))->assertOk()->assertSee('شقة في حي الروضة')->assertDontSee('فيلا في حي الملقا');
    $this->get('/listings?kind='.rawurlencode('فيلا'))->assertOk()->assertSee('فيلا في حي الملقا')->assertDontSee('أرض تجارية');
    $this->get('/listings?offer=rent')->assertOk()->assertSee('شقة في حي الروضة')->assertDontSee('أرض تجارية');
    $this->get('/listings?min=100000&max=3000000')->assertOk()->assertSee('فيلا في حي الملقا')->assertDontSee('شقة في حي الروضة');
    $this->get('/listings?q='.rawurlencode('الملقا'))->assertOk()->assertSee('فيلا في حي الملقا')->assertDontSee('شقة في حي الروضة');
    $this->get('/listings?q='.rawurlencode('لا شيء').'&offer=bogus')->assertOk()->assertSee('لا توجد عروض تطابق بحثك')->assertSee('مسح');
    $this->get('/listings?q=%25')->assertOk()->assertSee('لا توجد عروض تطابق بحثك');
});

it('pages the listings and 404s past the end', function () {
    for ($i = 1; $i <= 14; $i++) {
        Listing::query()->create(['title' => 'عرض رقم '.$i, 'city' => 'الرياض', 'sort' => $i]);
    }

    $this->get('/listings')->assertOk()->assertSee('عرض رقم 12')->assertDontSee('عرض رقم 13')->assertSee('rel="next"', false);
    $this->get('/listings?page=2&city='.rawurlencode('الرياض'))->assertOk()->assertSee('عرض رقم 13')->assertSee('city=', false)->assertSee('rel="prev"', false);
    $this->get('/listings?page=9')->assertNotFound();
});

it('shows a listing page with details, contact buttons and a map link', function () {
    [$villa] = qlsSamples();
    $villa->update(['body' => "سطر\n<b>آمن</b>", 'images' => ['listings/1.jpg'], 'lat' => 24.7743, 'lng' => 46.6753, 'status' => 'reserved']);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-listings', ['whatsapp' => '+966 50 000 0000', 'phone' => '0500000000', 'email' => 'sales@example.com']);

    $this->get('/listings/'.$villa->slug)
        ->assertOk()
        ->assertSee('2,500,000 ر.س')
        ->assertSee('محجوز')
        ->assertSee('سطر<br />', false)
        ->assertSee('&lt;b&gt;آمن&lt;/b&gt;', false)
        ->assertSee('/uploads/listings/1.jpg', false)
        ->assertSee('https://wa.me/966500000000?text=', false)
        ->assertSee('href="tel:0500000000"', false)
        ->assertSee('mailto:sales@example.com', false)
        ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=24.7743,46.6753', false)
        ->assertDontSee('openstreetmap.org', false)
        ->assertDontSee('data-qalam-lightbox', false);

    $this->get('/listings/'.Listing::query()->where('is_published', false)->value('slug'))->assertNotFound();
});

it('embeds the map only when the owner asks for it', function () {
    $listing = Listing::query()->create(['title' => 'أرض', 'lat' => 24.7, 'lng' => 46.6]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-listings', ['map' => 'embed']);

    $this->get('/listings/'.$listing->slug)->assertOk()->assertSee('https://www.openstreetmap.org/export/embed.html?bbox=', false)->assertSee('marker=24.7,46.6', false);
});

it('embeds the latest listings in a page, skips closed ones and adds listings to the sitemap', function () {
    [$villa, $flat] = qlsSamples();
    $flat->update(['status' => 'closed']);
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-listings-latest', 'config' => ['limit' => 6, 'kind' => '', 'offer' => '']]]]],
    ]);

    $this->get('/blog/'.$post->slug)->assertOk()->assertSee('فيلا في حي الملقا')->assertDontSee('شقة في حي الروضة')->assertSee(url('/listings'), false);
    $this->get('/sitemap.xml')->assertOk()->assertSee('/listings/'.$villa->slug, false);
});

it('gives themes a listings region and keeps rent periods only on rentals', function () {
    qlsSamples();
    $sale = Listing::query()->create(['title' => 'بيع', 'offer' => 'sale', 'period' => 'year', 'status' => 'bogus', 'price' => 10]);

    expect($sale->period)->toBeNull()->and($sale->status)->toBe('available');

    $html = \App\Plugins\Hooks::applyFilters('theme.listings', '', ['limit' => 2, 'offer' => 'rent']);
    expect($html)->toContain('شقة في حي الروضة')->not->toContain('فيلا في حي الملقا')->toContain('qls-grid');
});

it('lists only listings in the current language, falling back when there are none', function () {
    Listing::query()->create(['title' => 'عرض عربي', 'locale' => 'ar', 'kind' => 'فيلا']);
    Listing::query()->create(['title' => 'English listing', 'locale' => 'en', 'kind' => 'Villa', 'price' => 900]);
    $plugin = app(PluginManager::class)->instance('qalam-listings');

    app()->setLocale('ar');
    expect($plugin->cards(6))->toContain('عرض عربي')->not->toContain('English listing')
        ->and(Listing::values('kind'))->toBe(['فيلا']);

    app()->setLocale('en');
    expect($plugin->cards(6))->toContain('English listing')->toContain('900 SAR')->not->toContain('عرض عربي');
});

it('serves listings without starting a visitor session, so the page cache keeps working', function () {
    Listing::query()->create(['title' => 'فيلا']);

    $this->get('/listings')->assertOk()->assertCookieMissing(config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
});

it('sends the old address of a listing to its new one when its slug changes', function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    $listing = Listing::query()->create(['title' => 'فيلا الملقا']);
    $old = '/listings/'.rawurlencode($listing->slug);

    $listing->update(['slug' => 'malqa-villa']);
    $this->get($old)->assertStatus(301)->assertHeader('Location', url('/listings/malqa-villa'));
});

it('manages listings in the admin panel', function () {
    $admin = \App\Models\User::factory()->role('admin')->create();
    qlsSamples();

    $this->actingAs($admin)->get('/admin/qalam-listings')->assertOk()->assertSee('فيلا في حي الملقا');
    $this->actingAs($admin)->get('/admin/qalam-listings/create')->assertOk();
});
