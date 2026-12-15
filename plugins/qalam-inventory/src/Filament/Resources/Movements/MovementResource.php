<?php

namespace QalamInventory\Filament\Resources\Movements;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamInventory\Filament\Resources\Movements\Pages\ListMovements;
use QalamInventory\Filament\Resources\Shared;
use QalamInventory\Models\Movement;
use QalamInventory\Models\Warehouse;

class MovementResource extends Resource
{
    use Shared;

    protected static ?string $model = Movement::class;

    protected static ?string $slug = 'qalam-inventory-movements';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return self::t('movements');
    }

    public static function getModelLabel(): string
    {
        return self::t('movement');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('movements');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['item:id,name,sku', 'warehouse:id,name', 'user:id,name']))
            ->columns([
                TextColumn::make('created_at')->label($t('date'))->formatStateUsing(fn ($state) => qalam_admin_date($state)),
                TextColumn::make('item.name')->label($t('item'))->searchable()->description(fn (Movement $m) => $m->item?->sku),
                TextColumn::make('warehouse.name')->label($t('warehouse')),
                TextColumn::make('kind')->label($t('kind'))->badge()->formatStateUsing(fn ($state) => $t('kind_'.$state))
                    ->color(fn ($state) => match ($state) {
                        'receive', 'return', 'transfer_in' => 'success',
                        'sale', 'transfer_out' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('change')->label($t('change'))->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '').$state)
                    ->color(fn ($state) => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('balance')->label($t('balance')),
                TextColumn::make('reference')->label($t('reference'))->placeholder('—')->searchable(),
                TextColumn::make('user.name')->label($t('by'))->placeholder('—')->description(fn (Movement $m) => $m->note),
            ])
            ->filters([
                SelectFilter::make('kind')->label($t('kind'))->options(Movement::kinds()),
                SelectFilter::make('warehouse_id')->label($t('warehouse'))->options(fn () => Warehouse::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('item_id')->label($t('item'))->relationship('item', 'name')->searchable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMovements::route('/')];
    }
}
