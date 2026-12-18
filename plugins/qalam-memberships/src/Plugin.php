<?php

namespace QalamMemberships;

use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use QalamMemberships\Blocks\MembersOnlyBlock;
use QalamMemberships\Blocks\PlansBlock;
use QalamMemberships\Filament\Resources\Members\MemberResource;
use QalamMemberships\Filament\Resources\Plans\PlanResource;
use QalamMemberships\Filament\Resources\Rules\RuleResource;
use QalamMemberships\Http\MemberSession;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-memberships' => [
                'label' => fn () => __('qalam-memberships::messages.privacy_label'),
                'model' => Member::class,
                'email' => 'email',
                'export' => ['name', 'email', 'phone', 'status', 'locale', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['memberships' => true]);
        Hooks::filter('customers.records', fn (array $rows) => auth()->user()?->can('users.manage') ? array_merge($rows, self::customerRows()) : $rows);
        config([
            'auth.guards.member' => ['driver' => 'session', 'provider' => 'qalam_members'],
            'auth.providers.qalam_members' => ['driver' => 'eloquent', 'model' => Member::class],
            'auth.passwords.qalam_members' => ['provider' => 'qalam_members', 'table' => 'qalam_member_password_resets', 'expire' => 60, 'throttle' => 60],
        ]);

        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/'.self::base() || str_starts_with($path, '/'.self::base().'/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? ($request && Locales::fromRequest($request) !== null && Locales::strip($request->path()) === '/'.self::base() ? redirect()->to(self::url(Access::member() ? '/account' : '/login')) : null));
        Hooks::filter('post.content', fn (string $html, $post = null) => Access::gate($html, $post), 5);
        // Core 0.2.13+: search runs on the full body text, and automatic summaries (feed, listing
        // excerpts, meta descriptions) are cut from it, so both must respect members-only posts too.
        Hooks::filter('frontend.search_query', fn ($query) => Access::withoutHiddenPosts($query), 5);
        Hooks::filter('post.summary_text', fn ($text, $post = null) => Access::summary((string) $text, $post), 5);
        // The plans block and header link are display only: an error there leaves the page as it
        // was instead of letting safe mode switch the whole plugin (and the members-only gate) off.
        Hooks::filter('content.blocks', fn (string $html) => self::quietly(fn () => str_contains($html, 'data-qalam-plans') ? (string) preg_replace_callback('~<div[^>]*data-qalam-plans="1"[^>]*></div>~', fn () => view('qalam-memberships::plans', ['plans' => self::plans(), 'join' => self::url('/join')])->render(), $html) : $html, $html), 20);
        Hooks::filter('theme.header', fn (string $html) => self::quietly(fn () => $html.(self::config('header_link', true) ? $this->headerLink() : ''), $html), 70);
    }

    public function boot(): void
    {
        app('router')->pushMiddlewareToGroup('frontend', MemberSession::class);
    }

    public function adminResources(): array
    {
        return [MemberResource::class, PlanResource::class, RuleResource::class];
    }

    public function editorBlocks(): array
    {
        return [MembersOnlyBlock::class, PlansBlock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => self::expire())->hourly()->name('qalam-memberships:expire');
    }

    /** Runs a display-only hook; on error it is reported and the unchanged value is returned. */
    private static function quietly(callable $render, string $fallback): string
    {
        try {
            return (string) $render();
        } catch (Throwable $e) {
            report($e);

            return $fallback;
        }
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        $values = app(Settings::class)->get('plugin.qalam-memberships', []);

        return is_array($values) && array_key_exists($key, $values) ? $values[$key] : $default;
    }

    public static function base(): string
    {
        $base = trim((string) self::config('base', 'members'), '/');

        return preg_match('/^[a-z0-9\-]{2,40}$/', $base) ? $base : 'members';
    }

    public static function locale(): string
    {
        return Locales::fromRequest(request()) ?? Locales::default();
    }

    public static function url(string $path = '', ?string $locale = null): string
    {
        return Locales::url('/'.self::base().$path, $locale ?: self::locale());
    }

    public static function expire(): int
    {
        $count = 0;

        Member::query()->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now())->get()->each(function (Member $member) use (&$count) {
            $member->forceFill(['status' => 'expired'])->save();
            $count++;

            try {
                Mail::raw(__('qalam-memberships::messages.expired_mail', ['name' => $member->name, 'url' => self::url('/join', $member->locale)], $member->locale), fn ($m) => $m->to($member->email)->subject(__('qalam-memberships::messages.expired_subject', [], $member->locale)));
            } catch (Throwable $e) {
                report($e);
            }
        });

        return $count;
    }

    public function headerLink(): string
    {
        $member = Access::member();

        return view('qalam-memberships::header', [
            'member' => $member,
            'url' => self::url($member ? '/account' : '/login'),
        ])->render();
    }

    public static function plans(): array
    {
        return Plan::query()->active()->orderBy('sort')->get()->map(fn (Plan $p) => $p->toCard())->all();
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamMemberships\Models\Member::query()->toBase()->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)
            ->get(['name', 'email', 'phone', 'created_at'])
            ->map(fn ($m) => ['name' => $m->name, 'email' => $m->email, 'phone' => $m->phone, 'at' => strtotime((string) $m->created_at)])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.memberships')])->all();
    }

    public function sampleContent(array $items): array
    {
        $link = ['url' => '/'.self::base().'/join', 'labels' => ['ar' => 'الاشتراك', 'en' => 'Join']];

        if ($items === [] || Plan::query()->exists()) {
            return ['link' => $link];
        }

        $count = 0;

        foreach ($items as $i => $item) {
            if (! is_array($item) || blank($item['name'] ?? null) || blank($item['slug'] ?? null)) {
                continue;
            }

            Plan::query()->create([
                'name' => mb_substr((string) $item['name'], 0, 120),
                'slug' => (string) $item['slug'],
                'price' => $item['price'] ?? null,
                'is_free' => (bool) ($item['free'] ?? false),
                'duration_days' => (int) ($item['days'] ?? 0),
                'summary' => $item['summary'] ?? null,
                'features' => array_values((array) ($item['features'] ?? [])),
                'is_active' => true,
                'is_featured' => (bool) ($item['featured'] ?? false),
                'sort' => $i,
            ]);
            $count++;
        }

        return ['count' => $count, 'link' => $link];
    }
}
