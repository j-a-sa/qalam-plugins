<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('hides the spam filter page while the filter is off, says so at its address, and keeps the settings', function () {
    expect(app(PluginManager::class)->activate('qalam-captcha'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-captcha', ['spam_filter' => true, 'spam_max_links' => 7]);

    expect($this->adminNavLabels())->toContain(__('qalam-captcha::messages.spam_log'));
    $this->get('/admin/qalam-captcha-spam')->assertOk()->assertDontSee('qa-feature-off');

    $settings->set('plugin.qalam-captcha', ['spam_filter' => false, 'spam_max_links' => 7]);

    expect($this->adminNavLabels())->not->toContain(__('qalam-captcha::messages.spam_log'));
    $this->get('/admin/qalam-captcha-spam')->assertOk()->assertSee('qa-feature-off')->assertSee('/admin/plugins/settings?plugin=qalam-captcha');

    $settings->set('plugin.qalam-captcha', ['spam_filter' => true, 'spam_max_links' => 7]);

    expect($this->adminNavLabels())->toContain(__('qalam-captcha::messages.spam_log'))
        ->and($settings->get('plugin.qalam-captcha')['spam_max_links'])->toBe(7);
    $this->get('/admin/qalam-captcha-spam')->assertOk()->assertDontSee('qa-feature-off');
});
