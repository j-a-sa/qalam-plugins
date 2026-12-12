<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamComments\Filament\Resources\Comments\CommentResource;
use QalamComments\Filament\Resources\Comments\Pages\ListComments;
use QalamComments\Models\Comment;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qcToken(int $ago = 30): string
{
    return Crypt::encryptString((string) (now()->timestamp - $ago));
}

function qcSettings(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-comments', array_merge((array) $settings->get('plugin.qalam-comments', []), $values));
}

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-comments'))->toBe([]);
    $this->post = Post::factory()->published()->create(['title' => 'مقال التجربة']);
});

it('shows the comment form under posts, and under pages when enabled', function () {
    $this->get('/blog/'.$this->post->slug)->assertOk()->assertSee('id="comments"', false)->assertSee('كن أول من يعلّق');

    $page = Post::factory()->page()->published()->create();
    $this->get('/'.$page->slug)->assertOk()->assertDontSee('id="comments"', false);

    qcSettings(['on_pages' => true]);
    $this->get('/'.$page->slug)->assertOk()->assertSee('id="comments"', false);
});

it('holds new comments for review and publishes approved ones safely', function () {
    $this->postJson('/qalam-comments/'.$this->post->id, ['name' => 'سارة', 'email' => 'Sara@Example.com', 'body' => "أهلاً\n<script>x</script>", '_t' => qcToken()])
        ->assertOk()->assertJson(['ok' => true, 'comment' => null]);

    $comment = Comment::query()->sole();
    expect($comment->status)->toBe(Comment::PENDING)->and($comment->email)->toBe('sara@example.com');
    $this->get('/blog/'.$this->post->slug)->assertDontSee('أهلاً');

    $comment->update(['status' => Comment::APPROVED]);
    $this->get('/blog/'.$this->post->slug)
        ->assertSee('تعليق واحد')
        ->assertSee('أهلاً<br>', false)
        ->assertSee('&lt;script&gt;x&lt;/script&gt;', false)
        ->assertDontSee('<script>x</script>', false);
});

