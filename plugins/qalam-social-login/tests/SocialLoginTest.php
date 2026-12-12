<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use QalamSocialLogin\Oidc;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-social-login'))->toBe([]);
    Plan::query()->create(['name' => 'مجانية', 'is_free' => true, 'sort' => 1]);
    qslSet(['client_id' => 'client-123.apps.googleusercontent.com', 'client_secret' => 'enc:'.Crypt::encryptString('test-secret'), 'admins' => true]);
    Http::fake([Oidc::PROVIDERS['google']['token'] => fn () => Http::response(['id_token' => qslToken($GLOBALS['qslClaims'] ?? [])])]);
});

function qslSet(array $values): void
{
    $settings = app(Settings::class);
    $settings->set('plugin.qalam-social-login', array_merge((array) $settings->get('plugin.qalam-social-login', []), $values));
}

function qslToken(array $claims): string
{
    $part = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

    return $part(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$part($claims).'.c2ln';
}

function qslStart(string $audience, array $query = []): array
{
    $response = test()->get('/auth/google/'.$audience.($query ? '?'.http_build_query($query) : ''));
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith(Oidc::PROVIDERS['google']['authorize'].'?');

    return session('qalam_social_login');
}

function qslFinish(array $flow, array $claims = [], ?string $state = null): \Illuminate\Testing\TestResponse
{
    $GLOBALS['qslClaims'] = $claims + [
        'iss' => 'https://accounts.google.com',
        'aud' => 'client-123.apps.googleusercontent.com',
        'sub' => '1098765',
        'email' => 'sara@example.com',
        'email_verified' => true,
        'name' => 'سارة',
        'nonce' => $flow['nonce'],
        'exp' => time() + 300,
    ];

    return test()->get('/auth/google/callback?'.http_build_query(['state' => $state ?? $flow['state'], 'code' => 'auth-code']));
}

it('shows the Google button on member pages only when configured', function () {
    $this->get('/members/login')->assertOk()->assertSee(__('qalam-social-login::messages.button_google'))->assertSee('/auth/google/member', false);
    $this->get('/members/join')->assertOk()->assertSee('/auth/google/member', false);

    qslSet(['client_secret' => '']);
    $this->get('/members/login')->assertOk()->assertDontSee('/auth/google/member', false);
    $this->get('/auth/google/member')->assertNotFound();
});

it('sends the visitor to Google with state, nonce and PKCE', function () {
    $location = $this->get('/auth/google/member')->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    $flow = session('qalam_social_login');

    expect($query)->client_id->toBe('client-123.apps.googleusercontent.com')
        ->redirect_uri->toBe(url('/auth/google/callback'))
        ->scope->toBe('openid email profile')
        ->state->toBe($flow['state'])
        ->nonce->toBe($flow['nonce'])
        ->code_challenge->toBe(Oidc::challenge($flow['verifier']))
        ->code_challenge_method->toBe('S256')
        ->and($query)->not->toHaveKey('client_secret');
});

it('creates a member on the first Google sign-in and signs an existing member in', function () {
    qslFinish(qslStart('member'))->assertRedirect(url('/members/account'));

    $member = Member::query()->sole();
    expect($member)->email->toBe('sara@example.com')->name->toBe('سارة')->status->toBe('active')
        ->and($this->isAuthenticated('member'))->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === Oidc::PROVIDERS['google']['token'] && $request['code_verifier'] !== null && $request['client_secret'] === 'test-secret');

    auth('member')->logout();
    qslFinish(qslStart('member', ['return' => url('/blog/x')]), ['email' => 'Sara@Example.com'])->assertRedirect(url('/blog/x'));
    expect(Member::query()->count())->toBe(1)->and($this->isAuthenticated('member'))->toBeTrue();
});

