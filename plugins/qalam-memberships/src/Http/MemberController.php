<?php

namespace QalamMemberships\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use QalamMemberships\Access;
use QalamMemberships\Accounts;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use QalamMemberships\Plugin;
use Symfony\Component\HttpFoundation\Response;

class MemberController
{
    private const CONFIRMING = 'qalam_members_confirming';

    private function render(string $template, array $data, string $titleKey): Response
    {
        FrontendController::bootLocale();
        $session = request()->session();
        $errors = $session->get('errors');

        return app(ThemeRenderer::class)->render(['@qalam-memberships/'.$template], $data + [
            'members' => [
                'csrf' => csrf_token(),
                'base' => Plugin::url(),
                'errors' => $errors ? $errors->all() : [],
                'status' => (string) $session->get('qalam_members_status', ''),
                'old' => (array) $session->getOldInput(),
                'registration' => (bool) Plugin::config('registration', true),
                'captcha' => in_array($template, ['login', 'join', 'forgot'], true) ? (string) Hooks::applyFilters('captcha.widget', '', 'members.'.$template) : '',
                'social' => in_array($template, ['login', 'join'], true) ? (string) Hooks::applyFilters('members.login_buttons', '', $template, $template === 'login' ? $this->safeReturn((string) request()->query('return')) : '') : '',
            ],
            'labels' => collect(['login', 'join', 'email', 'password', 'password_confirmation', 'remember', 'forgot', 'send_link', 'reset', 'new_password', 'name', 'phone', 'optional', 'choose_plan', 'account', 'logout', 'save', 'plan', 'status', 'expires', 'never', 'no_account', 'have_account', 'change_password', 'current_password', 'plans', 'profile', 'pending_note', 'payment_note', 'renew', 'pending_request'])
                ->mapWithKeys(fn ($k) => [$k => __('qalam-memberships::messages.'.$k)])->all(),
            'seo' => ['title' => __('qalam-memberships::messages.'.$titleKey), 'noindex' => true],
        ]);
    }

    /** Asks an active captcha plugin (e.g. qalam-captcha); without one every request passes. */
    private function human(Request $request, string $context): void
    {
        $captcha = Hooks::applyFilters('captcha.verify', null, $request, $context);

        if (is_string($captcha)) {
            throw ValidationException::withMessages(['captcha' => $captcha]);
        }
    }

    public function home(): RedirectResponse
    {
        return redirect()->to(Plugin::url(Access::member() ? '/account' : '/login'));
    }

