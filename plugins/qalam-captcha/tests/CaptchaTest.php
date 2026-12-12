<?php

use App\Core\Settings\Settings;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use QalamCaptcha\Art\Painter;
use QalamCaptcha\Captcha;
use QalamCaptcha\Providers\ProofOfWork;
use QalamCaptcha\Providers\QuestionProvider;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-captcha'))->toBe([]);
});

function qcSet(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-captcha', array_merge((array) $settings->get('plugin.qalam-captcha', []), $values));
}

function qcCaptcha(): Captcha
{
    return app(PluginManager::class)->instance('qalam-captcha')->captcha();
}

function qcRequest(array $data): Request
{
    return Request::create('/x', 'POST', $data, [], [], ['REMOTE_ADDR' => '203.0.113.9']);
}

function qcSolve(array $ch): string
{
    for ($n = 0; $n <= $ch['maxnumber']; $n++) {
        if (hash('sha256', $ch['salt'].$n) === $ch['challenge']) {
            return base64_encode(json_encode(['algorithm' => $ch['algorithm'], 'challenge' => $ch['challenge'], 'number' => $n, 'salt' => $ch['salt'], 'signature' => $ch['signature']]));
        }
    }

    throw new RuntimeException('unsolved');
}

function qcVerify(array $data, string $context = 'forms'): mixed
{
    return Hooks::applyFilters('captcha.verify', null, qcRequest($data), $context);
}

it('renders the widget for protected contexts only', function () {
    $html = Hooks::applyFilters('captcha.widget', '', 'forms');

    expect($html)->toContain('data-qalam-captcha=')
        ->and($html)->toContain('/qalam-captcha/captcha.js?v='.substr(md5_file(base_path('plugins/qalam-captcha/resources/captcha.js')), 0, 10).'"')
        ->and($html)->toContain('&quot;provider&quot;:&quot;pow&quot;')
        ->and(Hooks::applyFilters('captcha.widget', '', 'newsletter'))->toBe('')
        ->and(qcVerify([], 'newsletter'))->toBeNull();

    qcSet(['protect_forms' => false]);
    expect(Hooks::applyFilters('captcha.widget', '', 'forms'))->toBe('')
        ->and(Hooks::applyFilters('captcha.widget', '', 'something-else'))->not->toBe('');
});

it('stays out of the way while an outside provider has no keys', function () {
    qcSet(['provider' => 'turnstile']);

    expect(Hooks::applyFilters('captcha.widget', '', 'forms'))->toBe('')
        ->and(qcVerify([]))->toBeNull();

    qcSet(['turnstile_site_key' => '1x00000000000000000000AA', 'turnstile_secret' => 'enc:'.Crypt::encryptString('secret')]);
    expect(Hooks::applyFilters('captcha.widget', '', 'forms'))->toContain('1x00000000000000000000AA')->not->toContain('secret');
});

it('serves the script and proof-of-work challenges without caching them', function () {
    $this->get('/qalam-captcha/captcha.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8');

    $response = $this->getJson('/qalam-captcha/challenge')->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json())->toHaveKeys(['algorithm', 'challenge', 'salt', 'maxnumber', 'signature'])
        ->and($response->json('maxnumber'))->toBe(150000);
});

it('accepts a solved proof of work once and refuses tampering, expiry and replays', function () {
    $ch = $this->getJson('/qalam-captcha/challenge')->json();
    $payload = qcSolve($ch);

    expect(qcVerify([]))->toBe(__('qalam-captcha::messages.missing'))
        ->and(qcVerify(['qalam_captcha' => $payload]))->toBeTrue()
        ->and(qcVerify(['qalam_captcha' => $payload]))->toBe(__('qalam-captcha::messages.failed'));

    $forged = json_decode(base64_decode(qcSolve($ch = $this->getJson('/qalam-captcha/challenge')->json())), true);
    $forged['signature'] = str_repeat('0', 64);
    expect(qcVerify(['qalam_captcha' => base64_encode(json_encode($forged))]))->toBe(__('qalam-captcha::messages.failed'));

    $this->travel(11)->minutes();
    expect(qcVerify(['qalam_captcha' => qcSolve($ch)]))->toBe(__('qalam-captcha::messages.failed'));
});

