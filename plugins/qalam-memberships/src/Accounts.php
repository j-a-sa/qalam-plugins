<?php

namespace QalamMemberships;

use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use Throwable;

/** Sign-in and sign-up steps shared by the member pages and sign-in plugins such as qalam-social-login. */
final class Accounts
{
    public static function signIn(Member $member, bool $remember = false): void
    {
        Auth::guard('member')->login($member, $remember);
        request()->session()->regenerate();
        Access::bindSession($member);
        $member->forceFill(['last_login_at' => now()])->save();
    }

    /**
     * Whether new sign-ups must confirm their email before signing in: on unless turned off, and only once
     * the site can send mail (a test email went out from Site health, or SMTP is set up), so members are
     * never locked out by mail that cannot leave the server.
     */
    public static function verifies(): bool
    {
        return (bool) Plugin::config('verify_email', true) && self::mailReady();
    }

    public static function mailReady(): bool
    {
        $settings = app(\App\Core\Settings\Settings::class);

        return (bool) $settings->get(\App\Filament\Widgets\FirstSteps::TEST_MAIL_KEY, false)
            || ($settings->get('mail.mailer') === 'smtp' && filled($settings->get('mail.host')));
    }

    /**
     * Creates a member. "verified" is for sign-ups whose email something else already proved (a provider
     * such as Google): they are confirmed and signed in at once. Others stay unconfirmed; they get a
     * confirmation link and stay signed out until they use it, unless confirmation is turned off (then
     * they are signed in, still unconfirmed, so a provider sign-in later still treats the address as unproven).
     *
     * @param array{name: string, email: string, password: string, phone?: ?string, plan?: ?int, verified?: bool} $data
     */
    public static function register(array $data): Member
    {
        $confirm = ! ($data['verified'] ?? false) && self::verifies();
        $plan = Plan::query()->active()->find($data['plan'] ?? 0) ?? Plan::query()->active()->where('is_free', true)->orderBy('sort')->first();
        $member = Member::query()->create([
            'name' => strip_tags($data['name']),
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'plan_id' => $plan?->id,
            'status' => 'pending',
            'locale' => Plugin::locale(),
            'email_verified_at' => ($data['verified'] ?? false) ? now() : null,
        ]);

        if (! $plan || $plan->is_free) {
            $member->activate($plan, selfService: true);
        }

        if ($confirm) {
            $member->sendVerification();
        } else {
            self::signIn($member);
        }

        self::notifyAdmins($member);
        Hooks::doAction('qalam-memberships.joined', $member);

        return $member;
    }

    public static function notifyAdmins(Member $member, bool $planChange = false, ?Plan $requested = null): void
    {
        $custom = trim((string) Plugin::config('notify_email', ''));
        $to = filter_var($custom, FILTER_VALIDATE_EMAIL) ? [$custom] : User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();

        if ($to === []) {
            return;
        }

        try {
            Mail::raw(__('qalam-memberships::messages.admin_mail', ['name' => $member->name, 'email' => $member->email, 'plan' => ($requested ?? $member->plan)?->name ?? '—', 'status' => Member::statuses()[$member->status] ?? $member->status]), fn ($m) => $m->to($to)->subject(__($planChange ? 'qalam-memberships::messages.admin_plan_subject' : 'qalam-memberships::messages.admin_subject', ['name' => $member->name])));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
