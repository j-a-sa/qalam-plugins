<?php

use App\Core\Settings\Settings;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-analytics'))->toBe([]);
});

it('outputs nothing until an ID is set', function () {
    $this->get('/')->assertOk()->assertDontSee('googletagmanager', false);
});

it('adds valid tags and ignores malformed IDs', function () {
    app(Settings::class)->set('plugin.qalam-analytics', ['ga4' => 'g-abc123xyz', 'meta' => '1234567890', 'tiktok' => 'bad id!', 'snap' => '12345678-aaaa-bbbb-cccc-1234567890ab']);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('gtag/js?id=G-ABC123XYZ')
        ->toContain('fbq("init","1234567890")')
        ->toContain('snaptr("init","12345678-aaaa-bbbb-cccc-1234567890ab"')
        ->not->toContain('ttq.load')
        ->not->toContain('data-qalam-consent');
});

it('waits for consent when the cookie consent plugin is active', function () {
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
    app(Settings::class)->set('plugin.qalam-analytics', ['ga4' => 'G-ABC123XYZ', 'meta' => '1234567890']);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('type="text/plain" data-qalam-consent="analytics">(function(){var s=document.createElement("script");s.async=true;s.src="https://www.googletagmanager.com/gtag/js?id=G-ABC123XYZ"')
        ->toContain('type="text/plain" data-qalam-consent="marketing">!function(f,b,e,v,n,t,s)');
})->skip(fn () => ! is_dir(base_path('plugins/qalam-cookie-consent')), 'qalam-cookie-consent is not synced');

it('skips every tag on pages marked sensitive', function () {
    app(Settings::class)->set('plugin.qalam-analytics', ['ga4' => 'G-ABC123XYZ', 'meta' => '1234567890']);
    $plugin = app(PluginManager::class)->instance('qalam-analytics');

    expect($plugin->tags())->toContain('G-ABC123XYZ');

    request()->attributes->set('qalam.sensitive', true);
    expect($plugin->tags())->toBe('');
    request()->attributes->remove('qalam.sensitive');
});
