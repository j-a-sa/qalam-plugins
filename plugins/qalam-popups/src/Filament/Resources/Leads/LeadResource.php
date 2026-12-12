<?php

namespace QalamPopups\Filament\Resources\Leads;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamPopups\Filament\Resources\Leads\Pages\ListLeads;
use QalamPopups\Filament\Resources\Popups\PopupResource;
use QalamPopups\Models\Lead;
use UnitEnum;

class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static ?string $slug = 'qalam-popups/leads';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?int $navigationSort = 48;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-popups::messages.leads');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-popups::messages.leads');
    }

    public static function canViewAny(): bool
    {
        return PopupResource::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-popups::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label($t('email'))->searchable()->copyable(),
                TextColumn::make('popup.name')->label($t('popup'))->placeholder('—'),
                TextColumn::make('page')->label($t('page'))->limit(40)->placeholder('—'),
                TextColumn::make('created_at')->label($t('date'))->since()->sortable(),
            ])
            ->filters([SelectFilter::make('popup_id')->label($t('popup'))->relationship('popup', 'name')])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLeads::route('/')];
    }
}
