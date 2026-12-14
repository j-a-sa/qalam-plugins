<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamPush\Encryption;
use QalamPush\Filament\Resources\Messages\Pages\CreateMessage;
use QalamPush\Models\Message;
use QalamPush\Models\Subscription;
use QalamPush\Sender;
use QalamPush\Vapid;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-push'))->toBe([]);
});

function qpBrowser(): array
{
    $key = Vapid::newKey();

    return ['key' => $key, 'p256dh' => Vapid::b64(Vapid::point($key)), 'auth' => Vapid::b64(random_bytes(16))];
}

function qpSubscribe(string $endpoint, array $browser, string $locale = 'ar', string $ip = '10.1.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/qalam-push/subscribe', ['endpoint' => $endpoint, 'keys' => ['p256dh' => $browser['p256dh'], 'auth' => $browser['auth']], 'locale' => $locale]);
}

function qpDecrypt(string $body, array $browser): string
{
    $salt = substr($body, 0, 16);
    $length = ord($body[20]);
    $sender = substr($body, 21, $length);
    $record = substr($body, 21 + $length);
    $receiver = Vapid::unb64($browser['p256dh']);
    $shared = openssl_pkey_derive(Vapid::publicFromPoint($sender), $browser['key']);
    $prk = hash_hmac('sha256', $shared, Vapid::unb64($browser['auth']), true);
    $ikm = hash_hmac('sha256', "WebPush: info\0".$receiver.$sender."\x01", $prk, true);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $key = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
    $plain = openssl_decrypt(substr($record, 0, -16), 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, substr($record, -16));

    expect($plain)->not->toBeFalse()->and(substr($plain, -1))->toBe("\x02")->and(unpack('N', substr($body, 16, 4))[1])->toBe(4096)->and($length)->toBe(65);

    return substr($plain, 0, -1);
}

function qpRawToDer(string $raw): string
{
    $int = function (string $part) {
        $part = ltrim($part, "\0");
        $part = ord($part[0]) > 0x7F ? "\0".$part : $part;

        return "\x02".chr(strlen($part)).$part;
    };
    $body = $int(substr($raw, 0, 32)).$int(substr($raw, 32));

    return "\x30".chr(strlen($body)).$body;
}

it('creates its own keys, keeps the private key encrypted and serves the worker and the prompt', function () {
    $stored = app(Settings::class)->get(Vapid::SETTING);

    expect(Vapid::publicKey())->not->toBeNull()
        ->and(strlen(Vapid::unb64(Vapid::publicKey())))->toBe(65)
        ->and(Vapid::privateKey())->toBeInstanceOf(OpenSSLAsymmetricKey::class)
        ->and((string) $stored['private'])->not->toContain('PRIVATE KEY');

    $public = Vapid::publicKey();
    app(PluginManager::class)->deactivate('qalam-push');
    app(PluginManager::class)->activate('qalam-push');
    expect(Vapid::publicKey())->toBe($public);

    $this->get('/qalam-push/sw.js')->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/')
        ->assertSee("addEventListener('push'", false)
        ->assertSee('openWindow', false);

    $this->get('/')->assertOk()->assertSee('id="qalam-push"', false)->assertSee($public, false)->assertSee('هل تريد أن نخبرك بالمقالات الجديدة والعروض؟');

    app(Settings::class)->set('plugin.qalam-push', ['prompt' => false]);
    app(\App\Core\Cache\PageCache::class)->flush();
    $this->get('/')->assertOk()->assertDontSee('id="qalam-push"', false);
});

