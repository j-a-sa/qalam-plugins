<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamChat\Config;
use QalamChat\Models\Conversation;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-chat'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
});

it('shows one Chat item in the menu, with conversations, settings and WhatsApp as its tabs', function () {
    expect($this->adminNavLabels())->toContain(__('qalam-chat::messages.hub'))
        ->not->toContain(__('qalam-chat::messages.conversations'))
        ->not->toContain(__('qalam-chat::messages.settings'))
        ->not->toContain(__('qalam-chat::whatsapp.title'));

    foreach (['/admin/qalam-chat', '/admin/qalam-chat-settings', '/admin/qalam-chat/whatsapp'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/qalam-chat-settings')
            ->assertSee('/admin/qalam-chat/whatsapp');
    }
});

it('hides the conversations while the chat is off, keeps them, and brings them back unchanged', function () {
    Config::save(['enabled' => true, 'color' => '#123456']);
    Conversation::query()->create(['token' => str_repeat('a', 40), 'visitor_name' => 'Kept Visitor', 'status' => 'bot', 'last_message_at' => now()]);

    Config::save(['enabled' => false]);

    expect($this->adminNavLabels())->toContain(__('qalam-chat::messages.hub'));
    $this->get('/admin/qalam-chat-settings')->assertOk()->assertSee('qa-hub-tabs')->assertSee('/admin/qalam-chat/whatsapp');
    $this->get('/admin/qalam-chat')->assertOk()->assertSee('qa-feature-off')->assertSee('/admin/qalam-chat-settings');
    expect(Conversation::query()->count())->toBe(1);

    Config::save(['enabled' => true]);

    $this->get('/admin/qalam-chat')->assertOk()->assertDontSee('qa-feature-off');
    expect(app(Settings::class)->get(Config::KEY)['color'])->toBe('#123456')
        ->and(Conversation::query()->count())->toBe(1);
});
