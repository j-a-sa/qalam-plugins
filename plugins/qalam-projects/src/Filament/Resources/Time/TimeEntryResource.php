<?php

namespace QalamProjects\Filament\Resources\Time;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use QalamProjects\Filament\Resources\Projects\ProjectResource;
use QalamProjects\Filament\Resources\Time\Pages\ManageTime;
use QalamProjects\Models\Project;
use QalamProjects\Models\TimeEntry;
use QalamProjects\Projects;
use UnitEnum;

class TimeEntryResource extends Resource
{
    protected static ?string $model = TimeEntry::class;

    protected static ?string $slug = 'qalam-projects-time';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ProjectResource::t('nav');
    }

    public static function getNavigationLabel(): string
    {
        return ProjectResource::t('timesheet');
    }

    public static function getModelLabel(): string
    {
        return ProjectResource::t('time_entry');
    }

    public static function getPluralModelLabel(): string
    {
        return ProjectResource::t('timesheet');
    }

    public static function canViewAny(): bool
    {
        return Projects::canUse();
    }

    public static function canEdit(Model $record): bool
    {
        return ! $record->isLocked() && (Projects::canManage() || (int) $record->user_id === (int) auth()->id());
    }

    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record);
    }

    public static function canDeleteAny(): bool
    {
        return Projects::canManage();
    }

    public static function getNavigationBadge(): ?string
    {
        return Projects::running() ? '●' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['project:id,name', 'task:id,title', 'user:id,name']);

        return Projects::canManage() ? $query : $query->where('user_id', auth()->id());
    }

    public static function entryFields(?int $projectId = null): array
    {
        $t = fn (string $key) => ProjectResource::t($key);

        return [
            Select::make('project_id')->label($t('project'))->options(fn () => Projects::projectOptions())->required($projectId === null)->searchable()->live()
                ->hidden($projectId !== null),
            Select::make('task_id')->label($t('task'))->options(fn ($get) => Projects::taskOptions($projectId ?? (int) $get('project_id')))->placeholder('—'),
            DatePicker::make('work_date')->label($t('work_date'))->required()->native(false)->default(now())->maxDate(now()->addDay()),
            TextInput::make('duration')->label($t('duration'))->required()->regex('/^(\d{1,2}:[0-5]\d|\d{1,2}([.,]\d{1,2})?)$/')
                ->helperText($t('duration_help'))->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'decimal']),
            TextInput::make('note')->label($t('note'))->maxLength(500),
            Toggle::make('billable')->label($t('billable'))->default(fn ($get) => (bool) (Project::query()->whereKey($projectId ?? (int) $get('project_id'))->value('billable') ?? true)),
        ];
    }

    public static function store(array $data, ?TimeEntry $entry = null): TimeEntry
    {
        $project = Project::query()->findOrFail((int) ($data['project_id'] ?? $entry?->project_id));
        abort_unless(Projects::canWork($project), 403);
        abort_if($entry && ! self::canEdit($entry), 403);

        $values = [
            'project_id' => $project->id,
            'task_id' => $data['task_id'] ?? null,
            'work_date' => $data['work_date'],
            'minutes' => Projects::minutesFrom($data['duration'] ?? 0),
            'note' => $data['note'] ?? null,
            'billable' => (bool) ($data['billable'] ?? true),
        ];

        if ($entry) {
            $entry->update($values);

            return $entry;
        }

        return TimeEntry::query()->create($values + ['user_id' => auth()->id()]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(self::entryFields());
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => ProjectResource::t($key);

        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label($t('work_date'))->date()->sortable(),
                TextColumn::make('project.name')->label($t('project'))->searchable()->weight('bold')
                    ->description(fn (TimeEntry $e) => implode(' · ', array_filter([$e->task?->title, $e->note]))),
                TextColumn::make('minutes')->label($t('duration'))
                    ->formatStateUsing(fn ($state, TimeEntry $e) => $e->isRunning() ? $t('running') : Projects::hours($state))
                    ->color(fn (TimeEntry $e) => $e->isRunning() ? 'danger' : null),
                TextColumn::make('user.name')->label($t('person'))->visible(fn () => Projects::canManage()),
                IconColumn::make('billable')->label($t('billable'))->boolean()->toggleable(),
                TextColumn::make('invoiced_at')->label($t('invoiced'))->badge()->formatStateUsing(fn () => $t('invoiced'))->color('success')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('project_id')->label($t('project'))->options(fn () => Project::query()->visibleTo(auth()->user())->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('user_id')->label($t('person'))->options(fn () => Projects::team())->visible(fn () => Projects::canManage()),
                TernaryFilter::make('unbilled')->label($t('unbilled'))->queries(
                    true: fn (Builder $q) => $q->unbilled(),
                    false: fn (Builder $q) => $q->whereNotNull('invoiced_at'),
                ),
                Filter::make('week')->label($t('this_week'))->query(fn (Builder $q) => $q->whereDate('work_date', '>=', Projects::weekStart()->toDateString())),
            ])
            ->recordActions([
                EditAction::make()->iconButton()
                    ->fillForm(fn (TimeEntry $e) => ['project_id' => $e->project_id, 'task_id' => $e->task_id, 'work_date' => $e->work_date, 'duration' => Projects::hours($e->minutes), 'note' => $e->note, 'billable' => $e->billable])
                    ->using(fn (TimeEntry $record, array $data) => self::store($data, $record)),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTime::route('/')];
    }
}
