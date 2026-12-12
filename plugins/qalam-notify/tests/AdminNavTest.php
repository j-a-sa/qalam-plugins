<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('shows one messages item in the menu, with automations, the log and the providers as its tabs', function () {
    expect(app(PluginManager::class)->activate('qalam-notify'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());

    expect($this->adminNavLabels())->toContain(__('qalam-notify::messages.hub'))
        ->not->toContain(__('qalam-notify::messages.providers'))
        ->not->toContain(__('qalam-notify::messages.automations'))
        ->not->toContain(__('qalam-notify::messages.log'));

    foreach (['/admin/qalam-notify', '/admin/qalam-notify/automations', '/admin/qalam-notify/log'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/qalam-notify/automations')
            ->assertSee('/admin/qalam-notify/log');
    }
});