it('checks image and sum answers once, accepting Arabic digits', function () {
    qcSet(['provider' => 'image']);
    $provider = new class(qcCaptcha()) extends QuestionProvider
    {
        protected function question(): array
        {
            return ['4827', '4827'];
        }

        protected function numeric(): bool
        {
            return true;
        }
    };

    $ch = $provider->challenge();
    expect($ch['image'])->toStartWith('data:image/')
        ->and($provider->verify(qcRequest(['qalam_captcha_id' => $ch['id'], 'qalam_captcha_answer' => '٤٨ ٢٧']), 'forms'))->toBe('passed')
        ->and($provider->verify(qcRequest(['qalam_captcha_id' => $ch['id'], 'qalam_captcha_answer' => '4827']), 'forms'))->toBe('failed');

    $ch = $provider->challenge();
    expect($provider->verify(qcRequest(['qalam_captcha_id' => $ch['id'], 'qalam_captcha_answer' => '1111']), 'forms'))->toBe('failed')
        ->and($provider->verify(qcRequest(['qalam_captcha_id' => $ch['id'], 'qalam_captcha_answer' => '4827']), 'forms'))->toBe('failed');

    $this->getJson('/qalam-captcha/challenge')->assertOk()->assertJsonStructure(['id', 'image']);
    qcSet(['provider' => 'math', 'math_level' => 'hard']);
    $this->getJson('/qalam-captcha/challenge')->assertOk()->assertJsonStructure(['id', 'image']);
    expect(Painter::dataUri('7×8=?'))->toStartWith('data:image/');
});

it('verifies Turnstile with the action of the form', function () {
    qcSet(['provider' => 'turnstile', 'turnstile_site_key' => 'site', 'turnstile_secret' => 'enc:'.Crypt::encryptString('secret')]);
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
        ->push(['success' => true, 'action' => 'qalam_forms'])
        ->push(['success' => true, 'action' => 'qalam_comments'])
        ->push(['success' => false])]);

    expect(qcVerify(['cf-turnstile-response' => 'token']))->toBeTrue()
        ->and(qcVerify(['cf-turnstile-response' => 'token']))->toBe(__('qalam-captcha::messages.failed'))
        ->and(qcVerify(['cf-turnstile-response' => 'token']))->toBe(__('qalam-captcha::messages.failed'));

    Http::assertSent(fn ($request) => $request['secret'] === 'secret' && $request['response'] === 'token' && $request['remoteip'] === '203.0.113.9');
});

it('fails closed when the service is unreachable unless told otherwise', function () {
    qcSet(['provider' => 'hcaptcha', 'hcaptcha_site_key' => 'site', 'hcaptcha_secret' => 'enc:'.Crypt::encryptString('secret')]);
    Http::fake(fn () => throw new ConnectionException('down'));

    expect(qcVerify(['h-captcha-response' => 'token']))->toBe(__('qalam-captcha::messages.unavailable'));

    qcSet(['fail_open' => true]);
    expect(qcVerify(['h-captcha-response' => 'token']))->toBeTrue();
});

it('refuses everything when a saved secret can no longer be decrypted', function () {
    qcSet(['provider' => 'recaptcha_v2', 'recaptcha_site_key' => 'site', 'recaptcha_secret' => 'enc:broken']);
    Http::fake();

    expect(Hooks::applyFilters('captcha.widget', '', 'forms'))->toContain('site')
        ->and(qcVerify(['g-recaptcha-response' => 'token']))->toBe(__('qalam-captcha::messages.unavailable'));
    Http::assertNothingSent();
});