it('locks out whoever registered a member with the email before its owner signed in with a provider', function () {
    $member = Member::query()->create(['name' => 'مهاجم', 'email' => 'sara@example.com', 'password' => 'attacker-pass', 'status' => 'active', 'remember_token' => 'attacker-token', 'email_verified_at' => null]);
    Illuminate\Support\Facades\DB::table('qalam_member_password_resets')->insert(['email' => 'sara@example.com', 'token' => 'x', 'created_at' => now()]);

    qslFinish(qslStart('member', ['return' => url('/blog/x')]))
        ->assertRedirect(url('/members/account'))
        ->assertSessionHas('qalam_members_status', __('qalam-social-login::messages.password_replaced', ['provider' => 'Google']));

    $member->refresh();
    expect(Illuminate\Support\Facades\Hash::check('attacker-pass', $member->password))->toBeFalse()
        ->and($member->remember_token)->not->toBe('attacker-token')
        ->and(Illuminate\Support\Facades\DB::table('qalam_member_password_resets')->count())->toBe(0)
        ->and($this->isAuthenticated('member'))->toBeTrue();

    $member->forceFill(['password' => 'owner-pass'])->save();
    auth('member')->logout();
    qslFinish(qslStart('member', ['return' => url('/blog/x')]))->assertRedirect(url('/blog/x'))->assertSessionMissing('qalam_members_status');
    expect(Illuminate\Support\Facades\Hash::check('owner-pass', $member->refresh()->password))->toBeTrue();
});

it('refuses suspended members, closed sign-up and outside return links', function () {
    Member::query()->create(['name' => 'موقوف', 'email' => 'sara@example.com', 'password' => 'secret-pass', 'status' => 'suspended']);
    qslFinish(qslStart('member'))->assertRedirect(url('/members/login'))->assertSessionHasErrors('email');
    expect($this->isAuthenticated('member'))->toBeFalse();

    qslSet(['member_signup' => false]);
    qslFinish(qslStart('member'), ['email' => 'new@example.com'])->assertSessionHasErrors('email');
    expect(Member::query()->where('email', 'new@example.com')->exists())->toBeFalse();

    expect(qslStart('member', ['return' => 'https://evil.example/x'])['return'])->toBe('')
        ->and(qslStart('member', ['return' => url('/')."\\evil"])['return'])->toBe('');
});

it('rejects tokens with a wrong state, nonce, audience, issuer or unverified email', function (array $claims, bool $badState) {
    $flow = qslStart('member');
    qslFinish($flow, $claims, $badState ? 'other-state' : null)->assertRedirect(url('/members/login'))->assertSessionHasErrors('email');

    expect(Member::query()->count())->toBe(0)->and($this->isAuthenticated('member'))->toBeFalse();
})->with([
    'wrong state' => [[], true],
    'wrong nonce' => [['nonce' => 'other'], false],
    'other client' => [['aud' => 'someone-else'], false],
    'other issuer' => [['iss' => 'https://evil.example'], false],
    'unverified email' => [['email_verified' => false], false],
    'expired token' => [['exp' => time() - 10], false],
]);

it('uses a flow only once', function () {
    $flow = qslStart('member');
    qslFinish($flow)->assertRedirect(url('/members/account'));
    auth('member')->logout();

    qslFinish($flow)->assertRedirect(url('/'));
    expect($this->isAuthenticated('member'))->toBeFalse();
});

it('signs in admins whose email matches, never creates them, and leaves two-step accounts to the password form', function () {
    $this->get('/admin/login')->assertOk()->assertSee('/auth/google/admin', false);

    $admin = User::factory()->create(['email' => 'Admin@Example.com']);
    $admin->assignRole('admin');
    qslFinish(qslStart('admin'), ['email' => 'admin@example.com'])->assertRedirect(url('/admin'));
    expect(auth()->id())->toBe($admin->id);

    auth()->logout();
    qslFinish(qslStart('admin'), ['email' => 'nobody@example.com'])->assertRedirect(url('/admin/login'))->assertSessionHas('qalam_social_error');
    expect(auth()->check())->toBeFalse()->and(User::query()->where('email', 'nobody@example.com')->exists())->toBeFalse();

    User::factory()->create(['email' => 'reader@example.com']);
    qslFinish(qslStart('admin'), ['email' => 'reader@example.com'])->assertSessionHas('qalam_social_error');
    expect(auth()->check())->toBeFalse();

    $admin->forceFill(['app_authentication_secret' => 'SECRET'])->save();
    qslFinish(qslStart('admin'), ['email' => 'admin@example.com'])->assertSessionHas('qalam_social_error', __('qalam-social-login::messages.admin_mfa'));
    expect(auth()->check())->toBeFalse();
});

