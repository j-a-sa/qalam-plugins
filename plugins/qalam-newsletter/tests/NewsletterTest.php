<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use QalamNewsletter\Filament\Resources\Campaigns\CampaignResource;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Sender;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qnToken(int $ago = 30): string
{
    return Crypt::encryptString((string) (now()->timestamp - $ago));
}

function qnSettings(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-newsletter', array_merge((array) $settings->get('plugin.qalam-newsletter', []), $values));
}

beforeEach(function () {
    config(['mail.default' => 'array', 'mail.from.address' => 'news@example.com']);
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
});

function qnMessages(): \Illuminate\Support\Collection
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
}

it('shows the signup form in the footer and as an editor block', function () {
    $post = Post::factory()->published()->create([
        'content' => ['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'qalam-newsletter', 'config' => ['title' => 'نشرة المطورين']]]]],
    ]);

    $this->get('/blog/'.$post->slug)->assertOk()
        ->assertSee('نشرة المطورين')
        ->assertSee('اشترك في نشرتنا البريدية')
        ->assertSee('/qalam-newsletter/subscribe', false);
});

it('confirms subscriptions by email and lets readers unsubscribe', function () {
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'Sara@Example.com', 'locale' => 'ar', '_t' => qnToken()])
        ->assertOk()->assertJson(['ok' => true]);

    $subscriber = Subscriber::query()->sole();
    expect($subscriber->status)->toBe(Subscriber::PENDING)->and($subscriber->email)->toBe('sara@example.com');

    $mail = qnMessages()->sole()->getOriginalMessage();
    expect($mail->getTo()[0]->getAddress())->toBe('sara@example.com')
        ->and($mail->getHtmlBody())->toContain($subscriber->confirmUrl());

    $this->get('/qalam-newsletter/confirm/'.$subscriber->token)->assertOk()->assertSee('تأكيد الاشتراك')->assertSee($subscriber->confirmUrl(), false);
    expect($subscriber->fresh()->status)->toBe(Subscriber::PENDING);

    $this->post('/qalam-newsletter/confirm/'.$subscriber->token)->assertOk()->assertSee('تم تأكيد اشتراكك');
    expect($subscriber->fresh()->status)->toBe(Subscriber::ACTIVE);
    $this->get('/qalam-newsletter/confirm/'.$subscriber->token)->assertOk()->assertSee('تم تأكيد اشتراكك');

    $this->get('/qalam-newsletter/unsubscribe/'.$subscriber->token)->assertOk()->assertSee('sara@example.com');
    $this->post('/qalam-newsletter/unsubscribe/'.$subscriber->token, ['List-Unsubscribe' => 'One-Click'])->assertOk();
    expect($subscriber->fresh()->status)->toBe(Subscriber::UNSUBSCRIBED);

    $this->get('/qalam-newsletter/confirm/'.str_repeat('x', 48))->assertNotFound();
});

it('skips bots and subscribes directly without double opt-in', function () {
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'bot@example.com', '_t' => qnToken(0)])->assertOk();
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'bot2@example.com', '_website' => 'x', '_t' => qnToken()])->assertOk();
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'bad', '_t' => qnToken()])->assertStatus(422);
    expect(Subscriber::query()->count())->toBe(0);

    qnSettings(['double_optin' => false]);
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'ali@example.com', '_t' => qnToken()])->assertOk()->assertJson(['message' => 'تم اشتراكك، شكراً لك!']);
    expect(Subscriber::query()->sole()->status)->toBe(Subscriber::ACTIVE)->and(qnMessages())->toHaveCount(0);
});