it('applies the reCAPTCHA v3 score and action', function () {
    qcSet(['provider' => 'recaptcha_v3', 'recaptcha_site_key' => 'site', 'recaptcha_secret' => 'enc:'.Crypt::encryptString('secret'), 'recaptcha_score' => 0.7]);
    Http::fake(['www.google.com/*' => Http::sequence()
        ->push(['success' => true, 'score' => 0.9, 'action' => 'qalam_members_join'])
        ->push(['success' => true, 'score' => 0.3, 'action' => 'qalam_members_join'])
        ->push(['success' => true, 'score' => 0.9, 'action' => 'qalam_forms'])]);

    expect(qcVerify(['g-recaptcha-response' => 't'], 'members.join'))->toBeTrue()
        ->and(qcVerify(['g-recaptcha-response' => 't'], 'members.join'))->toBe(__('qalam-captcha::messages.failed'))
        ->and(qcVerify(['g-recaptcha-response' => 't'], 'members.join'))->toBe(__('qalam-captcha::messages.failed'));
});

it('protects Qalam Forms in place of its own Turnstile', function () {
    if (! app(PluginManager::class)->manifest('qalam-forms')) {
        $this->markTestSkipped('qalam-forms is not installed');
    }

    expect(app(PluginManager::class)->activate('qalam-forms'))->toBe([]);
    $form = \QalamForms\Models\Form::query()->where('slug', 'contact')->firstOrFail();
    $html = (new \QalamForms\FormRenderer(app(PluginManager::class)->instance('qalam-forms')))->render($form);

    expect($html)->toContain('data-qalam-captcha=')->not->toContain('cf-turnstile');

    $data = ['name' => 'سارة', 'email' => 'sara@example.com', 'message' => 'مرحباً', '_t' => Crypt::encryptString((string) (now()->timestamp - 10))];
    $this->postJson('/qalam-forms/contact', $data)->assertStatus(422)->assertJson(['ok' => false, 'message' => __('qalam-captcha::messages.missing')]);

    $ch = $this->getJson('/qalam-captcha/challenge')->json();
    $this->postJson('/qalam-forms/contact', $data + ['qalam_captcha' => qcSolve($ch)])->assertOk()->assertJson(['ok' => true]);
});

it('refuses an expired or altered image challenge and keeps nothing until an answer arrives', function () {
    qcSet(['provider' => 'image']);
    $provider = new class(qcCaptcha()) extends QuestionProvider
    {
        protected function question(): array
        {
            return ['4827', '4827'];
        }

        protected function numeric(): bool
        {
            return true;
        }
    };

    $ch = $provider->challenge();
    [$nonce, $expires, $signature] = explode('.', $ch['id']);

    expect(\Illuminate\Support\Facades\Cache::has('qalam-captcha:q:'.$nonce))->toBeFalse()
        ->and($provider->verify(qcRequest(['qalam_captcha_id' => $nonce.'.'.($expires + 600).'.'.$signature, 'qalam_captcha_answer' => '4827']), 'forms'))->toBe('failed')
        ->and($provider->verify(qcRequest(['qalam_captcha_id' => $nonce.'.'.$expires.'.'.str_repeat('0', 64), 'qalam_captcha_answer' => '4827']), 'forms'))->toBe('failed');

    $this->travel(11)->minutes();
    $fresh = $provider->challenge();
    $this->travelBack();
    expect($provider->verify(qcRequest(['qalam_captcha_id' => $ch['id'], 'qalam_captcha_answer' => '4827']), 'forms'))->toBe('failed')
        ->and($provider->verify(qcRequest(['qalam_captcha_id' => $fresh['id'], 'qalam_captcha_answer' => '4827']), 'forms'))->toBe('passed');
});

it('serves challenges without a session', function () {
    qcSet(['provider' => 'math']);

    $response = $this->get('/qalam-captcha/challenge')->assertOk();

    expect(collect($response->headers->getCookies())->map->getName()->all())->not->toContain(config('session.cookie'));
});
