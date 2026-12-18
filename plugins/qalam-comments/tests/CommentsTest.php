<?php

use App\Core\Content\PrivacyPage;
use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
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
    qcSettings(['thread_depth' => 2]);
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

it('nests replies up to the chosen depth and turns replies off at depth one', function () {
    qcSettings(['thread_depth' => 3, 'moderation' => 'none', 'per_minute' => 50]);
    $one = Comment::query()->create(['post_id' => $this->post->id, 'name' => 'أ', 'body' => 'المستوى الأول', 'status' => Comment::APPROVED]);
    $two = Comment::query()->create(['post_id' => $this->post->id, 'parent_id' => $one->id, 'name' => 'ب', 'body' => 'المستوى الثاني', 'status' => Comment::APPROVED]);
    $three = Comment::query()->create(['post_id' => $this->post->id, 'parent_id' => $two->id, 'name' => 'ج', 'body' => 'المستوى الثالث', 'status' => Comment::APPROVED]);
    $url = '/qalam-comments/'.$this->post->id;

    $this->postJson($url, ['name' => 'سارة', 'email' => 's@example.com', 'body' => 'على الثاني', 'parent_id' => $two->id, '_t' => qcToken()])->assertOk();
    $this->postJson($url, ['name' => 'سارة', 'email' => 's@example.com', 'body' => 'على الثالث', 'parent_id' => $three->id, '_t' => qcToken()])->assertOk();

    expect(Comment::query()->where('body', 'على الثاني')->value('parent_id'))->toBe($two->id)
        ->and(Comment::query()->where('body', 'على الثالث')->value('parent_id'))->toBe($two->id);

    $html = $this->get('/blog/'.$this->post->slug)->assertOk()->getContent();
    expect(substr_count($html, 'class="qc-replies"'))->toBe(2)
        ->and($html)->toContain('data-qc-reply="'.$two->id.'"')->not->toContain('data-qc-reply="'.$three->id.'"');

    qcSettings(['thread_depth' => 1]);
    $this->postJson($url, ['name' => 'سارة', 'email' => 's@example.com', 'body' => 'رد ممنوع', 'parent_id' => $one->id, '_t' => qcToken()])->assertStatus(422);
    $this->get('/blog/'.$this->post->slug)->assertDontSee('data-qc-reply=', false);
});

it('splits top-level comments into pages in the chosen order', function () {
    qcSettings(['per_page' => 2, 'order' => 'newest']);

    foreach (range(1, 5) as $i) {
        Comment::query()->create(['post_id' => $this->post->id, 'name' => 'زائر', 'body' => 'تعليق رقم '.$i, 'status' => Comment::APPROVED, 'created_at' => now()->subMinutes(10 - $i)]);
    }

    $first = $this->get('/blog/'.$this->post->slug)->assertOk()->getContent();
    expect($first)->toContain('تعليق رقم 5')->toContain('تعليق رقم 4')->not->toContain('تعليق رقم 3')
        ->toContain('cpage=3#comments')
        ->and(strpos($first, 'تعليق رقم 5'))->toBeLessThan(strpos($first, 'تعليق رقم 4'));

    $this->get('/blog/'.$this->post->slug.'?cpage=3')->assertOk()->assertSee('تعليق رقم 1')->assertDontSee('تعليق رقم 2');

    qcSettings(['per_page' => 0, 'order' => 'oldest']);
    $all = $this->get('/blog/'.$this->post->slug)->assertOk()->getContent();
    expect($all)->toContain('تعليق رقم 1')->toContain('تعليق رقم 5')->not->toContain('class="qc-pages"')
        ->and(strpos($all, 'تعليق رقم 1'))->toBeLessThan(strpos($all, 'تعليق رقم 5'));
});