it('keeps the admin button off unless enabled', function () {
    qslSet(['admins' => false]);
    $this->get('/admin/login')->assertOk()->assertDontSee('/auth/google/admin', false);
    $this->get('/auth/google/admin')->assertNotFound();

    qslSet(['admins' => true]);
    config(['qalam.demo.enabled' => true]);
    $this->get('/auth/google/admin')->assertNotFound();
});

it('signs in with a personal Microsoft account only', function () {
    qslSet(['microsoft_client_id' => 'ms-app-1', 'microsoft_client_secret' => 'enc:'.Crypt::encryptString('ms-secret')]);
    Http::fake([Oidc::PROVIDERS['microsoft']['token'] => fn () => Http::response(['id_token' => qslToken($GLOBALS['qslClaims'] ?? [])])]);
    $this->get('/members/login')->assertOk()->assertSee(__('qalam-social-login::messages.button_microsoft'))->assertSee('/auth/microsoft/member', false);

    $start = function () {
        $location = $this->get('/auth/microsoft/member')->headers->get('Location');
        expect($location)->toStartWith(Oidc::PROVIDERS['microsoft']['authorize'].'?')->toContain('redirect_uri='.rawurlencode(url('/auth/microsoft/callback')));

        return session('qalam_social_login');
    };
    $finish = function (array $flow, array $claims) {
        $GLOBALS['qslClaims'] = $claims + ['iss' => 'https://login.microsoftonline.com/'.Oidc::MICROSOFT_CONSUMERS.'/v2.0', 'tid' => Oidc::MICROSOFT_CONSUMERS,
            'aud' => 'ms-app-1', 'sub' => 'ms-1', 'email' => 'omar@outlook.com', 'name' => 'عمر', 'nonce' => $flow['nonce'], 'exp' => time() + 300];

        return $this->get('/auth/microsoft/callback?'.http_build_query(['state' => $flow['state'], 'code' => 'c']));
    };

    $finish($start(), ['tid' => '72f988bf-86f1-41af-91ab-2d7cd011db47', 'iss' => 'https://login.microsoftonline.com/72f988bf-86f1-41af-91ab-2d7cd011db47/v2.0'])->assertSessionHasErrors('email');
    expect(Member::query()->count())->toBe(0);

    $flow = $start();
    $this->get('/auth/google/callback?'.http_build_query(['state' => $flow['state'], 'code' => 'c']))->assertRedirect(url('/'));
    expect(Member::query()->count())->toBe(0);

    $finish($start(), [])->assertRedirect(url('/members/account'));
    expect(Member::query()->sole()->email)->toBe('omar@outlook.com');
    Http::assertSent(fn ($r) => $r->url() === Oidc::PROVIDERS['microsoft']['token'] && $r['client_secret'] === 'ms-secret');
});

function qslAppleKey(): array
{
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $pem);

    return [$pem, openssl_pkey_get_details($key)['key']];
}

