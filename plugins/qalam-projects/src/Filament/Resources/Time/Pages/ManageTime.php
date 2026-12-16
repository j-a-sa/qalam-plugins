<?php

namespace QalamProjects\Filament\Resources\Time\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use QalamProjects\Filament\Resources\Projects\ProjectResource;
use QalamProjects\Filament\Resources\Time\TimeEntryResource;
use QalamProjects\Models\Project;
use QalamProjects\Models\TimeEntry;
use QalamProjects\Projects;

class ManageTime extends ManageRecords
{
    protected static string $resource = TimeEntryResource::class;

    public function getSubheading(): ?string
    {
        $week = (int) TimeEntry::query()->where('user_id', auth()->id())->whereDate('work_date', '>=', Projects::weekStart()->toDateString())->sum('minutes');
        $running = Projects::running();

        return ProjectResource::t('week_total', ['time' => Projects::hours($week)])
            .($running ? ' · '.ProjectResource::t('timer_on', ['project' => $running->project?->name, 'since' => $running->started_at->format('H:i')]) : '');
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => ProjectResource::t($key, $r);
        $running = Projects::running();

        return [
            Action::make('stop')->label($t('stop_timer'))->icon('heroicon-o-stop')->color('danger')
                ->visible((bool) $running)
                ->action(function () {
                    $entry = Projects::running();

                    if ($entry) {
                        Projects::stop($entry);
                        Notification::make()->success()->title(ProjectResource::t('timer_stopped', ['time' => Projects::hours($entry->minutes)]))->send();
                    }
                }),
            Action::make('start')->label($t('start_timer'))->icon('heroicon-o-play')->color('gray')
                ->visible(! $running)
                ->schema([
                    Select::make('project_id')->label($t('project'))->options(fn () => Projects::projectOptions())->required()->searchable()->live(),
                    Select::make('task_id')->label($t('task'))->options(fn ($get) => Projects::taskOptions((int) $get('project_id')))->placeholder('—'),
                    TextInput::make('note')->label($t('note'))->maxLength(500),
                ])
                ->action(function (array $data) {
                    Projects::start(auth()->user(), Project::query()->findOrFail((int) $data['project_id']), $data['task_id'] ?? null, $data['note'] ?? null);
                    Notification::make()->success()->title(ProjectResource::t('timer_started'))->send();
                }),
            CreateAction::make()->label($t('log_time'))->using(fn (array $data) => TimeEntryResource::store($data)),
        ];
    }
}
