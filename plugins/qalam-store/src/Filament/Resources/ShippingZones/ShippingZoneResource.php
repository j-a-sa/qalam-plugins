<?php

namespace QalamStore\Filament\Resources\ShippingZones;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamStore\Filament\Resources\Orders\OrderResource;
use QalamStore\Filament\Resources\ShippingZones\Pages\CreateShippingZone;
use QalamStore\Filament\Resources\ShippingZones\Pages\EditShippingZone;
use QalamStore\Filament\Resources\ShippingZones\Pages\ListShippingZones;
use QalamStore\Models\ShippingZone;
use QalamStore\Support\Money;
use UnitEnum;

class ShippingZoneResource extends Resource
{
    protected static ?string $model = ShippingZone::class;

    protected static ?string $slug = 'qalam-store/shipping-zones';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 57;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return OrderResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::messages.shipping_zones');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::messages.shipping_zone');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::messages.shipping_zones');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('sales.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);
        $money = fn (string $name) => TextInput::make($name)->numeric()->minValue(0)->step(0.01)
            ->formatStateUsing(fn ($state) => $state !== null ? Money::decimal((int) $state) : null)
            ->dehydrateStateUsing(fn ($state) => filled($state) ? Money::fromInput($state) : null);

        return $schema->components([
            Section::make()->description($t('shipping_zones_help'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('zone_name'))->required()->maxLength(120),
                TextInput::make('delivery')->label($t('zone_delivery'))->maxLength(80)->placeholder($t('zone_delivery_hint')),
                TagsInput::make('cities')->label($t('zone_cities'))->helperText($t('zone_cities_help'))->required()->columnSpanFull()
                    ->nestedRecursiveRules(['max:80']),
                $money('fee')->label($t('zone_fee'))->required()->default(0),
                \Filament\Forms\Components\Select::make('rate_carrier')->label(__('qalam-store::shipping.rate_carrier'))->helperText(__('qalam-store::shipping.rate_carrier_help'))->native(false)
                    ->options(['aramex' => __('qalam-store::shipping.aramex')])->placeholder(__('qalam-store::shipping.rate_none')),
                $money('free_over')->label($t('zone_free_over'))->helperText($t('zone_free_over_help')),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label($t('zone_name'))->searchable()->weight('bold'),
                TextColumn::make('cities')->label($t('zone_cities'))->badge()->limitList(4),
                TextColumn::make('fee')->label($t('zone_fee'))->formatStateUsing(fn ($state) => Money::format((int) $state)),
                TextColumn::make('delivery')->label($t('zone_delivery'))->placeholder('—'),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShippingZones::route('/'),
            'create' => CreateShippingZone::route('/create'),
            'edit' => EditShippingZone::route('/{record}/edit'),
        ];
    }
}