    public function loginForm(Request $request): Response|RedirectResponse
    {
        if (Access::member()) {
            return redirect()->to(Plugin::url('/account'));
        }

        return $this->render('login', ['return' => $this->safeReturn((string) $request->query('return'))], 'login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:160'], 'password' => ['required', 'string', 'max:200']]);
        $this->human($request, 'members.login');
        $key = 'qalam-members-login:'.sha1(mb_strtolower($data['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('qalam-memberships::messages.too_many', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $guard = Auth::guard('member');

        if (! $guard->validate(['email' => mb_strtolower($data['email']), 'password' => $data['password']])) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages(['email' => __('qalam-memberships::messages.failed')]);
        }

        $member = $guard->getLastAttempted();
        RateLimiter::clear($key);

        // Suspended accounts may not sign in; only staff can lift a suspension.
        if (! $member instanceof Member || $member->isSuspended()) {
            throw ValidationException::withMessages(['email' => __('qalam-memberships::messages.suspended_login')]);
        }

        if (! $member->isVerified() && (int) $request->session()->get(self::CONFIRMING) === $member->id) {
            $member->forceFill(['email_verified_at' => now()])->save();
            $request->session()->forget(self::CONFIRMING);
        }

        if (! $member->isVerified() && Accounts::verifies()) {
            $resend = 'qalam-members-verify:'.$member->id;

            if (! RateLimiter::tooManyAttempts($resend, 1)) {
                RateLimiter::hit($resend, 120);
                $member->sendVerification();
            }

            throw ValidationException::withMessages(['email' => __('qalam-memberships::messages.unverified')]);
        }

        Accounts::signIn($member, $request->boolean('remember'));

        return redirect()->to($this->safeReturn((string) $request->input('return')) ?: Plugin::url('/account'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('member')->logout();
        $request->session()->regenerateToken();

        return redirect()->to(Locales::url('/', Plugin::locale()));
    }

    public function joinForm(Request $request): Response|RedirectResponse
    {
        abort_unless(Plugin::config('registration', true), 404);

        return $this->render('join', ['plans' => Plugin::plans(), 'selected' => (string) $request->query('plan')], 'join');
    }

    public function join(Request $request): RedirectResponse
    {
        abort_unless(Plugin::config('registration', true), 404);

        if (filled($request->input('_website'))) {
            return back();
        }

        $this->human($request, 'members.join');

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:qalam_members,email'],
            'phone' => ['nullable', 'regex:/^\+?[0-9\s\-]{9,20}$/'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'plan' => ['nullable', 'integer'],
        ]);

        $member = Accounts::register($data);

        if (! $member->isVerified() && Accounts::verifies()) {
            return redirect()->to(Plugin::url('/login'))->with('qalam_members_status', __('qalam-memberships::messages.verify_sent', ['email' => $member->email]));
        }

        return redirect()->to(Plugin::url('/account'))->with('qalam_members_status', __('qalam-memberships::messages.welcome', ['name' => $member->name]));
    }

    /**
     * The link from the confirmation email. It signs nobody in: whoever opens it is asked for the password,
     * and the address counts as confirmed only when this browser opened the link and then signs in with
     * the right password. So a link sent to someone else cannot sign them into a stranger's account, and
     * someone who signed up with another person's email gains nothing when that person opens it (they
     * use Forgot password instead, which replaces the password and confirms the address).
     */
    public function verify(Request $request, int $member, string $hash): RedirectResponse
    {
        $login = Plugin::url('/login');
        $record = Member::query()->find($member);

        if (! $request->hasValidSignature() || ! $record || ! hash_equals(sha1((string) $record->email), $hash)) {
            return redirect()->to($login)->withErrors(['email' => __('qalam-memberships::messages.verify_expired')]);
        }

        if ($record->isVerified()) {
            return redirect()->to($login)->with('qalam_members_status', __('qalam-memberships::messages.verify_already'));
        }

        $request->session()->put(self::CONFIRMING, $record->id);

        return redirect()->to($login)->with('qalam_members_status', __('qalam-memberships::messages.verify_password'))->withInput(['email' => $record->email]);
    }

    public function account(): Response|RedirectResponse
    {
        $member = Access::member();

        if (! $member) {
            return redirect()->to(Plugin::url('/login'));
        }

        return $this->render('account', [
            'member' => [
                'name' => $member->name,
                'email' => $member->email,
                'phone' => (string) $member->phone,
                'plan' => $member->plan?->name ?? '—',
                'status' => Member::statuses()[$member->status] ?? $member->status,
                'status_key' => $member->status,
                'expires' => $member->expires_at ? qalam_date($member->expires_at) : null,
                'paid_pending' => ($member->status === 'pending' && $member->plan && ! $member->plan->is_free) || $member->requested_plan_id !== null,
                'requested_plan' => $member->requested_plan_id ? (Plan::query()->find($member->requested_plan_id)?->name) : null,
                'instructions' => trim((string) Plugin::config('payment_instructions', '')),
            ],
            'plans' => Plugin::plans(),
            'links' => collect((array) Hooks::applyFilters('qalam-memberships.account_links', [], $member))
                ->filter(fn ($link) => is_array($link) && is_string($link['label'] ?? null) && is_string($link['url'] ?? null))
                ->map(fn ($link) => ['label' => $link['label'], 'url' => $link['url'], 'description' => is_string($link['description'] ?? null) ? $link['description'] : ''])
                ->values()->all(),
        ], 'account');
    }

    public function updateAccount(Request $request): RedirectResponse
    {
        $member = Access::member();
        abort_unless($member, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'regex:/^\+?[0-9\s\-]{9,20}$/'],
            'current_password' => ['nullable', 'required_with:password', 'string'],
            'password' => ['nullable', 'confirmed', PasswordRule::min(8)],
        ]);

        if (filled($data['password'] ?? null)) {
            if (! Hash::check((string) $data['current_password'], $member->password)) {
                throw ValidationException::withMessages(['current_password' => __('qalam-memberships::messages.wrong_password')]);
            }

            $member->password = $data['password'];
            // Other devices lose their remember-me cookie and session; this one stays signed in.
            $member->setRememberToken(\Illuminate\Support\Str::random(60));
        }

        $member->fill(['name' => strip_tags($data['name']), 'phone' => $data['phone'] ?? null])->save();

        if (filled($data['password'] ?? null)) {
            Access::bindSession($member);
        }

        return back()->with('qalam_members_status', __('qalam-memberships::messages.saved'));
    }

    public function choosePlan(Request $request): RedirectResponse
    {
        $member = Access::member();
        abort_unless($member && ! $member->isSuspended(), 403);
        $plan = Plan::query()->active()->findOrFail((int) $request->input('plan'));

        // A free plan with a time limit is a one-off trial: switching away and back must not renew it.
        if ($plan->is_free && (int) $plan->duration_days > 0 && ((int) $member->plan_id === (int) $plan->id || $member->hasUsedFreePlan($plan))) {
            return back()->withErrors(['plan' => __('qalam-memberships::messages.free_plan_used')]);
        }

        if ($plan->is_free) {
            $member->forceFill(['requested_plan_id' => null]);
            $member->activate($plan, selfService: true);
        } else {
            // Paid plans never change plan_id/status here: access stays as it is until
            // staff confirm payment and approve the request from the members admin.
            $member->forceFill(['requested_plan_id' => $plan->id])->save();
            Accounts::notifyAdmins($member, true, $plan);
        }

        return back()->with('qalam_members_status', __($plan->is_free ? 'qalam-memberships::messages.plan_active' : 'qalam-memberships::messages.plan_requested'));
    }

    public function forgotForm(): Response
    {
        return $this->render('forgot', [], 'forgot');
    }

    public function forgot(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $this->human($request, 'members.forgot');
        $key = 'qalam-members-forgot:'.sha1((string) $request->ip());

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 600);
            Password::broker('qalam_members')->sendResetLink(['email' => mb_strtolower((string) $request->input('email'))]);
        }

        return back()->with('qalam_members_status', __('qalam-memberships::messages.link_sent'));
    }

    public function resetForm(Request $request, string $token): Response
    {
        // The URL carries a reset token: keep it out of analytics and Referer headers.
        $request->attributes->set('qalam.sensitive', true);
        $response = $this->render('reset', ['token' => $token, 'email' => (string) $request->query('email')], 'reset');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker('qalam_members')->reset(
            ['email' => mb_strtolower($data['email']), 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token']],
            function (Member $member, string $password) {
                $member->forceFill(['password' => $password, 'email_verified_at' => $member->email_verified_at ?? now()]);
                $member->setRememberToken(\Illuminate\Support\Str::random(60));
                $member->save();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('qalam-memberships::messages.reset_failed')]);
        }

        return redirect()->to(Plugin::url('/login'))->with('qalam_members_status', __('qalam-memberships::messages.reset_done'));
    }

    private function safeReturn(string $return): string
    {
        return str_starts_with($return, '/') && ! str_starts_with($return, '//') ? url($return) : '';
    }
}
