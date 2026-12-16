<?php

namespace QalamExpenses\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use QalamExpenses\Expenses;
use QalamExpenses\Models\Account;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class Report extends Page
{
    protected static ?string $slug = 'qalam-expenses-report';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 2;

    protected string $view = 'qalam-expenses::report';

    public string $period = 'this_month';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('qalam-expenses::messages.nav');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-expenses::messages.report');
    }

    public function getTitle(): string
    {
        return __('qalam-expenses::messages.report');
    }

    public static function canAccess(): bool
    {
        return Expenses::canManage();
    }

    public function mount(): void
    {
        $period = (string) request()->query('period', 'this_month');
        $this->period = in_array($period, Expenses::PERIODS, true) ? $period : 'this_month';
    }

    public function updatedPeriod(): void
    {
        if (! in_array($this->period, Expenses::PERIODS, true)) {
            $this->period = 'this_month';
        }
    }

    public function range(): array
    {
        return Expenses::period($this->period);
    }

    public function data(): array
    {
        [$from, $to] = $this->range();

        return Expenses::report($from, $to);
    }

    public function accounts(): array
    {
        [, $to] = $this->range();

        return Account::query()->orderBy('name')->get()->map(fn (Account $a) => ['name' => $a->name, 'balance' => $a->balance($to->toDateString()), 'active' => $a->is_active])->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label(__('qalam-expenses::messages.export_csv'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function (): StreamedResponse {
                    [$from, $to] = $this->range();
                    $csv = Expenses::csv($from, $to);

                    return response()->streamDownload(fn () => print($csv), 'expenses-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }
}
