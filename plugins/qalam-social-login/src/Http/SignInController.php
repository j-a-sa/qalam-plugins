<?php

namespace QalamSocialLogin\Http;

use App\Models\User;
use App\Support\Locales;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use QalamMemberships\Accounts;
use QalamMemberships\Models\Member;
use QalamMemberships\Plugin as Memberships;
use QalamSocialLogin\Plugin;

class SignInController
{
    private const SESSION = 'qalam_social_login';

    private const LIFETIME = 600;

    public const IDENTITIES = 'qalam_social_identities';

    private string $locale = '';

    public function redirect(Request $request, string $provider, string $audience): RedirectResponse
    {
        $plugin = Plugin::instance();
        abort_unless($plugin->enabledFor($audience, $provider), 404);

        $flow = [
            'provider' => $provider,
            'state' => Str::random(40),
            'nonce' => Str::random(40),
            'verifier' => Str::random(64),
            'audience' => $audience,
            'return' => $audience === 'member' ? self::safeReturn((string) $request->query('return')) : '',
            'locale' => in_array($request->query('locale'), Locales::prefixed(), true) ? (string) $request->query('locale') : Locales::default(),
            'at' => time(),
        ];
        $request->session()->put(self::SESSION, $flow);

        return redirect()->away($plugin->client($provider)->authorizeUrl(self::callbackUrl($provider), $flow['state'], $flow['nonce'], $flow['verifier']));
    }

    /**
     * Apple posts the answer from its own page. The browser sends no session cookie with that cross-site
     * POST, so this route runs without a session and hands the answer to the GET callback, which has it.
     */
    public function applePost(Request $request): RedirectResponse
    {
        $query = array_filter([
            'state' => $request->input('state'),
            'code' => $request->input('code'),
            'error' => $request->input('error'),
            'user' => $request->input('user'),
        ], fn ($value) => is_string($value) && $value !== '' && strlen($value) <= 4096);

        return redirect()->to(self::callbackUrl('apple').'?'.http_build_query($query), 303);
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $flow = $request->session()->pull(self::SESSION);

        if (! is_array($flow) || ! in_array($flow['audience'] ?? null, ['member', 'admin'], true) || ($flow['provider'] ?? null) !== $provider) {
            return redirect()->to(url('/'));
        }

        $audience = $flow['audience'];
        $this->locale = (string) ($flow['locale'] ?? Locales::default());
        $plugin = Plugin::instance();
        abort_unless($plugin->enabledFor($audience, $provider), 404);

        $state = $request->query('state');

        if (! is_string($state) || ! hash_equals((string) $flow['state'], $state) || time() - (int) $flow['at'] > self::LIFETIME) {
            return $this->fail($audience, 'expired');
        }

        $code = $request->query('code');

        if ($request->query('error') !== null || ! is_string($code) || $code === '') {
            return $this->fail($audience, 'cancelled');
        }

        $identity = $plugin->client($provider)->identity($code, self::callbackUrl($provider), (string) $flow['verifier'], (string) $flow['nonce']);

        if ($identity === null) {
            return $this->fail($audience, 'failed');
        }

        if ($provider === 'apple' && $identity['name'] === '') {
            $user = json_decode((string) $request->query('user'), true);
            $identity['name'] = is_array($user['name'] ?? null)
                ? trim(implode(' ', array_filter([$user['name']['firstName'] ?? '', $user['name']['lastName'] ?? ''], 'is_string')))
                : '';
        }

        return $audience === 'admin' ? $this->admin($identity) : $this->member($identity, $provider, (string) $flow['return']);
    }