it('accepts only real push services and valid keys, and lets a browser unsubscribe', function () {
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    $browser = qpBrowser();

    qpSubscribe('https://evil.example.com/push/abc', $browser)->assertStatus(422);
    qpSubscribe('http://fcm.googleapis.com/fcm/send/abc', $browser)->assertStatus(422);
    qpSubscribe('https://127.0.0.1/fcm/send/abc', $browser)->assertStatus(422);
    qpSubscribe('https://fcm.googleapis.com.evil.example.com/x', $browser)->assertStatus(422);
    qpSubscribe('https://fcm.googleapis.com:8443/fcm/send/abc', $browser)->assertStatus(422);
    qpSubscribe('https://fcm.googleapis.com/fcm/send/abc', ['p256dh' => 'short', 'auth' => $browser['auth']])->assertStatus(422);
    expect(Subscription::query()->count())->toBe(0);

    qpSubscribe('https://fcm.googleapis.com/fcm/send/abc', $browser)->assertOk()->assertJson(['ok' => true]);
    qpSubscribe('https://fcm.googleapis.com/fcm/send/abc', $browser, 'en')->assertOk();
    qpSubscribe('https://wns2-par02p.notify.windows.com/w/?token=x', qpBrowser())->assertOk();
    qpSubscribe('https://web.push.apple.com/QGq', qpBrowser(), 'fr')->assertOk();

    expect(Subscription::query()->count())->toBe(3)
        ->and(Subscription::query()->where('endpoint_hash', Subscription::hash('https://fcm.googleapis.com/fcm/send/abc'))->value('locale'))->toBe('en')
        ->and(Subscription::query()->where('endpoint_hash', Subscription::hash('https://web.push.apple.com/QGq'))->value('locale'))->toBeNull();

    $this->postJson('/qalam-push/unsubscribe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])->assertOk();
    expect(Subscription::query()->count())->toBe(2);

    foreach (range(1, 10) as $i) {
        qpSubscribe('https://fcm.googleapis.com/fcm/send/flood'.$i, qpBrowser(), 'ar', '10.9.9.9');
    }

    qpSubscribe('https://fcm.googleapis.com/fcm/send/flood11', qpBrowser(), 'ar', '10.9.9.9')->assertStatus(429);
});

it('encrypts the payload so only the subscribed browser can read it', function () {
    $browser = qpBrowser();
    $body = Encryption::encrypt('{"title":"مرحباً"}', $browser['p256dh'], $browser['auth']);

    expect(qpDecrypt($body, $browser))->toBe('{"title":"مرحباً"}')
        ->and(Encryption::encrypt('x', $browser['p256dh'], $browser['auth']))->not->toBe(Encryption::encrypt('x', $browser['p256dh'], $browser['auth']));

    expect(fn () => Encryption::encrypt('x', Vapid::b64(str_repeat("\x04", 65)), $browser['auth']))->toThrow(RuntimeException::class);
});

it('signs each request with a VAPID token for the push service', function () {
    $header = Vapid::header('https://fcm.googleapis.com/fcm/send/abc', 'mailto:owner@site.sa');

    expect($header)->toMatch('/^vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=[\w-]+$/');
    preg_match('/t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)/', $header, $m);
    $claims = json_decode(Vapid::unb64($m[2]), true);

    expect(json_decode(Vapid::unb64($m[1]), true))->toBe(['typ' => 'JWT', 'alg' => 'ES256'])
        ->and($claims['aud'])->toBe('https://fcm.googleapis.com')
        ->and($claims['sub'])->toBe('mailto:owner@site.sa')
        ->and($claims['exp'])->toBeGreaterThan(time() + 3600)->toBeLessThanOrEqual(time() + 86400)
        ->and($m[4])->toBe(Vapid::publicKey())
        ->and(strlen(Vapid::unb64($m[3])))->toBe(64)
        ->and(openssl_verify($m[1].'.'.$m[2], qpRawToDer(Vapid::unb64($m[3])), Vapid::publicFromPoint(Vapid::unb64($m[4])), OPENSSL_ALGO_SHA256))->toBe(1);

    config(['mail.from.address' => 'hello@example.com']);
    expect(Sender::subject(null))->toBe('https://example.com');
    config(['mail.from.address' => 'news@site.sa']);
    expect(Sender::subject(null))->toBe('mailto:news@site.sa')->and(Sender::subject('team@site.sa'))->toBe('mailto:team@site.sa');
});

it('sends to every subscriber, counts deliveries and drops subscriptions the service has ended', function () {
    $browsers = ['https://fcm.googleapis.com/fcm/send/one' => qpBrowser(), 'https://updates.push.services.mozilla.com/wpush/v2/gone' => qpBrowser(), 'https://fcm.googleapis.com/fcm/send/en' => qpBrowser()];

    foreach ($browsers as $endpoint => $browser) {
        qpSubscribe($endpoint, $browser, str_ends_with($endpoint, '/en') ? 'en' : 'ar');
    }

    $down = false;
    Http::fake(function (HttpRequest $request) use (&$down) {
        return Http::response('', $down ? 500 : (str_contains($request->url(), 'mozilla') ? 410 : 201));
    });

    $message = Sender::queue('عرض نهاية الأسبوع', 'خصم ٢٠٪ على كل شيء', 'https://site.sa/store');
    expect(Sender::run())->toBe(1);

    $message->refresh();
    expect($message->status)->toBe('sent')->and($message->sent_count)->toBe(2)->and($message->failed_count)->toBe(1)
        ->and(Subscription::query()->count())->toBe(2);

    Http::assertSentCount(3);
    Http::assertSent(function (HttpRequest $request) use ($browsers) {
        if ($request->url() !== 'https://fcm.googleapis.com/fcm/send/one') {
            return false;
        }

        $data = json_decode(qpDecrypt($request->body(), $browsers['https://fcm.googleapis.com/fcm/send/one']), true);

        return $request->hasHeader('Content-Encoding', 'aes128gcm') && $request->hasHeader('TTL', '86400')
            && str_starts_with($request->header('Authorization')[0], 'vapid t=')
            && $data['title'] === 'عرض نهاية الأسبوع' && $data['url'] === 'https://site.sa/store' && str_starts_with($data['tag'], 'qalam-push-');
    });

    $down = true;
    Sender::queue('مرة أخرى', null, null);
    Sender::run();
    expect(Subscription::query()->sum('failures'))->toBe(2)->and(Subscription::query()->count())->toBe(2);
});

it('notifies subscribers of a new post once, in its language, and only when switched on', function () {
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    qpSubscribe('https://fcm.googleapis.com/fcm/send/ar', qpBrowser(), 'ar');
    qpSubscribe('https://fcm.googleapis.com/fcm/send/en', qpBrowser(), 'en');
    Http::fake(['*' => Http::response('', 201)]);

    $post = Post::factory()->published()->create(['title' => 'مقالة جديدة عن الادخار', 'locale' => 'ar']);
    Sender::run();

    $message = Message::query()->where('post_id', $post->id)->first();
    expect($message)->not->toBeNull()->and($message->locale)->toBe('ar')->and($message->sent_count)->toBe(1)->and($message->url)->toContain('/');

    $post->update(['title' => 'عنوان معدّل']);
    $post->update(['status' => 'draft']);
    $post->update(['status' => Post::PUBLISHED]);
    expect(Message::query()->where('post_id', $post->id)->count())->toBe(1);

    Post::factory()->published()->page()->create(['title' => 'صفحة']);
    app(Settings::class)->set('plugin.qalam-push', ['auto_posts' => false]);
    Post::factory()->published()->create(['title' => 'مقالة صامتة']);

    expect(Message::query()->count())->toBe(1);
});

it('lets editors send a notification from the dashboard and keeps it from authors', function () {
    qpSubscribe('https://fcm.googleapis.com/fcm/send/admin', qpBrowser());
    Http::fake(['*' => Http::response('', 201)]);
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/qalam-push')->assertOk()->assertSee('مشترك واحد');
    $this->actingAs($admin)->get('/admin/qalam-push/create')->assertOk()->assertSee('سيصل إلى مشترك واحد');

    $this->actingAs($admin);
    Livewire::test(CreateMessage::class)
        ->fillForm(['title' => 'تخفيضات اليوم', 'body' => 'لا تفوّتها', 'url' => 'https://site.sa/sale'])
        ->call('create')->assertHasNoFormErrors();
    Sender::run();

    expect(Message::query()->where('title', 'تخفيضات اليوم')->value('sent_count'))->toBe(1);
    $this->get('/admin/qalam-push')->assertOk()->assertSee('تخفيضات اليوم')->assertSee('إرسال يدوي');

    Livewire::test(CreateMessage::class)->fillForm(['title' => '', 'url' => 'javascript:alert(1)'])->call('create')->assertHasFormErrors(['title' => 'required', 'url']);

    expect($this->actingAs(User::factory()->role('author')->create())->get('/admin/qalam-push')->status())->toBeIn([302, 403]);
});
