<?php

namespace QalamProjects\Filament\Resources\Projects\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use QalamProjects\Filament\Resources\Projects\ProjectResource;
use QalamProjects\Filament\Resources\Time\TimeEntryResource;
use QalamProjects\Models\Project;
use QalamProjects\Models\Task;
use QalamProjects\Models\TimeEntry;
use QalamProjects\Projects;
use RuntimeException;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    protected string $view = 'qalam-projects::project';

    public function getTitle(): string
    {
        return (string) $this->record->name;
    }

    public function summary(): array
    {
        return Projects::summary($this->record);
    }

    public function board(): array
    {
        $tasks = $this->record->tasks()->with('assignee:id,name')->withSum('entries', 'minutes')->get();

        return collect(Task::STATUSES)->mapWithKeys(fn ($status) => [$status => $tasks->where('status', $status)->values()])->all();
    }

    public function people(): Collection
    {
        return TimeEntry::query()->where('project_id', $this->record->id)->with('user:id,name')
            ->selectRaw('user_id, sum(minutes) as total')->groupBy('user_id')->orderByDesc('total')->get();
    }

    public function recent(): Collection
    {
        return $this->record->entries()->with(['user:id,name', 'task:id,title'])->latest('work_date')->latest('id')->limit(15)->get();
    }

    public function client(): array
    {
        return Projects::client($this->record);
    }

    public function canWork(): bool
    {
        return Projects::canWork($this->record);
    }

    public function move(int $taskId, string $status): void
    {
        abort_unless(Projects::canWork($this->record) && in_array($status, Task::STATUSES, true), 403);
        Task::query()->where('project_id', $this->record->id)->whereKey($taskId)->first()?->update(['status' => $status]);
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => ProjectResource::t($key, $r);
        $project = $this->record;
        $running = Projects::running();
        $mine = $running && (int) $running->project_id === (int) $project->id;

        return [
            Action::make('task')->label($t('add_task'))->icon('heroicon-o-plus')
                ->visible(fn () => Projects::canWork($project))
                ->schema(fn () => ProjectResource::taskFields($project))
                ->action(fn (array $data) => $project->tasks()->create($data))
                ->successNotificationTitle($t('saved')),
            Action::make('editTask')->label($t('edit_task'))->extraAttributes(['class' => 'hidden'])
                ->visible(fn () => Projects::canWork($project))
                ->fillForm(fn (array $arguments) => Task::query()->where('project_id', $project->id)->findOrFail((int) ($arguments['task'] ?? 0))->only(['title', 'status', 'assigned_to', 'due_on', 'estimate_hours', 'notes']))
                ->schema(fn () => ProjectResource::taskFields($project))
                ->action(fn (array $data, array $arguments) => Task::query()->where('project_id', $project->id)->findOrFail((int) ($arguments['task'] ?? 0))->update($data))
                ->successNotificationTitle($t('saved')),
            Action::make('deleteTask')->label($t('delete_task'))->color('danger')->requiresConfirmation()->extraAttributes(['class' => 'hidden'])
                ->visible(fn () => Projects::canWork($project))
                ->action(fn (array $arguments) => Task::query()->where('project_id', $project->id)->whereKey((int) ($arguments['task'] ?? 0))->first()?->delete()),
            Action::make('log')->label($t('log_time'))->icon('heroicon-o-clock')->color('gray')
                ->visible(fn () => Projects::canWork($project))
                ->schema(fn () => TimeEntryResource::entryFields($project->id))
                ->action(fn (array $data) => TimeEntryResource::store($data + ['project_id' => $project->id]))
                ->successNotificationTitle($t('saved')),
            Action::make('timer')->label($mine ? $t('stop_timer') : $t('start_timer'))
                ->icon($mine ? 'heroicon-o-stop' : 'heroicon-o-play')->color($mine ? 'danger' : 'gray')
                ->visible(fn () => Projects::canWork($project) && in_array($project->status, Project::OPEN, true))
                ->action(function () use ($project) {
                    $current = Projects::running();

                    if ($current && (int) $current->project_id === (int) $project->id) {
                        Projects::stop($current);
                        Notification::make()->success()->title(ProjectResource::t('timer_stopped', ['time' => Projects::hours($current->minutes)]))->send();
                    } else {
                        Projects::start(auth()->user(), $project);
                        Notification::make()->success()->title(ProjectResource::t('timer_started'))->send();
                    }
                }),
            Action::make('invoice')->label($t('make_invoice'))->icon('heroicon-o-document-text')->color('gray')
                ->visible(fn () => Projects::canManage() && Projects::active('qalam-invoice') && \QalamInvoice\Access::allowed() && Projects::unbilledMinutes($project) > 0)
                ->requiresConfirmation()
                ->modalDescription(fn () => $t('make_invoice_help', ['hours' => Projects::hours(Projects::unbilledMinutes($project)), 'rate' => Projects::money($project->rate())]))
                ->action(function () use ($project) {
                    try {
                        $invoice = Projects::invoice($project);
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return null;
                    }

                    return redirect(\QalamInvoice\Filament\Resources\Invoices\InvoiceResource::getUrl('edit', ['record' => $invoice]));
                }),
            EditAction::make()->color('gray'),
        ];
    }
}
