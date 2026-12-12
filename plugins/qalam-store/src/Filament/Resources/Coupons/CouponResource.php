<?php

namespace QalamStore\Filament\Resources\Coupons;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamStore\Filament\Resources\Coupons\Pages\CreateCoupon;
use QalamStore\Filament\Resources\Coupons\Pages\EditCoupon;
use QalamStore\Filament\Resources\Coupons\Pages\ListCoupons;
use QalamStore\Filament\Resources\Orders\OrderResource;
use QalamStore\Models\Coupon;
use QalamStore\Support\Money;
use UnitEnum;

class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static ?string $slug = 'qalam-store/coupons';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?int $navigationSort = 55;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return OrderResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::messages.coupons');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::messages.coupon');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::messages.coupons');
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
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('code')->label($t('coupon_code'))->required()->maxLength(40)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr', 'style' => 'text-transform:uppercase']),
                Select::make('type')->label($t('coupon_type'))->options(['percent' => $t('coupon_percent'), 'fixed' => $t('coupon_fixed'), 'free_shipping' => $t('coupon_free_shipping')])->default('percent')->required()->native(false)->live(),
                TextInput::make('value')->label($t('coupon_percent_value'))->numeric()->minValue(1)->maxValue(100)->required()->visible(fn (Get $get) => $get('type') === 'percent'),
                $money('value')->label($t('coupon_fixed_value'))->required()->visible(fn (Get $get) => $get('type') === 'fixed'),
                $money('min_subtotal')->label($t('coupon_minimum_value')),
                TextInput::make('max_uses')->label($t('coupon_max_uses'))->numeric()->minValue(1)->helperText($t('coupon_max_uses_help')),
                DateTimePicker::make('starts_at')->label($t('coupon_starts')),
                DateTimePicker::make('ends_at')->label($t('coupon_ends'))->after('starts_at'),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label($t('coupon_code'))->searchable()->weight('bold')->copyable(),
                TextColumn::make('type')->label($t('coupon_type'))->formatStateUsing(fn (Coupon $r) => match ($r->type) {
                    'percent' => $r->value.'%',
                    'fixed' => Money::format($r->value),
                    default => $t('coupon_free_shipping'),
                }),
                TextColumn::make('used')->label($t('coupon_used'))->formatStateUsing(fn (Coupon $r) => $r->used.($r->max_uses ? ' / '.$r->max_uses : '')),
                TextColumn::make('ends_at')->label($t('coupon_ends'))->dateTime()->placeholder('—'),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoupons::route('/'),
            'create' => CreateCoupon::route('/create'),
            'edit' => EditCoupon::route('/{record}/edit'),
        ];
    }
}