it('lets only signed-in users comment when asked, under their account name', function () {
    qcSettings(['members_only' => true, 'moderation' => 'known', 'per_minute' => 50]);
    $url = '/qalam-comments/'.$this->post->id;

    $this->get('/blog/'.$this->post->slug)->assertOk()
        ->assertSee(__('qalam-comments::messages.members_only'))
        ->assertSee('/qalam-comments/'.$this->post->id.'/sign-in', false)
        ->assertDontSee('data-qc-form', false);
    $this->postJson($url, ['name' => 'زائر', 'email' => 'v@example.com', 'body' => 'مرحباً', '_t' => qcToken()])->assertForbidden();

    $this->get('/qalam-comments/'.$this->post->id.'/sign-in')->assertRedirect(filament()->getLoginUrl());
    expect(session('url.intended'))->toEndWith('#comments');

    $member = User::factory()->role('contributor')->create(['name' => 'منى العتيبي', 'email' => 'Mona@Example.com']);
    $this->actingAs($member);
    $this->get('/blog/'.$this->post->slug)->assertOk()->assertSee('منى العتيبي')->assertDontSee('id="qc-name"', false);

    $this->postJson($url, ['name' => 'Someone Else', 'body' => 'بلا رمز', '_t' => qcToken()])->assertStatus(419);
    expect(Comment::query()->count())->toBe(0);

    $this->postJson($url, ['name' => 'Someone Else', 'email' => 'other@example.com', 'body' => 'تعليقي', '_t' => qcToken(), '_token' => session()->token()])->assertOk();

    $comment = Comment::query()->sole();
    expect($comment->user_id)->toBe($member->id)
        ->and($comment->name)->toBe('منى العتيبي')
        ->and($comment->email)->toBe('mona@example.com')
        ->and($comment->status)->toBe(Comment::PENDING);

    $comment->update(['status' => Comment::APPROVED]);
    $this->postJson($url, ['body' => 'تعليق ثانٍ', '_t' => qcToken(), '_token' => session()->token()])->assertOk();

    expect(Comment::query()->where('body', 'تعليق ثانٍ')->value('status'))->toBe(Comment::APPROVED);
});

it('shows initials, Gravatar or no avatars as chosen', function () {
    Comment::query()->create(['post_id' => $this->post->id, 'name' => 'سارة أحمد', 'email' => 'Sara@Example.com', 'body' => 'مرحباً', 'status' => Comment::APPROVED]);
    $hash = hash('sha256', 'sara@example.com');

    $this->get('/blog/'.$this->post->slug)->assertSee('<span class="qc-avatar"', false)->assertDontSee('gravatar.com', false);

    qcSettings(['avatars' => 'gravatar']);
    $this->get('/blog/'.$this->post->slug)->assertSee('https://www.gravatar.com/avatar/'.$hash.'?s=96&amp;d=identicon&amp;r=g', false);

    qcSettings(['avatars' => 'none']);
    $this->get('/blog/'.$this->post->slug)->assertDontSee('qc-avatar"', false)->assertSee('مرحباً');
});

it('emails new comments to the admin email when no alert address is set, unless alerts are off', function () {
    config(['mail.default' => 'array']);
    app(Settings::class)->set('general.admin_email', 'office@example.com');
    qcSettings(['per_minute' => 50]);
    $url = '/qalam-comments/'.$this->post->id;
    $messages = fn () => app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();

    $this->postJson($url, ['name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'سؤال', '_t' => qcToken()])->assertOk();

    expect($messages())->toHaveCount(1)
        ->and($messages()[0]->getEnvelope()->getRecipients()[0]->getAddress())->toBe('office@example.com');

    qcSettings(['notify' => false]);
    $this->postJson($url, ['name' => 'سارة', 'email' => 'sara@example.com', 'body' => 'سؤال آخر', '_t' => qcToken()])->assertOk();

    expect($messages())->toHaveCount(1);
});

it('links the privacy policy page under the comment form', function () {
    $page = Post::factory()->page()->published()->create(['slug' => 'privacy']);
    app(Settings::class)->set(PrivacyPage::KEY, $page->id);

    $this->get('/blog/'.$this->post->slug)->assertOk()->assertSee('href="'.e(PrivacyPage::url()).'" rel="privacy-policy"', false);
});
