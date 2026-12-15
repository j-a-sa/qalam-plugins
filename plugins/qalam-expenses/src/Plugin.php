<?php

namespace QalamExpenses;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamExpenses\Filament\Pages\Report;
use QalamExpenses\Filament\Resources\Accounts\AccountResource;
use QalamExpenses\Filament\Resources\Categories\CategoryResource;
use QalamExpenses\Filament\Resources\Entries\EntryResource;
use QalamExpenses\Models\Entry;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::action('qalam-inventory.received', function ($order = null, $quantity = 0, $value = 0) {
            try {
                Expenses::fromPurchase($order, (int) $quantity, (float) $value);
            } catch (Throwable $e) {
                report($e);
            }
        });

        Hooks::filter('dashboard.metrics', function (mixed $metrics) {
            if (! is_array($metrics) || ! Expenses::canManage()) {
                return $metrics;
            }

            $series = [];

            for ($i = 5; $i >= 0; $i--) {
                $start = now()->startOfMonth()->subMonthsNoOverflow($i);
                $series[] = round((float) Entry::query()->where('type', 'expense')->whereDate('entry_date', '>=', $start->toDateString())->whereDate('entry_date', '<=', $start->copy()->endOfMonth()->toDateString())->sum('amount'), 2);
            }

            $metrics[] = [
                'key' => 'qalam-expenses.month',
                'label' => __('qalam-expenses::messages.dashboard_label'),
                'icon' => 'heroicon-o-banknotes',
                'sort' => 43,
                'value' => Expenses::money($series[5]),
                'series' => $series,
                'delta' => null,
                'url' => Report::getUrl(),
                'attention' => null,
            ];

            return $metrics;
        });
    }

    public function adminResources(): array
    {
        return [EntryResource::class, AccountResource::class, CategoryResource::class];
    }

    public function adminPages(): array
    {
        return [Report::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Expenses::repeatDue())->dailyAt('01:30')->name('qalam-expenses:repeat')->withoutOverlapping();
    }
}
