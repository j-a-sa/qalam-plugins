<?php

namespace QalamInventory\Filament\Resources\Warehouses;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamInventory\Filament\Resources\Shared;
use QalamInventory\Filament\Resources\Warehouses\Pages\ManageWarehouses;
use QalamInventory\Inventory;
use QalamInventory\Models\Warehouse;

class WarehouseResource extends Resource
{
    use Shared;

    protected static ?string $model = Warehouse::class;

    protected static ?string $slug = 'qalam-inventory-warehouses';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return self::t('warehouses');
    }

    public static function getModelLabel(): string
    {
        return self::t('warehouse');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('warehouses');
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(2)->components([
            TextInput::make('name')->label($t('name'))->required()->maxLength(160),
            TextInput::make('code')->label($t('code'))->maxLength(20)->unique(ignoreRecord: true),
            Select::make('branch_id')->label($t('branch'))->native(false)->options(fn () => Inventory::branchOptions())->placeholder('—')
                ->visible(fn () => Inventory::branchesActive()),
            TextInput::make('address')->label($t('address'))->maxLength(300),
            Toggle::make('is_online')->label($t('is_online'))->helperText($t('is_online_help'))->visible(fn () => Inventory::storeActive())->columnSpanFull(),
            Toggle::make('is_active')->label($t('active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->description(fn (Warehouse $w) => $w->address),
                TextColumn::make('code')->label($t('code'))->placeholder('—'),
                TextColumn::make('branch_id')->label($t('branch'))->formatStateUsing(fn ($state, Warehouse $w) => $w->branchName())->placeholder('—')
                    ->visible(fn () => Inventory::branchesActive()),
                IconColumn::make('is_online')->label($t('is_online'))->boolean()->visible(fn () => Inventory::storeActive()),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->visible(fn (Warehouse $w) => ! \QalamInventory\Models\PurchaseOrder::query()->where('warehouse_id', $w->id)->exists())]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWarehouses::route('/')];
    }
}
