<?php

use App\Core\Security\Secrets;
use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use QalamNewsletter\Filament\Resources\Subscribers\Pages\ListSubscribers;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Click;
use QalamNewsletter\Models\Open;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\SyncJob;
use QalamNewsletter\Models\Tag;
use QalamNewsletter\Sender;
use QalamNewsletter\Sync;
use QalamNewsletter\Tracking;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

const QNT_BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

const QNT_KEY = '0123456789abcdef'.'0123456789abcdef'.'-us21';

function qntPlugin(): QalamNewsletter\Plugin
{
    return app(PluginManager::class)->instance('qalam-newsletter');
}

function qntSettings(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-newsletter', array_merge((array) $settings->get('plugin.qalam-newsletter', []), $values));
}

function qntSentHtml(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($m) => (string) $m->getOriginalMessage()->getHtmlBody())->values()->all();
}

function qntLinks(string $html, string $prefix): array
{
    preg_match_all('~(?:href|src)="([^"]*'.preg_quote($prefix, '~').'[^"]*)"~', $html, $m);

    return array_map(fn (string $url) => html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1]);
}

function qntPath(string $url): string
{
    return (string) preg_replace('~^https?://[^/]+~', '', $url);
}

function qntSendCampaign(string $body): Campaign
{
    $campaign = Campaign::query()->create(['subject' => 'عدد ديسمبر', 'body' => $body, 'locale' => 'ar']);
    $sender = new Sender(qntPlugin());
    $sender->start($campaign);
    $sender->tick(50);

    return $campaign->fresh();
}

beforeEach(function () {
    config(['mail.default' => 'array', 'mail.from.address' => 'news@example.com']);
    Http::preventStrayRequests();
    expect(app(PluginManager::class)->activate('qalam-newsletter'))->toBe([]);
});

it('rewrites links through a signed redirect that only goes to the signed URL', function () {
    qntSettings(['tracking' => true]);
    $sara = Subscriber::query()->create(['email' => 'sara@example.com', 'status' => Subscriber::ACTIVE, 'locale' => 'ar']);
    $campaign = qntSendCampaign('<p><a href="https://example.com/offer?a=1&amp;b=2">العرض</a> <a href="mailto:hi@example.com">راسلنا</a></p>');

    $html = qntSentHtml()[0];
    $click = qntLinks($html, '/qalam-newsletter/c/')[0];
    expect($html)->toContain('href="mailto:hi')->not->toContain('href="https://example.com/offer')
        ->and($html)->toContain($sara->unsubscribeUrl());

    $this->get(qntPath($click), ['User-Agent' => QNT_BROWSER])
        ->assertRedirect('https://example.com/offer?a=1&b=2')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get(qntPath($click), ['User-Agent' => QNT_BROWSER])->assertStatus(302);

    expect(Click::query()->sole())->url->toBe('https://example.com/offer?a=1&b=2')->clicks->toBe(2)->subscriber_id->toBe($sara->id)
        ->and($campaign->stats())->toMatchArray(['clicks' => 1, 'click_rate' => 100.0, 'open_rate' => 100.0]);

    $path = qntPath($click);
    $tampered = [
        preg_replace('~\?u=.*$~', '?u='.rawurlencode('https://evil.example/phish'), $path),
        preg_replace('~/([0-9a-f]{64})\?~', '/'.str_repeat('0', 64).'?', $path),
        str_replace('/c/c/'.$campaign->id.'/'.$sara->id.'/', '/c/c/'.$campaign->id.'/'.($sara->id + 1).'/', $path),
        str_replace('/c/c/'.$campaign->id.'/', '/c/s/'.$campaign->id.'/', $path),
        preg_replace('~\?u=.*$~', '', $path),
    ];

    foreach ($tampered as $url) {
        expect($url)->not->toBe($path);
        $this->get($url, ['User-Agent' => QNT_BROWSER])->assertNotFound();
    }

    $script = Tracking::clickUrl(Tracking::CAMPAIGN, $campaign->id, $sara->id, 'javascript:alert(1)');
    $this->get(qntPath($script))->assertNotFound();
    expect(Click::query()->sole()->clicks)->toBe(2);
});

