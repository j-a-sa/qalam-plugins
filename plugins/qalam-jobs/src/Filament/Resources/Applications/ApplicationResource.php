<?php

namespace QalamJobs\Filament\Resources\Applications;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamJobs\Filament\Resources\Applications\Pages\ListApplications;
use QalamJobs\Filament\Resources\Applications\Pages\ViewApplication;
use QalamJobs\Models\Application;
use QalamJobs\Models\Job;
use UnitEnum;

class ApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static ?string $slug = 'qalam-job-applications';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-plus';

    protected static ?int $navigationSort = 41;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-jobs::messages.applications');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-jobs::messages.application');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-jobs::messages.applications');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Application::query()->where('status', 'new')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('customers.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('job:id,title');
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-jobs::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->weight('bold')->description(fn (Application $r) => $r->email),
                TextColumn::make('job.title')->label($t('job'))->placeholder('—'),
                SelectColumn::make('status')->label($t('status'))->options(Application::statuses())->selectablePlaceholder(false),
                TextColumn::make('created_at')->label($t('applied_at'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->sortable(),
            ])
            ->filters([
                SelectFilter::make('job_id')->label($t('job'))->options(fn () => Job::query()->orderByDesc('id')->pluck('title', 'id')->all()),
                SelectFilter::make('status')->label($t('status'))->options(Application::statuses()),
            ])
            ->recordActions([
                Action::make('cv')->label($t('cv'))->icon('heroicon-o-document-arrow-down')->color('gray')->iconButton()
                    ->visible(fn (Application $r) => filled($r->cv_path))
                    ->url(fn (Application $r) => route('qalam-jobs.cv', $r->id)),
                ViewAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('reject')->label($t('mark_rejected'))->icon('heroicon-o-x-circle')->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->each->update(['status' => 'rejected'])),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApplications::route('/'),
            'view' => ViewApplication::route('/{record}'),
        ];
    }
}
