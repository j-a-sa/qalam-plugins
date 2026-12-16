<?php

namespace QalamInventory\Filament\Resources\Suppliers;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamInventory\Filament\Resources\Shared;
use QalamInventory\Filament\Resources\Suppliers\Pages\ManageSuppliers;
use QalamInventory\Models\Supplier;

class SupplierResource extends Resource
{
    use Shared;

    protected static ?string $model = Supplier::class;

    protected static ?string $slug = 'qalam-inventory-suppliers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return self::t('suppliers');
    }

    public static function getModelLabel(): string
    {
        return self::t('supplier');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('suppliers');
    }

    public static function fields(): array
    {
        $t = fn (string $key) => self::t($key);

        return [
            TextInput::make('name')->label($t('name'))->required()->maxLength(200),
            TextInput::make('contact_name')->label($t('contact_name'))->maxLength(160),
            TextInput::make('email')->label($t('email'))->email()->maxLength(190),
            TextInput::make('phone')->label($t('phone'))->tel()->maxLength(30),
            TextInput::make('vat')->label($t('vat'))->maxLength(20),
            TextInput::make('city')->label($t('city'))->maxLength(80),
            Textarea::make('notes')->label($t('notes'))->rows(2)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(self::fields());
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->sortable()->description(fn (Supplier $s) => $s->contact_name),
                TextColumn::make('email')->label($t('email'))->searchable()->placeholder('—'),
                TextColumn::make('phone')->label($t('phone'))->placeholder('—'),
                TextColumn::make('orders_count')->label($t('purchase_orders'))->counts('orders'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->visible(fn (Supplier $s) => ! $s->orders()->exists())]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
