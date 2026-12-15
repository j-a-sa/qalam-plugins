<?php

namespace QalamCrm\Filament\Resources\Tasks;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamCrm\Crm;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Deals\DealResource;
use QalamCrm\Filament\Resources\Tasks\Pages\CreateTask;
use QalamCrm\Filament\Resources\Tasks\Pages\EditTask;
use QalamCrm\Filament\Resources\Tasks\Pages\ListTasks;
use QalamCrm\Models\Deal;
use QalamCrm\Models\Task;
use UnitEnum;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $slug = 'qalam-crm-tasks';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ContactResource::group();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-crm::messages.tasks');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-crm::messages.task');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-crm::messages.tasks');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Task::query()->open()->where('assigned_to', auth()->id())->where('due_at', '<=', now()->endOfDay())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function canViewAny(): bool
    {
        return ContactResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('task_title'))->required()->maxLength(200)->columnSpanFull(),
                DateTimePicker::make('due_at')->label($t('due_at'))->seconds(false)->native(false),
                Select::make('assigned_to')->label($t('assigned'))->options(fn () => Crm::team())->default(fn () => auth()->id())->placeholder('—'),
                Select::make('contact_id')->label($t('contact'))->options(fn () => DealResource::contactOptions())->searchable()->placeholder('—'),
                Select::make('deal_id')->label($t('deal'))->options(fn () => Deal::query()->whereIn('stage', Deal::OPEN)->latest('id')->limit(300)->pluck('title', 'id')->all())->searchable()->placeholder('—'),
                Textarea::make('notes')->label($t('notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['contact:id,name', 'deal:id,title', 'assignee:id,name']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $table
            ->defaultSort('due_at')
            ->columns([
                TextColumn::make('title')->label($t('task_title'))->searchable()->weight('bold')
                    ->description(fn (Task $r) => implode(' · ', array_filter([$r->contact?->name, $r->deal?->title]))),
                TextColumn::make('due_at')->label($t('due_at'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->placeholder($t('no_due'))->sortable()
                    ->color(fn (Task $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('assignee.name')->label($t('assigned'))->placeholder('—'),
                TextColumn::make('done_at')->label($t('status'))->badge()->state(fn (Task $r) => $r->done_at ? $t('done') : ($r->isOverdue() ? $t('overdue') : $t('pending')))
                    ->color(fn (Task $r) => $r->done_at ? 'success' : ($r->isOverdue() ? 'danger' : 'warning')),
            ])
            ->filters([
                TernaryFilter::make('done')->label($t('done'))->queries(
                    true: fn (Builder $q) => $q->whereNotNull('done_at'),
                    false: fn (Builder $q) => $q->whereNull('done_at'),
                )->default(false),
                SelectFilter::make('assigned_to')->label($t('assigned'))->options(fn () => Crm::team()),
            ])
            ->recordActions([
                Action::make('done')->label($t('mark_done'))->icon('heroicon-o-check')->color('success')->iconButton()
                    ->visible(fn (Task $r) => ! $r->done_at)->action(fn (Task $r) => $r->update(['done_at' => now()])),
                Action::make('contact')->label($t('open_contact'))->icon('heroicon-o-user')->color('gray')->iconButton()
                    ->visible(fn (Task $r) => (bool) $r->contact_id)->url(fn (Task $r) => ContactResource::getUrl('view', ['record' => $r->contact_id])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('done')->label($t('mark_done'))->icon('heroicon-o-check')
                    ->action(fn (Collection $records) => $records->each(fn (Task $r) => $r->done_at ? null : $r->update(['done_at' => now()]))),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }
}
