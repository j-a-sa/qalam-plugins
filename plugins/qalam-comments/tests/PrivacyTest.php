<?php

use App\Core\Privacy\PersonalData;
use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamComments\Models\Comment;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(fn () => expect(app(PluginManager::class)->activate('qalam-comments'))->toBe([]));

it('exports a commenter\'s comments and anonymizes them on erase, keeping the text', function () {
    $post = Post::factory()->published()->create();
    $mine = Comment::query()->create(['post_id' => $post->id, 'name' => 'سارة', 'email' => 'Sara@Example.com', 'body' => 'مقال رائع', 'status' => 'approved', 'ip_hash' => 'abc', 'user_agent' => 'UA']);
    $other = Comment::query()->create(['post_id' => $post->id, 'name' => 'خالد', 'email' => 'khaled@example.com', 'body' => 'شكراً', 'status' => 'approved']);

    $export = PersonalData::export(' sara@example.COM ');
    expect($export['groups'])->toHaveKey('qalam-comments')
        ->and($export['groups']['qalam-comments']['items'][0])->toMatchArray(['name' => 'سارة', 'body' => 'مقال رائع'])
        ->and($export['groups']['qalam-comments']['items'][0])->not->toHaveKey('ip_hash');

    $summary = PersonalData::erase('sara@example.com');

    expect($summary['qalam-comments'])->toMatchArray(['erased' => 1, 'kept' => 0])
        ->and($mine->fresh())->name->toBe('مجهول')->email->toBeNull()->ip_hash->toBeNull()->user_agent->toBeNull()->body->toBe('مقال رائع')
        ->and($other->fresh()->email)->toBe('khaled@example.com')
        ->and(PersonalData::export('sara@example.com')['groups'])->not->toHaveKey('qalam-comments');
});