it('signs the Apple client secret with the site key as ES256', function () {
    [$pem, $public] = qslAppleKey();
    $jwt = Oidc::appleSecret('TEAM123456', 'KEY1234567', 'com.example.web', str_replace("\n", ' ', $pem));
    [$header, $body, $signature] = explode('.', (string) $jwt);
    $raw = base64_decode(strtr($signature, '-_', '+/'));
    $int = fn (string $bytes) => "\x02".chr(strlen($v = (ord($bytes[0]) & 0x80 ? "\x00" : '').ltrim($bytes, "\x00") ?: "\x00")).$v;
    $der = (fn (string $seq) => "\x30".chr(strlen($seq)).$seq)($int(substr($raw, 0, 32)).$int(substr($raw, 32)));

    expect(json_decode(base64_decode(strtr($header, '-_', '+/')), true))->toBe(['alg' => 'ES256', 'kid' => 'KEY1234567'])
        ->and(Oidc::claims((string) $jwt))->toMatchArray(['iss' => 'TEAM123456', 'sub' => 'com.example.web', 'aud' => 'https://appleid.apple.com'])
        ->and(strlen($raw))->toBe(64)
        ->and(openssl_verify($header.'.'.$body, $der, $public, OPENSSL_ALGO_SHA256))->toBe(1)
        ->and(Oidc::appleSecret('T', 'K', 'c', 'not a key'))->toBeNull();
});

it('signs in with Apple through its form post, taking the name Apple sends once', function () {
    [$pem] = qslAppleKey();
    qslSet(['apple_client_id' => 'com.example.web', 'apple_team_id' => 'TEAM123456', 'apple_key_id' => 'KEY1234567', 'apple_private_key' => 'enc:'.Crypt::encryptString($pem)]);

    $response = $this->get('/auth/apple/member');
    $location = (string) $response->headers->get('Location');
    $flow = session('qalam_social_login');
    expect($location)->toStartWith(Oidc::PROVIDERS['apple']['authorize'].'?')
        ->toContain('response_mode=form_post')
        ->not->toContain('code_challenge');

    $bridge = $this->post('/auth/apple/callback', ['state' => $flow['state'], 'code' => 'apple-code', 'user' => json_encode(['name' => ['firstName' => 'Sara', 'lastName' => 'Ali']])]);
    $bridge->assertStatus(303);
    $back = (string) $bridge->headers->get('Location');
    expect($back)->toStartWith(url('/auth/apple/callback').'?');

    Http::fake([Oidc::PROVIDERS['apple']['token'] => Http::response(['id_token' => qslToken([
        'iss' => 'https://appleid.apple.com', 'aud' => 'com.example.web', 'sub' => '001234.abcd', 'email' => 'sara@privaterelay.appleid.com',
        'email_verified' => 'true', 'nonce' => $flow['nonce'], 'exp' => time() + 300,
    ])])]);
    $this->withSession(['qalam_social_login' => $flow])->get($back)->assertRedirect(url('/members/account'));

    expect(Member::query()->sole())->email->toBe('sara@privaterelay.appleid.com')->name->toBe('Sara Ali');
    Http::assertSent(fn ($request) => $request->url() === Oidc::PROVIDERS['apple']['token'] && ! isset($request['code_verifier']) && count(explode('.', (string) $request['client_secret'])) === 3);
});

it('links a confirmed member without touching the password', function () {
    $member = Member::query()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'password' => 'owner-pass', 'status' => 'active']);

    qslFinish(qslStart('member', ['return' => url('/blog/x')]))->assertRedirect(url('/blog/x'))->assertSessionMissing('qalam_members_status');
    expect(Illuminate\Support\Facades\Hash::check('owner-pass', $member->refresh()->password))->toBeTrue()
        ->and(Illuminate\Support\Facades\DB::table('qalam_social_identities')->where('member_id', $member->id)->exists())->toBeTrue();
});

it('brings members back to the language they signed in from', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);

    $this->get('/en/members/login')->assertOk()->assertSee('/auth/google/member?locale=en', false);
    $this->get('/members/login')->assertOk()->assertSee('/auth/google/member"', false);

    qslFinish(qslStart('member', ['locale' => 'en']))->assertRedirect(url('/en/members/account'));
    auth('member')->logout();
    qslFinish(qslStart('member', ['locale' => 'fr']))->assertRedirect(url('/members/account'));
    auth('member')->logout();
    qslSet(['member_signup' => false]);
    Member::query()->delete();
    qslFinish(qslStart('member', ['locale' => 'en']))->assertRedirect(url('/en/members/login'));
});
