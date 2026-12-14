<?php

namespace QalamStore\Filament\Resources\Products;

use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamStore\Filament\Resources\Products\Pages\CreateProduct;
use QalamStore\Filament\Resources\Products\Pages\EditProduct;
use QalamStore\Filament\Resources\Products\Pages\ListProducts;
use QalamStore\Models\Product;
use QalamStore\Support\Money;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'qalam-store/products';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?int $navigationSort = 50;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return \QalamStore\Filament\Resources\Orders\OrderResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::messages.products');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::messages.product');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::messages.products');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('sales.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('product_name'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('price')->label($t('price_sar'))->required()->numeric()->minValue(0)->step(0.01)
                    ->formatStateUsing(fn ($state) => $state !== null ? Money::decimal((int) $state) : null)
                    ->dehydrateStateUsing(fn ($state) => Money::fromInput($state)),
                TextInput::make('compare_price')->label($t('compare_price'))->numeric()->minValue(0)->step(0.01)->helperText($t('compare_help'))
                    ->formatStateUsing(fn ($state) => $state !== null ? Money::decimal((int) $state) : null)
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? Money::fromInput($state) : null),
                TextInput::make('category')->label($t('category'))->maxLength(80)->datalist(fn () => Product::categories()),
                TextInput::make('sku')->label($t('sku'))->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('stock')->label($t('stock'))->numeric()->minValue(0)->helperText($t('stock_help')),
                TextInput::make('weight')->label(__('qalam-store::shipping.product_weight'))->helperText(__('qalam-store::shipping.product_weight_help'))->numeric()->minValue(0)->maxValue(1000)->step(0.001),
                \Filament\Forms\Components\Select::make('download_id')->label($t('download_file'))->helperText($t('download_file_help'))->native(false)->searchable()->columnSpanFull()
                    ->options(fn () => \QalamDownloads\Models\File::query()->where('access', 'store')->orderBy('title')->pluck('title', 'id')->all())
                    ->visible(fn () => class_exists(\QalamDownloads\Models\File::class) && app(\App\Plugins\PluginManager::class)->instance('qalam-downloads') !== null),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(300)->columnSpanFull(),
                Textarea::make('description')->label($t('description'))->rows(8)->maxLength(20000)->columnSpanFull(),
            ]),
            Section::make(__('qalam-store::subscriptions.section'))->description(__('qalam-store::subscriptions.section_help'))->columns(4)->columnSpanFull()->collapsible()->schema([
                \Filament\Forms\Components\Select::make('subscription_interval')->label(__('qalam-store::subscriptions.interval'))->options(\QalamStore\Subscriptions\Interval::options())
                    ->placeholder(__('qalam-store::subscriptions.not_subscription'))->native(false)->live(),
                TextInput::make('subscription_renewals')->label(__('qalam-store::subscriptions.renewals_limit'))->helperText(__('qalam-store::subscriptions.renewals_limit_help'))->numeric()->minValue(1)->maxValue(1000)
                    ->visible(fn ($get) => filled($get('subscription_interval'))),
                TextInput::make('subscription_signup_fee')->label(__('qalam-store::subscriptions.signup_fee'))->numeric()->minValue(0)->step(0.01)->default(0)
                    ->formatStateUsing(fn ($state) => $state ? Money::decimal((int) $state) : null)
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? Money::fromInput($state) : 0)
                    ->visible(fn ($get) => filled($get('subscription_interval'))),
                TextInput::make('subscription_trial_days')->label(__('qalam-store::subscriptions.trial_days'))->numeric()->minValue(0)->maxValue(365)->default(0)
                    ->dehydrateStateUsing(fn ($state) => (int) $state)
                    ->visible(fn ($get) => filled($get('subscription_interval'))),
            ]),
            Section::make($t('variants'))->description($t('variants_help'))->columnSpanFull()->collapsible()->schema([
                Repeater::make('variants')->label($t('variants'))->hiddenLabel()->relationship()->orderColumn('sort')->addActionLabel($t('add_variant'))->columns(5)->defaultItems(0)->maxItems(100)
                    ->schema([
                        TextInput::make('name')->label($t('variant_name'))->required()->maxLength(120)->columnSpan(2),
                        TextInput::make('sku')->label($t('sku'))->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('price')->label($t('price_sar'))->numeric()->minValue(0)->step(0.01)
                            ->formatStateUsing(fn ($state) => $state !== null ? Money::decimal((int) $state) : null)
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Money::fromInput($state) : null),
                        TextInput::make('stock')->label($t('stock'))->numeric()->minValue(0),
                        Toggle::make('is_active')->label($t('active'))->default(true),
                    ]),
            ]),
            Section::make($t('images'))->columnSpanFull()->schema([
                FileUpload::make('cover')->label($t('cover'))->image()->disk('uploads')->directory('store')->maxSize(8192),
                FileUpload::make('images')->label($t('gallery'))->image()->multiple()->reorderable()->panelLayout('grid')->disk('uploads')->directory('store')->maxSize(8192)->maxFiles(20),
            ]),
            Section::make()->columns(2)->columnSpanFull()->schema([
                Toggle::make('is_active')->label($t('active'))->default(true),
                Toggle::make('is_featured')->label($t('featured')),
                Toggle::make('is_gift_card')->label(__('qalam-store::giftcards.product_flag'))->helperText(__('qalam-store::giftcards.product_flag_help'))->visible(fn () => \QalamStore\Giftcards\Feature::enabled()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ImageColumn::make('cover')->label('')->disk('uploads'),
                TextColumn::make('name')->label($t('product_name'))->searchable(['name', 'sku'])->weight('bold')->description(fn (Product $r) => $r->category),
                TextColumn::make('price')->label($t('price'))->formatStateUsing(fn ($state) => Money::format((int) $state))->sortable(),
                TextColumn::make('stock')->label($t('stock'))->placeholder('∞')->color(fn ($state) => $state !== null && $state <= 3 ? 'danger' : null)->sortable(),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->filters([SelectFilter::make('category')->label($t('category'))->options(fn () => array_combine(Product::categories(), Product::categories()) ?: [])])
            ->recordActions([
                Action::make('view')->label($t('view'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()
                    ->url(fn (Product $r) => url('/'.app(PluginManager::class)->instance('qalam-store')->base().'/'.$r->slug), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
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
