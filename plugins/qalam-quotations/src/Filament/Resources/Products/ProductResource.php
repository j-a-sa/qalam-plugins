<?php

namespace QalamQuotations\Filament\Resources\Products;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use QalamQuotations\Access;
use QalamQuotations\Filament\Resources\Products\Pages\CreateProduct;
use QalamQuotations\Filament\Resources\Products\Pages\EditProduct;
use QalamQuotations\Filament\Resources\Products\Pages\ListProducts;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Models\Product;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'qalam-quotation-products';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return QuotationResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return QuotationResource::t('products');
    }

    public static function getModelLabel(): string
    {
        return QuotationResource::t('product');
    }

    public static function getPluralModelLabel(): string
    {
        return QuotationResource::t('products');
    }

    public static function canViewAny(): bool
    {
        return Access::allowed();
    }

    public static function canCreate(): bool
    {
        return Access::allowed();
    }

    public static function canEdit($record): bool
    {
        return Access::allowed();
    }

    public static function canDelete($record): bool
    {
        return Access::allowed();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => QuotationResource::t($key);
        $ltr = ['dir' => 'ltr'];

        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                TextInput::make('name_ar')->label($t('name_ar'))->required()->maxLength(200)->columnSpan(2),
                TextInput::make('name_en')->label($t('name_en'))->maxLength(200)->columnSpan(2)->extraInputAttributes($ltr),
                TextInput::make('price')->label($t('unit_price'))->numeric()->minValue(0)->required()->default(0)->suffix(fn () => \App\Core\Business\Currency::code())->extraInputAttributes($ltr),
                TextInput::make('unit_ar')->label($t('unit_ar'))->maxLength(40),
                TextInput::make('unit_en')->label($t('unit_en'))->maxLength(40)->extraInputAttributes($ltr),
                TextInput::make('sku')->label($t('sku'))->maxLength(80)->extraInputAttributes($ltr),
                Textarea::make('description')->label($t('item_description'))->rows(3)->maxLength(2000)->columnSpanFull(),
                Toggle::make('taxable')->label($t('taxable'))->default(true),
                Toggle::make('is_active')->label($t('active'))->default(true),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => QuotationResource::t($key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name_ar')->label($t('name_ar'))->searchable()->weight('bold')
                    ->description(fn (Product $r) => $r->name_en),
                TextColumn::make('sku')->label($t('sku'))->searchable()->toggleable(),
                TextColumn::make('unit_ar')->label($t('unit_ar'))->toggleable(),
                TextColumn::make('price')->label($t('unit_price'))->sortable()
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 2).' '.\App\Core\Business\Currency::code()),
                IconColumn::make('taxable')->label($t('taxable'))->boolean(),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
