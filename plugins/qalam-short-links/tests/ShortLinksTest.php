<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSeo\Models\Redirect;
use QalamShortLinks\Filament\Resources\Links\Pages\ManageLinks;
use QalamShortLinks\Models\Link;
use QalamShortLinks\ShortLinks;
use QalamShortLinks\Support\QrCode;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-short-links'))->toBe([]);
});

it('needs the SEO plugin', function () {
    app(PluginManager::class)->deactivate('qalam-short-links');
    app(PluginManager::class)->deactivate('qalam-seo');

    expect(app(PluginManager::class)->activate('qalam-short-links'))->not->toBe([]);
});

it('creates short links as SEO redirects and counts clicks', function () {
    $this->actingAs($admin = User::factory()->role('editor')->create());

    Livewire::test(ManageLinks::class)
        ->callAction('create', ['target_url' => 'https://example.com/ramadan?utm_source=instagram', 'code' => ' Ramadan Offer ', 'title' => 'حملة رمضان'])
        ->assertHasNoActionErrors();
    Livewire::test(ManageLinks::class)->callAction('create', ['target_url' => '/shop'])->assertHasNoActionErrors();

    [$offer, $shop] = Link::query()->orderBy('id')->get()->all();
    expect($offer->code)->toBe('ramadan-offer')->and($offer->created_by)->toBe($admin->id)
        ->and($shop->code)->toMatch('/^['.ShortLinks::ALPHABET.']{6}$/')
        ->and(Redirect::query()->count())->toBe(2)
        ->and(Redirect::query()->find($offer->redirect_id))->from_path->toBe('/go/ramadan-offer')->status->toBe(302)->to_url->toBe('https://example.com/ramadan?utm_source=instagram');

    $this->get('/go/ramadan-offer')->assertRedirect('https://example.com/ramadan?utm_source=instagram');
    $this->get('/go/Ramadan-Offer')->assertRedirect('https://example.com/ramadan?utm_source=instagram');
    $this->get('/go/'.$shop->code)->assertRedirect(url('/shop'));
    expect($offer->fresh()->clicks())->toBe(2)->and(Redirect::query()->find($offer->redirect_id)->last_hit_at)->not->toBeNull();

    Livewire::test(ManageLinks::class)->callTableAction('edit', $offer, ['target_url' => 'https://example.com/eid', 'code' => 'eid'])->assertHasNoTableActionErrors();
    expect(Redirect::query()->count())->toBe(2)->and(Redirect::query()->find($offer->fresh()->redirect_id))->from_path->toBe('/go/eid')->hits->toBe(2);
    $this->get('/go/eid')->assertRedirect('https://example.com/eid');

    Livewire::test(ManageLinks::class)->callTableAction('delete', $shop);
    expect(Redirect::query()->count())->toBe(1);
    $this->get('/go/'.$shop->code)->assertNotFound();
});

it('refuses unsafe destinations and taken codes', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Redirect::query()->create(['from_path' => '/go/taken', 'to_url' => '/about', 'status' => 301, 'is_active' => true]);
    Link::query()->create(['code' => 'used', 'target_url' => 'https://example.com']);

    foreach (['javascript:alert(1)', '//evil.example', '/\\evil.example', 'ftp://example.com/file', '/go/used', 'not a url'] as $bad) {
        Livewire::test(ManageLinks::class)->callAction('create', ['target_url' => $bad])->assertHasActionErrors(['target_url']);
    }

    foreach (['taken', 'used', '!!'] as $code) {
        Livewire::test(ManageLinks::class)->callAction('create', ['target_url' => 'https://example.com', 'code' => $code])->assertHasActionErrors(['code']);
    }

    expect(fn () => Link::query()->create(['target_url' => 'javascript:alert(1)']))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(ShortLinks::validTarget('https://example.sa/عروض/رمضان'))->toBeTrue()->and(ShortLinks::validTarget('https://'))->toBeFalse();
});

it('stops ended and switched-off links', function () {
    $link = Link::query()->create(['code' => 'sale', 'target_url' => 'https://example.com/sale', 'expires_at' => now()->addHour()]);
    $this->get('/go/sale')->assertRedirect('https://example.com/sale');

    $this->travel(2)->hours();
    expect(ShortLinks::expire())->toBe(1)->and(ShortLinks::expire())->toBe(0);
    $this->get('/go/sale')->assertNotFound();

    $link->update(['expires_at' => null]);
    $this->get('/go/sale')->assertRedirect('https://example.com/sale');
    $link->update(['is_active' => false]);
    $this->get('/go/sale')->assertNotFound();
});

it('makes a QR code that encodes the short link', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $link = Link::query()->create(['code' => 'menu', 'target_url' => 'https://example.com/menu']);

    $svg = ShortLinks::svg($link);
    expect($svg)->toStartWith('<svg')->toContain('<path')
        ->and(count(QrCode::matrix($link->shortUrl())))->toBeGreaterThanOrEqual(21);

    if (function_exists('imagecreatetruecolor')) {
        expect(substr((string) ShortLinks::png($link), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
    }

    Livewire::test(ManageLinks::class)->mountTableAction('qr', $link)->assertSee('/go/menu')
        ->callMountedTableAction()->assertHasNoTableActionErrors();
    $this->get('/admin/qalam-short-links')->assertOk()->assertSee(url('/go/menu'));

    $this->actingAs(User::factory()->role('author')->create());
    expect($this->get('/admin/qalam-short-links')->status())->toBeIn([302, 403]);
});