it('sends campaigns in batches with unsubscribe headers', function () {
    qnSettings(['per_minute' => 2]);
    Subscriber::query()->create(['email' => 'a@example.com', 'name' => 'سارة', 'status' => Subscriber::ACTIVE, 'locale' => 'ar']);
    Subscriber::query()->create(['email' => 'b@example.com', 'status' => Subscriber::ACTIVE, 'locale' => 'ar']);
    Subscriber::query()->create(['email' => 'c@example.com', 'status' => Subscriber::ACTIVE]);
    Subscriber::query()->create(['email' => 'd@example.com', 'status' => Subscriber::ACTIVE, 'locale' => 'en']);
    Subscriber::query()->create(['email' => 'e@example.com', 'status' => Subscriber::UNSUBSCRIBED, 'locale' => 'ar']);

    $campaign = Campaign::query()->create(['subject' => 'عدد نوفمبر', 'body' => '<p>مرحباً {name}</p><p><a href="/blog/x">رابط</a></p>', 'locale' => 'ar']);
    $plugin = app(PluginManager::class)->instance('qalam-newsletter');
    (new Sender($plugin))->start($campaign);
    expect($campaign->fresh()->recipients)->toBe(3);

    expect((new Sender($plugin))->tick())->toBe(2);
    expect($campaign->fresh()->status)->toBe(Campaign::SENDING);
    expect((new Sender($plugin))->tick())->toBe(1);
    expect($campaign->fresh())->status->toBe(Campaign::SENT)->sent_count->toBe(3);

    $first = qnMessages()->first()->getOriginalMessage();
    expect($first->getHtmlBody())->toContain('مرحباً سارة')->toContain('href="'.url('/blog/x').'"')
        ->and($first->getHeaders()->get('List-Unsubscribe')->getBodyAsString())->toContain('/qalam-newsletter/unsubscribe/');
    expect(qnMessages()->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->all())->toBe(['a@example.com', 'b@example.com', 'c@example.com']);
});

it('starts scheduled campaigns and drafts one for new posts', function () {
    Subscriber::query()->create(['email' => 'a@example.com', 'status' => Subscriber::ACTIVE]);
    $campaign = Campaign::query()->create(['subject' => 'لاحقاً', 'body' => '<p>x</p>', 'status' => Campaign::SCHEDULED, 'scheduled_at' => now()->subMinute()]);
    (new Sender(app(PluginManager::class)->instance('qalam-newsletter')))->tick();
    expect($campaign->fresh()->status)->toBe(Campaign::SENT);

    qnSettings(['auto_draft' => true]);
    $post = Post::factory()->published()->create(['title' => 'مقال جديد']);
    expect(Campaign::query()->where('subject', 'مقال جديد')->where('status', Campaign::DRAFT)->exists())->toBeTrue();

    $this->actingAs(User::factory()->role('admin')->create());
    expect(CampaignResource::canViewAny())->toBeTrue()->and(CampaignResource::canEdit($campaign->fresh()))->toBeFalse();
});

it('sends at most one confirmation per address every 10 minutes', function () {
    foreach (range(1, 3) as $i) {
        $this->postJson('/qalam-newsletter/subscribe', ['email' => 'victim@example.com', '_t' => qnToken()])->assertOk()->assertJson(['ok' => true]);
    }

    expect(qnMessages())->toHaveCount(1);
    $this->travel(11)->minutes();
    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'victim@example.com', '_t' => qnToken()])->assertOk();
    expect(qnMessages())->toHaveCount(2);
});

it('keeps confirm and unsubscribe links out of analytics and referrers', function () {
    $subscriber = Subscriber::query()->create(['email' => 'sara@example.com', 'status' => Subscriber::PENDING]);

    $this->get('/qalam-newsletter/unsubscribe/'.$subscriber->token)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    expect(request()->attributes->get('qalam.sensitive'))->toBeTrue();
    $this->get('/qalam-newsletter/confirm/'.$subscriber->token)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
});

it('keeps an unsubscribed address unsubscribed when someone resubmits it', function () {
    qnSettings(['double_optin' => false]);
    $subscriber = Subscriber::query()->create(['email' => 'gone@example.com', 'status' => Subscriber::UNSUBSCRIBED, 'confirmed_at' => now()->subYear()]);
    $subscriber->forceFill(['created_at' => now()->subDays(30)])->save();

    $this->postJson('/qalam-newsletter/subscribe', ['email' => 'gone@example.com', '_t' => qnToken()])->assertOk();

    expect($subscriber->fresh()->status)->toBe(Subscriber::UNSUBSCRIBED);

    $this->artisan('schedule:run');
    expect(Subscriber::query()->where('email', 'gone@example.com')->exists())->toBeTrue();
});
