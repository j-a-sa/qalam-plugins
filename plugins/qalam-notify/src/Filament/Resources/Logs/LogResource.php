<?php

namespace QalamNotify\Filament\Resources\Logs;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use QalamNotify\Filament\Resources\Automations\AutomationResource;
use QalamNotify\Filament\Resources\Logs\Pages\ListLogs;
use QalamNotify\Models\LogEntry;
use UnitEnum;

class LogResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = LogEntry::class;

    protected static ?string $slug = 'qalam-notify/log';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?int $navigationSort = 75;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-notify::messages.log');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-notify::messages.log_entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-notify::messages.log');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-notify::messages.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label($t('time'))->dateTime()->sortable(),
                TextColumn::make('automation.name')->label($t('automation'))->placeholder('—')->limit(40),
                TextColumn::make('channel')->label($t('channel'))->badge()->formatStateUsing(fn (string $state) => AutomationResource::channels()[$state] ?? $state),
                TextColumn::make('to')->label($t('to'))->searchable(),
                TextColumn::make('body')->label($t('message'))->limit(60)->tooltip(fn (LogEntry $record) => $record->body)->wrap(),
                IconColumn::make('ok')->label($t('status'))->boolean()->tooltip(fn (LogEntry $record) => $record->error),
            ])
            ->filters([
                SelectFilter::make('channel')->label($t('channel'))->options(AutomationResource::channels()),
                TernaryFilter::make('ok')->label($t('status'))->trueLabel($t('delivered'))->falseLabel($t('failed')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLogs::route('/')];
    }
}
