<?php

namespace QalamHr;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamHr\Filament\Resources\Departments\DepartmentResource;
use QalamHr\Filament\Resources\Documents\DocumentResource;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Filament\Resources\Leaves\LeaveResource;
use QalamHr\Models\Employee;
use QalamHr\Models\Leave;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-hr' => [
                'label' => fn () => __('qalam-hr::messages.privacy_label'),
                'model' => Employee::class,
                'email' => 'email',
                'export' => ['number', 'name', 'email', 'phone', 'national_id', 'nationality', 'job_title', 'contract_type', 'status', 'created_at'],
                'erase' => PersonalData::KEEP,
                'reason' => fn () => __('qalam-hr::messages.privacy_kept'),
            ],
        ]);

        Hooks::action('qalam-jobs.hired', function ($application = null) {
            try {
                Hr::fromApplication($application);
            } catch (Throwable $e) {
                report($e);
            }
        });

        Hooks::filter('dashboard.metrics', function (mixed $metrics) {
            if (! is_array($metrics) || ! Hr::canManage()) {
                return $metrics;
            }

            $series = [];

            for ($i = 5; $i >= 0; $i--) {
                $end = now()->startOfMonth()->subMonthsNoOverflow($i)->endOfMonth();
                $series[] = Employee::query()->where(fn ($q) => $q->whereNull('hired_on')->orWhereDate('hired_on', '<=', $end->toDateString()))
                    ->where(fn ($q) => $q->whereNull('left_on')->orWhereDate('left_on', '>', $end->toDateString()))->count();
            }

            $pending = Leave::query()->where('status', 'pending')->count();
            $metrics[] = [
                'key' => 'qalam-hr.headcount',
                'label' => __('qalam-hr::messages.dashboard_label'),
                'icon' => 'heroicon-o-identification',
                'sort' => 44,
                'value' => Employee::query()->current()->count(),
                'series' => $series,
                'delta' => $series[5] - $series[4],
                'url' => EmployeeResource::getUrl('index'),
                'attention' => $pending > 0 ? ['count' => $pending, 'text' => trans_choice('qalam-hr::messages.dashboard_pending', $pending, ['count' => $pending]), 'tone' => 'tint', 'url' => LeaveResource::getUrl('index')] : null,
            ];

            return $metrics;
        });
    }

    public function adminResources(): array
    {
        return [EmployeeResource::class, LeaveResource::class, DocumentResource::class, DepartmentResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Hr::remindDocuments())->dailyAt('08:00')->name('qalam-hr:documents')->withoutOverlapping();
    }
}