it('records the first open from the pixel, skipping bots and prefetches, and stores no IP', function () {
    qntSettings(['tracking' => true]);
    $sara = Subscriber::query()->create(['email' => 'sara@example.com', 'status' => Subscriber::ACTIVE]);
    Subscriber::query()->create(['email' => 'ali@example.com', 'status' => Subscriber::ACTIVE]);
    $campaign = qntSendCampaign('<p>مرحباً</p>');
    $pixel = qntPath(qntLinks(qntSentHtml()[0], '/qalam-newsletter/o/')[0]);

    $this->get($pixel, ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->assertOk();
    $this->get($pixel, ['User-Agent' => QNT_BROWSER, 'Sec-Purpose' => 'prefetch'])->assertOk();
    $this->get($pixel, ['User-Agent' => ''])->assertOk();
    expect(Open::query()->count())->toBe(0);

    $response = $this->get($pixel, ['User-Agent' => QNT_BROWSER]);
    $response->assertOk()->assertHeader('Content-Type', 'image/gif');
    expect($response->getContent())->toBe(Tracking::GIF)
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');

    $this->get($pixel, ['User-Agent' => QNT_BROWSER])->assertOk();
    expect(Open::query()->sole()->subscriber_id)->toBe($sara->id)
        ->and($campaign->stats())->toMatchArray(['opens' => 1, 'open_rate' => 50.0, 'click_rate' => 0.0])
        ->and(Tracking::summary(Tracking::CAMPAIGN, $campaign->id, 2))->toBe('فتحها 50% · نقر 0%');

    $this->get(str_replace('/'.$sara->id.'/', '/'.($sara->id + 1).'/', $pixel))->assertNotFound();

    foreach (['qalam_newsletter_opens', 'qalam_newsletter_clicks'] as $table) {
        expect(collect(Schema::getColumnListing($table))->filter(fn (string $c) => str_contains($c, 'ip') || str_contains($c, 'agent'))->all())->toBe([]);
    }
});

it('leaves emails untouched while tracking is off and shows the notice only when it is on', function () {
    $sara = Subscriber::query()->create(['email' => 'sara@example.com', 'status' => Subscriber::ACTIVE]);
    qntSendCampaign('<p><a href="https://example.com/x">x</a></p>');

    expect(qntSentHtml()[0])->toContain('href="https://example.com/x"')->not->toContain('/qalam-newsletter/o/');
    $this->get('/')->assertDontSee('نحسب فتح رسائلنا');

    $click = Tracking::clickUrl(Tracking::CAMPAIGN, 1, $sara->id, 'https://example.com/x');
    $this->get(qntPath($click), ['User-Agent' => QNT_BROWSER])->assertRedirect('https://example.com/x');
    expect(Click::query()->count())->toBe(0);

    qntSettings(['tracking' => true]);
    $this->get('/')->assertSee('نحسب فتح رسائلنا');
});

it('pushes subscribers to Mailchimp with the member hash and tags', function () {
    qntSettings(['mailchimp_api_key' => Secrets::encrypt(QNT_KEY), 'mailchimp_audience' => 'abc123']);
    Http::fake(['https://us21.api.mailchimp.com/*' => Http::response(['id' => 'x'], 200)]);
    $vip = Tag::query()->create(['name' => 'VIP']);
    $offers = Tag::query()->create(['name' => 'عروض']);

    Subscriber::query()->create(['email' => 'pending@example.com', 'status' => Subscriber::PENDING]);
    $sara = Subscriber::query()->create(['email' => 'Sara@Example.com', 'name' => 'سارة', 'status' => Subscriber::PENDING, 'locale' => 'ar']);
    $sara->tags()->attach([$vip->id, $offers->id]);
    expect(SyncJob::query()->count())->toBe(0);

    $sara->activate();
    $sara->tags()->detach($offers->id);
    expect(SyncJob::query()->count())->toBe(1)
        ->and(Sync::memberHash(' Sara@EXAMPLE.com '))->toBe(md5('sara@example.com'));

    expect((new Sync(qntPlugin()))->run())->toBe(1)->and(SyncJob::query()->count())->toBe(0);

    $hash = md5('sara@example.com');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && $r->url() === 'https://us21.api.mailchimp.com/3.0/lists/abc123/members/'.$hash
        && $r['email_address'] === 'sara@example.com' && $r['status'] === 'subscribed' && $r['status_if_new'] === 'subscribed'
        && $r['merge_fields'] === ['FNAME' => 'سارة'] && $r['language'] === 'ar'
        && $r->hasHeader('Authorization', 'Basic '.base64_encode('qalam:'.QNT_KEY)));
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === 'https://us21.api.mailchimp.com/3.0/lists/abc123/members/'.$hash.'/tags'
        && $r['tags'] === [['name' => 'VIP', 'status' => 'active'], ['name' => 'عروض', 'status' => 'inactive']]);
    Http::assertSentCount(2);

    $sara->unsubscribe();
    (new Sync(qntPlugin()))->run();
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['status'] === 'unsubscribed');
});

