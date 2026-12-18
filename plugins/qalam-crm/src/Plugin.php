<?php

namespace QalamCrm;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamCrm\Filament\Pages\Pipeline;
use QalamCrm\Filament\Resources\Companies\CompanyResource;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Deals\DealResource;
use QalamCrm\Filament\Resources\Tasks\TaskResource;
use QalamCrm\Models\Contact;
use QalamCrm\Models\Deal;
use QalamCrm\Models\Task;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-crm' => [
                'label' => fn () => __('qalam-crm::messages.privacy_label'),
                'model' => Contact::class,
                'email' => 'email',
                'export' => ['name', 'email', 'phone', 'job_title', 'stage', 'source', 'notes', 'created_at'],
                'erase' => ['name' => __('qalam-crm::messages.privacy_anonymous'), 'email' => null, 'phone' => null, 'job_title' => null, 'notes' => null],
            ],
        ]);

        Hooks::action('qalam-forms.submitted', fn ($form = null, $data = []) => self::quietly(fn () => Crm::fromForm($form, is_array($data) ? $data : [])));
        Hooks::action('qalam-chat.handoff', fn ($conversation = null) => self::quietly(fn () => Crm::fromChat($conversation)));
        Hooks::action('qalam-helpdesk.opened', fn ($ticket = null) => self::quietly(fn () => Crm::fromTicket($ticket)));
        Hooks::filter('dashboard.metrics', function (mixed $metrics) {
            if (! is_array($metrics) || ! auth()->user()?->can('customers.manage')) {
                return $metrics;
            }

            $open = (float) Deal::query()->whereIn('stage', Deal::OPEN)->sum('value');
            $overdue = Task::query()->overdue()->count();
            $series = [];

            for ($i = 5; $i >= 0; $i--) {
                $start = now()->startOfMonth()->subMonthsNoOverflow($i);
                $series[] = (float) Deal::query()->where('stage', 'won')->whereBetween('closed_at', [$start, $start->copy()->endOfMonth()])->sum('value');
            }

            $metrics[] = [
                'key' => 'qalam-crm.pipeline',
                'label' => __('qalam-crm::messages.dashboard_label'),
                'icon' => 'heroicon-o-funnel',
                'sort' => 41,
                'value' => Crm::money($open),
                'series' => $series,
                'delta' => null,
                'url' => Pipeline::getUrl(),
                'attention' => $overdue > 0 ? ['count' => $overdue, 'text' => trans_choice('qalam-crm::messages.dashboard_overdue', $overdue, ['count' => $overdue]), 'tone' => 'tint', 'url' => TaskResource::getUrl('index')] : null,
            ];

            return $metrics;
        });
    }

    public function adminResources(): array
    {
        return [ContactResource::class, CompanyResource::class, DealResource::class, TaskResource::class];
    }

    public function adminPages(): array
    {
        return [Pipeline::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Crm::digest())->dailyAt('07:00')->name('qalam-crm:digest')->withoutOverlapping();
    }

    private static function quietly(callable $run): void
    {
        try {
            $run();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
