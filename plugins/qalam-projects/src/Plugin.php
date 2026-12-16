<?php

namespace QalamProjects;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamProjects\Filament\Resources\Projects\ProjectResource;
use QalamProjects\Filament\Resources\Time\TimeEntryResource;
use QalamProjects\Models\Project;
use QalamProjects\Models\TimeEntry;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('qalam-crm.documents', function ($rows, $contact = null) {
            if (! is_array($rows) || ! $contact) {
                return $rows;
            }

            try {
                foreach (Project::query()->where('contact_id', $contact->id)->latest('id')->limit(50)->get() as $project) {
                    $rows[] = [
                        'type' => __('qalam-projects::messages.project'),
                        'number' => $project->code ?: $project->name,
                        'date' => $project->starts_on ?? $project->created_at,
                        'status' => Project::statuses()[$project->status] ?? $project->status,
                        'total' => null,
                        'url' => ProjectResource::getUrl('view', ['record' => $project]),
                    ];
                }
            } catch (Throwable $e) {
                report($e);
            }

            return $rows;
        });

        Hooks::filter('dashboard.metrics', function (mixed $metrics) {
            if (! is_array($metrics) || ! Projects::canManage()) {
                return $metrics;
            }

            $series = [];

            for ($i = 5; $i >= 0; $i--) {
                $start = now()->startOfMonth()->subMonthsNoOverflow($i);
                $series[] = Projects::decimalHours(TimeEntry::query()->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $start->copy()->endOfMonth()->toDateString())->sum('minutes'));
            }

            $late = Project::query()->whereIn('status', Project::OPEN)->whereNotNull('due_on')->whereDate('due_on', '<', now()->toDateString())->count();
            $metrics[] = [
                'key' => 'qalam-projects.hours',
                'label' => __('qalam-projects::messages.dashboard_label'),
                'icon' => 'heroicon-o-clock',
                'sort' => 45,
                'value' => $series[5],
                'series' => $series,
                'delta' => round($series[5] - $series[4], 2),
                'url' => TimeEntryResource::getUrl('index'),
                'attention' => $late > 0 ? ['count' => $late, 'text' => trans_choice('qalam-projects::messages.dashboard_late', $late, ['count' => $late]), 'tone' => 'tint', 'url' => ProjectResource::getUrl('index')] : null,
            ];

            return $metrics;
        });
    }

    public function adminResources(): array
    {
        return [ProjectResource::class, TimeEntryResource::class];
    }
}
