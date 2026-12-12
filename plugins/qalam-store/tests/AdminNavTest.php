<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('hides store reviews while they are off, says so at their address, and keeps the settings', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(Settings::class);
    $label = __('qalam-store::messages.review_resources');

    $settings->set('plugin.qalam-store', ['reviews_enabled' => true, 'shipping_fee' => 25]);
    expect($this->adminNavLabels())->toContain($label);
    $this->get('/admin/qalam-store/reviews')->assertOk()->assertDontSee('qa-feature-off');

    $settings->set('plugin.qalam-store', ['reviews_enabled' => false, 'shipping_fee' => 25]);
    expect($this->adminNavLabels())->not->toContain($label);
    $this->get('/admin/qalam-store/reviews')->assertOk()->assertSee('qa-feature-off')->assertSee('/admin/plugins/settings?plugin=qalam-store');

    $settings->set('plugin.qalam-store', ['reviews_enabled' => true, 'shipping_fee' => 25]);
    expect($this->adminNavLabels())->toContain($label)
        ->and($settings->get('plugin.qalam-store')['shipping_fee'])->toBe(25);
    $this->get('/admin/qalam-store/reviews')->assertOk()->assertDontSee('qa-feature-off');
});