it('retries failed Mailchimp pushes later and gives up on refused ones', function () {
    qntSettings(['mailchimp_api_key' => Secrets::encrypt(QNT_KEY), 'mailchimp_audience' => 'abc123']);
    Http::fake(['https://us21.api.mailchimp.com/*' => Http::sequence()
        ->push(['title' => 'Server Error'], 500)
        ->push(['id' => 'x'], 200)
        ->push(['detail' => 'Invalid Resource'], 400)]);

    $sara = Subscriber::query()->create(['email' => 'sara@example.com', 'status' => Subscriber::ACTIVE]);
    $sync = new Sync(qntPlugin());

    expect($sync->run())->toBe(0);
    $job = SyncJob::query()->sole();
    expect($job->attempts)->toBe(1)->and($job->failed_at)->toBeNull()->and($job->last_error)->toContain('500')
        ->and($job->available_at->isFuture())->toBeTrue();

    expect($sync->run())->toBe(0);
    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    expect($sync->run())->toBe(1)->and(SyncJob::query()->count())->toBe(0);

    Subscriber::query()->create(['email' => 'bad@example.com', 'status' => Subscriber::ACTIVE]);
    expect($sync->run())->toBe(0)
        ->and(SyncJob::query()->sole())->failed_at->not->toBeNull()->attempts->toBe(1)
        ->and(SyncJob::query()->sole()->last_error)->toContain('Invalid Resource');
});

it('tests the Mailchimp connection and syncs everyone on demand', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    expect((new Sync(qntPlugin()))->testConnection()['ok'])->toBeFalse();

    qntSettings(['mailchimp_api_key' => Secrets::encrypt(QNT_KEY), 'mailchimp_audience' => 'abc123']);
    Http::fake([
        'https://us21.api.mailchimp.com/3.0/lists/abc123?*' => Http::response(['id' => 'abc123', 'name' => 'قراء المدونة', 'stats' => ['member_count' => 42]]),
        'https://us21.api.mailchimp.com/*' => Http::response(['id' => 'x']),
    ]);

    expect((new Sync(qntPlugin()))->testConnection())->toBe(['ok' => true, 'message' => 'تم الاتصال بجمهور «قراء المدونة» (42 عضو).']);

    Subscriber::query()->create(['email' => 'a@example.com', 'status' => Subscriber::ACTIVE]);
    Subscriber::query()->create(['email' => 'b@example.com', 'status' => Subscriber::UNSUBSCRIBED]);
    Subscriber::query()->create(['email' => 'c@example.com', 'status' => Subscriber::PENDING]);
    SyncJob::query()->delete();

    Livewire::test(ListSubscribers::class)->callAction('mailchimp_sync')->assertHasNoActionErrors();

    expect(SyncJob::query()->count())->toBe(0);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), md5('a@example.com')));
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), md5('b@example.com')) && $r['status'] === 'unsubscribed');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), md5('c@example.com')));
});

it('signs webhook calls over the timestamp and body, and only calls public HTTPS addresses', function () {
    qntSettings(['webhook_url' => 'https://93.184.215.14/hooks/qalam', 'webhook_secret' => Secrets::encrypt('whsec-test')]);
    Http::fake(['93.184.215.14/*' => Http::response(['ok' => true])]);
    $vip = Tag::query()->create(['name' => 'VIP']);

    $sara = Subscriber::query()->create(['email' => 'sara@example.com', 'name' => 'سارة', 'status' => Subscriber::PENDING]);
    $sara->tags()->attach($vip->id);
    $sara->activate();
    $sara->tags()->detach($vip->id);

    expect((new Sync(qntPlugin()))->run())->toBe(2);

    Http::assertSent(function (Request $r) {
        $timestamp = $r->header('X-Qalam-Timestamp')[0] ?? '';
        $payload = json_decode($r->body(), true);

        return $r->url() === 'https://93.184.215.14/hooks/qalam'
            && $r->header('X-Qalam-Signature')[0] === 'sha256='.hash_hmac('sha256', $timestamp.'.'.$r->body(), 'whsec-test')
            && $payload['event'] === 'subscriber.confirmed'
            && $payload['subscriber'] === ['email' => 'sara@example.com', 'name' => 'سارة', 'locale' => null, 'status' => 'active', 'tags' => ['VIP']];
    });
    Http::assertSent(fn (Request $r) => json_decode($r->body(), true)['event'] === 'subscriber.tag_removed' && json_decode($r->body(), true)['tag'] === 'VIP');
    expect(Sync::sign('1700000000', '{"a":1}', 'k'))->toBe('sha256='.hash_hmac('sha256', '1700000000.{"a":1}', 'k'));

    qntSettings(['webhook_url' => 'https://127.0.0.1/hook']);
    $sara->unsubscribe();
    expect((new Sync(qntPlugin()))->run())->toBe(0)
        ->and(SyncJob::query()->sole()->failed_at)->not->toBeNull();
    Http::assertSentCount(2);
});

it('refuses webhook addresses in shared, benchmark and NAT64 ranges', function () {
    expect(\QalamNewsletter\Sync::allowed('https://100.64.0.1/hook'))->toBeFalse()
        ->and(\QalamNewsletter\Sync::allowed('https://198.18.0.5/hook'))->toBeFalse()
        ->and(\QalamNewsletter\Sync::allowed('https://[64:ff9b::7f00:1]/hook'))->toBeFalse()
        ->and(\QalamNewsletter\Sync::allowed('https://8.8.8.8/hook'))->toBeTrue();
});