    /** @param array{sub: string, email: string, name: string} $identity */
    private function member(array $identity, string $provider, string $return): RedirectResponse
    {
        $linked = DB::table(self::IDENTITIES)->where('provider', $provider)->where('subject', $identity['sub'])->value('member_id');
        $member = ($linked ? Member::query()->find($linked) : null) ?? Member::query()->where('email', $identity['email'])->first();

        if ($member) {
            if ($member->isSuspended()) {
                return $this->fail('member', 'suspended');
            }

            $notice = (int) $linked === $member->id ? null : $this->claim($member, $provider, $identity['sub']);
            Accounts::signIn($member);

            if ($notice !== null) {
                return redirect()->to($this->memberUrl('/account'))->with('qalam_members_status', $notice);
            }

            return redirect()->to($return ?: $this->memberUrl('/account'));
        }

        if (! Memberships::config('registration', true) || ! Plugin::instance()->setting('member_signup', true)) {
            return $this->fail('member', 'no_member');
        }

        $name = mb_substr(trim(strip_tags($identity['name'])), 0, 120);
        $name = mb_strlen($name) >= 2 ? $name : Str::before($identity['email'], '@');
        $member = Accounts::register(['name' => $name, 'email' => $identity['email'], 'password' => Str::password(40), 'verified' => true]);
        $this->link($member, $provider, $identity['sub']);

        return redirect()->to($this->memberUrl('/account'))->with('qalam_members_status', __('qalam-memberships::messages.welcome', ['name' => $name]));
    }

    /**
     * Links a provider account to a member found by email. A member whose address neither a provider nor
     * Memberships' confirmation link has proven may have been registered by someone else before its owner
     * ever signed in; the provider has now proven the address, so that password stops working (and with it
     * every session tied to it) and pending reset links are dropped. Returns the notice for the member, or null.
     */
    private function claim(Member $member, string $provider, string $subject): ?string
    {
        $confirms = method_exists($member, 'isVerified');
        $vouched = ($confirms && $member->isVerified()) || DB::table(self::IDENTITIES)->where('member_id', $member->id)->exists();
        $this->link($member, $provider, $subject);

        if ($vouched) {
            return null;
        }

        $member->forceFill(['password' => Str::password(40), 'remember_token' => Str::random(60)] + ($confirms ? ['email_verified_at' => now()] : []))->save();
        DB::table('qalam_member_password_resets')->where('email', $member->email)->delete();

        return __('qalam-social-login::messages.password_replaced', ['provider' => ucfirst($provider)]);
    }

    private function link(Member $member, string $provider, string $subject): void
    {
        DB::table(self::IDENTITIES)->where('provider', $provider)->where('subject', $subject)->delete();
        DB::table(self::IDENTITIES)->insert(['provider' => $provider, 'subject' => $subject, 'member_id' => $member->id, 'created_at' => now()]);
    }

    /** @param array{sub: string, email: string, name: string} $identity */
    private function admin(array $identity): RedirectResponse
    {
        $panel = Filament::getPanel('admin');
        $user = User::query()->whereRaw('lower(email) = ?', [$identity['email']])->first();

        if (! $user || ! $user->canAccessPanel($panel)) {
            return $this->fail('admin', 'no_admin');
        }

        if (filled($user->getRawOriginal('app_authentication_secret'))) {
            return $this->fail('admin', 'admin_mfa');
        }

        Auth::guard($panel->getAuthGuard())->login($user);
        request()->session()->regenerate();

        return redirect()->intended($panel->getUrl());
    }

    private function fail(string $audience, string $reason): RedirectResponse
    {
        $message = __('qalam-social-login::messages.'.$reason);

        if ($audience === 'admin') {
            return redirect()->to((string) Filament::getPanel('admin')->getLoginUrl())->with(Plugin::ERROR, $message);
        }

        return redirect()->to($this->memberUrl('/login'))->withErrors(['email' => $message]);
    }

    private function memberUrl(string $path): string
    {
        return Locales::url('/'.Memberships::base().$path, $this->locale);
    }

    public static function callbackUrl(string $provider): string
    {
        return route('qalam-social-login.callback', ['provider' => $provider]);
    }

    private static function safeReturn(string $return): string
    {
        $base = rtrim(url('/'), '/');

        return ($return === $base || str_starts_with($return, $base.'/')) && preg_match('/[\s\x5c]/', $return) !== 1 ? $return : '';
    }
}
