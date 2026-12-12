<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamComments\Models\Comment;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('hides Comments only while they are off for both posts and pages, and keeps the comments', function () {
    expect(app(PluginManager::class)->activate('qalam-comments'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(Settings::class);
    $post = Post::factory()->published()->create();
    Comment::query()->create(['post_id' => $post->id, 'name' => 'Kept Commenter', 'body' => 'Kept comment', 'status' => Comment::APPROVED]);
    $label = __('qalam-comments::messages.comments');

    $settings->set('plugin.qalam-comments', ['on_posts' => false, 'on_pages' => true, 'max_links' => 4]);
    expect($this->adminNavLabels())->toContain($label);
    $this->get('/admin/qalam-comments')->assertOk()->assertDontSee('qa-feature-off');

    $settings->set('plugin.qalam-comments', ['on_posts' => false, 'on_pages' => false, 'max_links' => 4]);
    expect($this->adminNavLabels())->not->toContain($label);
    $this->get('/admin/qalam-comments')->assertOk()
        ->assertSee('qa-feature-off')
        ->assertSee('/admin/plugins/settings?plugin=qalam-comments')
        ->assertSee('Kept Commenter');

    $settings->set('plugin.qalam-comments', ['on_posts' => true, 'on_pages' => false, 'max_links' => 4]);
    expect($this->adminNavLabels())->toContain($label)
        ->and($settings->get('plugin.qalam-comments')['max_links'])->toBe(4)
        ->and(Comment::query()->count())->toBe(1);
    $this->get('/admin/qalam-comments')->assertOk()->assertDontSee('qa-feature-off')->assertSee('Kept Commenter');
});
