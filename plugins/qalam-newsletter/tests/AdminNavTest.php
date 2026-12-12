<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('shows one Newsletter item under Sales, with its lists and settings as tabs', function () {
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());

    $nav = $this->adminNav();

    expect($nav[__('admin.nav.sales')] ?? [])->toContain(__('qalam-newsletter::messages.group'))
        ->and(array_keys($nav))->not->toContain(__('qalam-newsletter::messages.group'))
        ->and($this->adminNavLabels())
        ->not->toContain(__('qalam-newsletter::messages.campaigns'))
        ->not->toContain(__('qalam-newsletter::messages.subscribers'))
        ->not->toContain(__('qalam-newsletter::messages.segments'));

    foreach (['campaigns', 'automations', 'subscribers', 'tags', 'segments'] as $page) {
        $this->get('/admin/qalam-newsletter/'.$page)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/qalam-newsletter/segments')
            ->assertSee('/admin/plugins/settings?plugin=qalam-newsletter');
    }

    $this->get('/admin/plugins/settings?plugin=qalam-newsletter')->assertOk()->assertSee('qa-hub-tabs')->assertSee('/admin/qalam-newsletter/campaigns');
});
