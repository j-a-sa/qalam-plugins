<?php

namespace QalamProjects\Filament\Resources\Projects;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use QalamProjects\Filament\Resources\Projects\Pages\CreateProject;
use QalamProjects\Filament\Resources\Projects\Pages\EditProject;
use QalamProjects\Filament\Resources\Projects\Pages\ListProjects;
use QalamProjects\Filament\Resources\Projects\Pages\ViewProject;
use QalamProjects\Models\Project;
use QalamProjects\Models\Task;
use QalamProjects\Projects;
use UnitEnum;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $slug = 'qalam-projects';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-projects::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::t('nav');
    }

    public static function getNavigationLabel(): string
    {
        return self::t('projects');
    }

    public static function getModelLabel(): string
    {
        return self::t('project');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('projects');
    }

    public static function canViewAny(): bool
    {
        return Projects::canUse();
    }

    public static function canView(Model $record): bool
    {
        return Projects::canManage() || $record->hasMember(auth()->user());
    }

    public static function canCreate(): bool
    {
        return Projects::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return Projects::canManage();
    }

    public static function canDelete(Model $record): bool
    {
        return Projects::canManage();
    }

    public static function canDeleteAny(): bool
    {
        return Projects::canManage();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with('manager:id,name')->withSum('entries', 'minutes');
    }

    public static function contactOptions(?string $search = null): array
    {
        if (! Projects::active('qalam-crm')) {
            return [];
        }

        return \QalamCrm\Models\Contact::query()
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'email'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->email ? ' — '.$c->email : '')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);
        $crm = Projects::active('qalam-crm');

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(160),
                TextInput::make('code')->label($t('code'))->maxLength(20)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
                Select::make('status')->label($t('status'))->options(Project::statuses())->default('active')->required()->native(false),
                Select::make('manager_id')->label($t('manager'))->options(fn () => Projects::team())->default(fn () => auth()->id())->searchable()->placeholder('—'),
                Select::make('contact_id')->label($t('crm_contact'))->visible($crm)->searchable()->placeholder('—')
                    ->getSearchResultsUsing(fn (string $search) => self::contactOptions($search))
                    ->getOptionLabelUsing(fn ($value) => \QalamCrm\Models\Contact::query()->whereKey($value)->value('name'))
                    ->helperText($t('crm_contact_help'))->columnSpanFull(),
                TextInput::make('client_name')->label($t('client_name'))->maxLength(160),
                TextInput::make('client_email')->label($t('client_email'))->email()->maxLength(190),
                DatePicker::make('starts_on')->label($t('starts_on'))->native(false)->default(now()),
                DatePicker::make('due_on')->label($t('due_on'))->native(false)->afterOrEqual('starts_on'),
                TextInput::make('budget_hours')->label($t('budget_hours'))->numeric()->minValue(0)->maxValue(999999),
                TextInput::make('hourly_rate')->label($t('hourly_rate'))->numeric()->minValue(0)->maxValue(99999999)->suffix($t('currency'))
                    ->placeholder(fn () => (string) Projects::setting('hourly_rate', 0)),
                Toggle::make('billable')->label($t('billable'))->default(true)->helperText($t('billable_help')),
                Select::make('members')->label($t('members'))->relationship('members', 'name')->multiple()->preload()->searchable()
                    ->options(fn () => Projects::team())->columnSpanFull(),
                Textarea::make('description')->label($t('description'))->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (Project $p) => self::getUrl('view', ['record' => $p]))
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable(['name', 'code', 'client_name'])->weight('bold')
                    ->description(fn (Project $p) => implode(' · ', array_filter([$p->code, $p->client_name]))),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Project::statuses()[$state] ?? $state)
                    ->color(fn ($state) => Project::statusColor($state)),
                TextColumn::make('entries_sum_minutes')->label($t('hours'))->default(0)
                    ->formatStateUsing(fn ($state, Project $p) => Projects::hours((int) $state).($p->budget_hours ? ' / '.rtrim(rtrim(number_format((float) $p->budget_hours, 2), '0'), '.') : ''))
                    ->color(fn ($state, Project $p) => $p->budget_hours && (int) $state > (float) $p->budget_hours * 60 ? 'danger' : null),
                TextColumn::make('due_on')->label($t('due_on'))->date()->sortable()->placeholder('—')
                    ->color(fn (Project $p) => $p->isLate() ? 'danger' : null),
                TextColumn::make('manager.name')->label($t('manager'))->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Project::statuses())->multiple()->default(Project::OPEN),
            ])
            ->recordActions([ViewAction::make()->iconButton(), EditAction::make()->iconButton()]);
    }

    public static function taskFields(Project $project): array
    {
        $t = fn (string $key) => self::t($key);
        $team = $project->members()->pluck('users.name', 'users.id')->all();

        if ($project->manager_id && ! isset($team[$project->manager_id])) {
            $team[$project->manager_id] = (string) $project->manager?->name;
        }

        return [
            TextInput::make('title')->label($t('task_title'))->required()->maxLength(200),
            Select::make('status')->label($t('status'))->options(Task::statuses())->default('todo')->required()->native(false),
            Select::make('assigned_to')->label($t('assigned'))->options(array_filter($team))->placeholder('—'),
            DatePicker::make('due_on')->label($t('due_on'))->native(false),
            TextInput::make('estimate_hours')->label($t('estimate_hours'))->numeric()->minValue(0)->maxValue(9999),
            Textarea::make('notes')->label($t('notes'))->rows(2)->maxLength(3000),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'view' => ViewProject::route('/{record}'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }
}