it('auto-approves returning commenters and threads replies one level deep', function () {
    $first = Comment::query()->create(['post_id' => $this->post->id, 'name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'أول', 'status' => Comment::APPROVED]);
    $reply = Comment::query()->create(['post_id' => $this->post->id, 'parent_id' => $first->id, 'name' => 'علي', 'body' => 'رد', 'status' => Comment::APPROVED]);

    $response = $this->postJson('/qalam-comments/'.$this->post->id, ['name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'رد على الرد', 'parent_id' => $reply->id, '_t' => qcToken()])
        ->assertOk();

    $new = Comment::query()->latest('id')->first();
    expect($response->json('comment.id'))->toBe($new->id)
        ->and($new->status)->toBe(Comment::APPROVED)
        ->and($new->parent_id)->toBe($first->id);
});

it('stops bots, blocked words, link floods and closed threads', function () {
    qcSettings(['blocked_words' => "كازينو\n", 'moderation' => 'none', 'per_minute' => 50]);
    $url = '/qalam-comments/'.$this->post->id;

    $this->postJson($url, ['name' => 'Bot', 'email' => 'b@example.com', 'body' => 'hi', '_t' => qcToken(0)])->assertOk();
    $this->postJson($url, ['name' => 'Bot', 'email' => 'b@example.com', 'body' => 'hi', '_website' => 'x', '_t' => qcToken()])->assertOk();
    expect(Comment::query()->count())->toBe(0);

    $this->postJson($url, ['name' => 'زائر', 'email' => 'v@example.com', 'body' => 'أفضل كازينو', '_t' => qcToken()])->assertOk();
    $this->postJson($url, ['name' => 'زائر', 'email' => 'w@example.com', 'body' => 'https://a.com https://b.com', '_t' => qcToken()])->assertOk();
    $this->postJson($url, ['name' => 'زائر', 'email' => 'z@example.com', 'body' => 'مقال رائع', '_t' => qcToken()])->assertOk();
    expect(Comment::query()->orderBy('id')->pluck('status')->all())->toBe([Comment::SPAM, Comment::PENDING, Comment::APPROVED]);

    qcSettings(['per_minute' => 1]);
    $this->postJson($url, ['name' => 'زائر', 'email' => 'z@example.com', 'body' => 'مرة أخرى', '_t' => qcToken()])->assertStatus(429);

    qcSettings(['close_after_days' => 1, 'per_minute' => 50]);
    $this->post->update(['published_at' => now()->subDays(3)]);
    $this->postJson($url, ['name' => 'زائر', 'email' => 'z@example.com', 'body' => 'متأخر', '_t' => qcToken()])->assertForbidden();
    $this->get('/blog/'.$this->post->slug)->assertSee('التعليقات مغلقة');
});

it('validates input and emails the moderator', function () {
    config(['mail.default' => 'array']);
    qcSettings(['notify_email' => 'editor@example.com', 'per_minute' => 50]);
    $url = '/qalam-comments/'.$this->post->id;

    $this->postJson($url, ['name' => 'x', 'email' => 'bad', 'body' => '', '_t' => qcToken()])->assertStatus(422);
    $this->postJson($url, ['name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'سؤال', '_t' => qcToken()])->assertOk();

    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('lets editors moderate and reply from the dashboard', function () {
    $comment = Comment::query()->create(['post_id' => $this->post->id, 'name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'سؤال', 'status' => Comment::PENDING]);
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    expect(CommentResource::canViewAny())->toBeTrue()->and(CommentResource::getNavigationBadge())->toBe('1');

    Livewire::test(ListComments::class)
        ->callTableAction('reply', $comment, ['body' => 'شكراً لسؤالك'])
        ->assertHasNoTableActionErrors();

    expect($comment->fresh()->status)->toBe(Comment::APPROVED);
    $reply = Comment::query()->where('parent_id', $comment->id)->sole();
    expect($reply->is_staff)->toBeTrue()->and($reply->name)->toBe($admin->name);

    $this->post->delete();
    expect(Comment::query()->count())->toBe(0);
});

it('keeps its own checks when Qalam Captcha is not active', function () {
    expect(app(PluginManager::class)->isActive('qalam-captcha'))->toBeFalse()
        ->and(\App\Plugins\Hooks::applyFilters('spam.check', null, ['text' => 'x', 'email' => 'a@mailinator.com']))->toBeNull();

    $this->postJson('/qalam-comments/'.$this->post->id, ['name' => 'سارة', 'email' => 'sara@mailinator.com', 'body' => 'سؤال', '_t' => qcToken()])
        ->assertOk()->assertJson(['ok' => true]);

    expect(Comment::query()->sole())->status->toBe(Comment::PENDING)->spam_reasons->toBeNull();
});

it('holds or refuses comments the Qalam Captcha spam filter flags', function () {
    expect(app(PluginManager::class)->activate('qalam-captcha'))->toBe([]);
    $captcha = fn (array $values) => app(Settings::class)->set('plugin.qalam-captcha', array_merge((array) app(Settings::class)->get('plugin.qalam-captcha', []), $values));
    $captcha(['protect_comments' => false, 'spam_blocked_words' => 'كازينو']);
    qcSettings(['moderation' => 'none', 'per_minute' => 50]);
    $url = '/qalam-comments/'.$this->post->id;

    $this->postJson($url, ['name' => 'زائر', 'email' => 'v@mailinator.com', 'body' => 'أفضل كازينو', '_t' => qcToken()])
        ->assertOk()->assertJson(['ok' => true, 'comment' => null]);
    $this->postJson($url, ['name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'مقال رائع', '_t' => qcToken()])
        ->assertOk()->assertJsonPath('comment.name', 'سارة');

    $held = Comment::query()->orderBy('id')->first();
    expect($held->status)->toBe(Comment::SPAM)
        ->and($held->spam_reasons)->toBe('blocked_word,disposable')
        ->and(Comment::query()->latest('id')->first()->status)->toBe(Comment::APPROVED);

    $captcha(['spam_action' => 'reject']);
    $this->postJson($url, ['name' => 'زائر', 'email' => 'w@example.com', 'body' => 'كازينو مجاني', '_t' => qcToken()])
        ->assertStatus(422)->assertJson(['ok' => false, 'message' => __('qalam-captcha::messages.spam_rejected')]);
    expect(Comment::query()->count())->toBe(2)
        ->and(\Illuminate\Support\Facades\DB::table('qalam_captcha_spam_log')->where('context', 'comments')->count())->toBe(2);

    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListComments::class)
        ->set('activeTab', Comment::SPAM)
        ->assertSee('Blocked word')
        ->assertSee('Disposable email address')
        ->callTableAction('notSpam', $held);

    expect($held->fresh())->status->toBe(Comment::APPROVED)->spam_reasons->toBeNull();
});
