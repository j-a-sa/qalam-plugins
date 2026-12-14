<?php

namespace QalamPush;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamPush\Filament\Resources\Messages\MessageResource;
use QalamPush\Models\Subscription;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('theme.body_end', fn (string $html) => $html.$this->prompt(), 45);
        Hooks::action('post.published', fn ($post = null) => $post instanceof Post ? Sender::forPost($post) : null);
        Hooks::filter('dashboard.metrics', function (mixed $metrics) {
            if (! is_array($metrics) || ! MessageResource::canViewAny()) {
                return $metrics;
            }

            $total = Subscription::query()->count();
            $series = [];

            for ($i = 5; $i >= 0; $i--) {
                $series[] = Subscription::query()->where('created_at', '<=', now()->startOfMonth()->subMonthsNoOverflow($i)->endOfMonth())->count();
            }

            $metrics[] = [
                'key' => 'qalam-push.subscribers',
                'label' => __('qalam-push::messages.subscribers'),
                'icon' => 'heroicon-o-bell-alert',
                'sort' => 44,
                'value' => $total,
                'series' => $series,
                'delta' => $series[5] - $series[4],
                'url' => MessageResource::getUrl('index'),
            ];

            return $metrics;
        });
    }

    public function activate(): void
    {
        Vapid::ensure();
    }

    public function uninstall(): void
    {
        Vapid::forget();
    }

    public function adminResources(): array
    {
        return [MessageResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Sender::run())->everyMinute()->name('qalam-push:send')->withoutOverlapping();
    }

    public function prompt(): string
    {
        $key = Vapid::publicKey();

        if (! $this->setting('prompt', true) || $key === null) {
            return '';
        }

        $locale = app()->getLocale();
        $color = (string) $this->setting('color', '#1d4ed8');

        return view('qalam-push::prompt', [
            'key' => $key,
            'text' => (string) ($this->setting('prompt_'.$locale) ?: __('qalam-push::messages.prompt')),
            'locale' => $locale,
            'delay' => max(0, min(600, (int) $this->setting('delay', 8))),
            'snooze' => max(1, min(365, (int) $this->setting('snooze_days', 14))),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#1d4ed8',
            'worker' => route('qalam-push.worker', [], false),
            'subscribe' => route('qalam-push.subscribe', [], false),
        ])->render();
    }
}
