<?php

namespace QalamHelpdesk;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use Illuminate\Console\Scheduling\Schedule;
use QalamHelpdesk\Filament\Resources\Tickets\TicketResource;
use QalamHelpdesk\Http\SupportController;
use QalamHelpdesk\Models\Ticket;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-helpdesk' => [
                'label' => fn () => __('qalam-helpdesk::messages.privacy_label'),
                'model' => Ticket::class,
                'email' => 'email',
                'export' => ['reference', 'subject', 'name', 'email', 'category', 'status', 'created_at', 'messages'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/support' || str_starts_with($path, '/support/t/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, self::inEveryLanguage([[fn (string $locale) => Locales::url('/support', $locale), null]])));
        Hooks::filter('robots.lines', fn ($lines) => array_merge((array) $lines, ['Disallow: /support/t/']));
        Hooks::filter('dashboard.metrics', function (mixed $metrics) {
            if (! is_array($metrics) || ! auth()->user()?->can('customers.manage')) {
                return $metrics;
            }

            $series = [];

            for ($i = 5; $i >= 0; $i--) {
                $start = now()->startOfMonth()->subMonthsNoOverflow($i);
                $series[] = Ticket::query()->whereBetween('created_at', [$start, $start->copy()->endOfMonth()])->count();
            }

            $open = Ticket::query()->where('status', 'open')->count();
            $metrics[] = [
                'key' => 'qalam-helpdesk.tickets',
                'label' => __('qalam-helpdesk::messages.dashboard_label'),
                'icon' => 'heroicon-o-lifebuoy',
                'sort' => 42,
                'value' => $series[5],
                'series' => $series,
                'delta' => $series[5] - $series[4],
                'url' => TicketResource::getUrl('index'),
                'attention' => ['count' => $open, 'text' => trans_choice('qalam-helpdesk::messages.dashboard_open', $open, ['count' => $open]), 'tone' => 'tint'],
            ];

            return $metrics;
        });
    }

    public function adminResources(): array
    {
        return [TicketResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Desk::autoClose())->hourly()->name('qalam-helpdesk:auto-close')->withoutOverlapping();
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null) {
            return null;
        }

        $path = Locales::strip($request->path());

        if ($path === '/support') {
            return app(SupportController::class)->index();
        }

        return null;
    }

    private static function inEveryLanguage(array $entries): array
    {
        $urls = [];

        foreach ($entries as [$address, $lastmod]) {
            $alternates = [];

            foreach (Locales::enabled() as $locale) {
                $alternates[$locale] = $address($locale);
            }

            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'lastmod' => $lastmod, 'alternates' => $alternates];
            }
        }

        return $urls;
    }
}
