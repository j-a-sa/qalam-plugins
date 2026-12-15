<?php

namespace QalamInventory\Filament\Resources\Items;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamInventory\Filament\Resources\Items\Pages\CreateItem;
use QalamInventory\Filament\Resources\Items\Pages\EditItem;
use QalamInventory\Filament\Resources\Items\Pages\ListItems;
use QalamInventory\Filament\Resources\Items\Pages\ViewItem;
use QalamInventory\Filament\Resources\Shared;
use QalamInventory\Filament\Resources\Suppliers\SupplierResource;
use QalamInventory\Inventory;
use QalamInventory\Models\Item;
use QalamInventory\Models\Supplier;
use QalamInventory\Models\Warehouse;
use RuntimeException;

class ItemResource extends Resource
{
    use Shared;

    protected static ?string $model = Item::class;

    protected static ?string $slug = 'qalam-inventory';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return self::t('items');
    }

    public static function getModelLabel(): string
    {
        return self::t('item');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('items');
    }

    public static function getNavigationBadge(): ?string
    {
        $low = Inventory::low()->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function warehouses(): array
    {
        return Warehouse::query()->where('is_active', true)->orderByDesc('is_online')->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(1)->components([
            Section::make($t('item'))->columns(2)->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(200),
                TextInput::make('sku')->label($t('sku'))->maxLength(80)->unique(ignoreRecord: true),
                TextInput::make('unit')->label($t('unit'))->maxLength(40)->placeholder($t('unit_placeholder')),
                TextInput::make('cost')->label($t('cost'))->numeric()->minValue(0)->default(0)->suffix($t('currency')),
                TextInput::make('reorder_level')->label($t('reorder_level'))->integer()->minValue(0)->default(0)->helperText($t('reorder_help')),
                Select::make('supplier_id')->label($t('supplier'))->native(false)->searchable()->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm(SupplierResource::fields())->createOptionUsing(fn (array $data) => Supplier::query()->create($data)->id),
                Select::make('store_link')->label($t('store_product'))->native(false)->searchable()->placeholder('—')
                    ->options(fn () => Inventory::storeOptions())
                    ->getSearchResultsUsing(fn (string $search) => Inventory::storeOptions($search))
                    ->getOptionLabelUsing(fn ($value) => Inventory::storeOptions()[$value] ?? $value)
                    ->helperText($t('store_product_help'))->visible(fn () => Inventory::storeActive())->columnSpanFull(),
                Toggle::make('is_active')->label($t('active'))->default(true),
                Textarea::make('notes')->label($t('notes'))->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function adjustAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('adjust')->label($t('adjust'))->icon('heroicon-o-adjustments-vertical')
            ->schema([
                Select::make('warehouse')->label($t('warehouse'))->options(fn () => self::warehouses())->default(fn () => array_key_first(self::warehouses()))->required()->native(false),
                Select::make('mode')->label($t('adjust_mode'))->options(['add' => $t('mode_add'), 'remove' => $t('mode_remove'), 'count' => $t('mode_count')])->default('add')->required()->native(false)->live(),
                TextInput::make('quantity')->label(fn (Get $get) => $get('mode') === 'count' ? $t('counted') : $t('quantity'))->integer()->minValue(fn (Get $get) => $get('mode') === 'count' ? 0 : 1)->required(),
                TextInput::make('note')->label($t('note'))->maxLength(300),
            ])
            ->action(function (Item $record, array $data) use ($t) {
                $warehouse = Warehouse::query()->findOrFail($data['warehouse']);
                $quantity = (int) $data['quantity'];

                try {
                    match ($data['mode']) {
                        'count' => Inventory::count($record, $warehouse, $quantity, $data['note'] ?? null),
                        'remove' => Inventory::move($record, $warehouse, -$quantity, 'adjust', $data['note'] ?? null),
                        default => Inventory::move($record, $warehouse, $quantity, 'adjust', $data['note'] ?? null),
                    };
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title($t('saved'))->success()->send();
            });
    }

    public static function transferAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('transfer')->label($t('transfer'))->icon('heroicon-o-arrows-right-left')
            ->visible(fn () => count(self::warehouses()) > 1)
            ->schema([
                Select::make('from')->label($t('from'))->options(fn () => self::warehouses())->required()->native(false),
                Select::make('to')->label($t('to'))->options(fn () => self::warehouses())->required()->native(false)->different('from'),
                TextInput::make('quantity')->label($t('quantity'))->integer()->minValue(1)->required(),
                TextInput::make('note')->label($t('note'))->maxLength(300),
            ])
            ->action(function (Item $record, array $data) use ($t) {
                try {
                    Inventory::transfer($record, Warehouse::query()->findOrFail($data['from']), Warehouse::query()->findOrFail($data['to']), (int) $data['quantity'], $data['note'] ?? null);
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title($t('transferred'))->success()->send();
            });
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable(['name', 'sku'])->sortable()->description(fn (Item $i) => $i->sku),
                TextColumn::make('total')->label($t('in_stock'))->state(fn (Item $i) => $i->total())->badge()
                    ->formatStateUsing(fn ($state, Item $i) => $state.($i->unit ? ' '.$i->unit : ''))
                    ->color(fn (Item $i) => $i->isLow() ? 'danger' : 'success'),
                TextColumn::make('reorder_level')->label($t('reorder_level'))->sortable()->toggleable(),
                TextColumn::make('cost')->label($t('cost'))->formatStateUsing(fn ($state) => Inventory::money((float) $state))->sortable()->toggleable(),
                TextColumn::make('supplier.name')->label($t('supplier'))->placeholder('—')->toggleable(),
                TextColumn::make('store_product_id')->label($t('store'))->formatStateUsing(fn ($state) => $state ? $t('linked') : null)->placeholder('—')
                    ->badge()->color('info')->visible(fn () => Inventory::storeActive()),
            ])
            ->filters([
                SelectFilter::make('supplier_id')->label($t('supplier'))->relationship('supplier', 'name'),
            ])
            ->recordUrl(fn (Item $i) => self::getUrl('view', ['record' => $i]))
            ->recordActions([
                self::adjustAction(),
                ActionGroup::make([ViewAction::make(), EditAction::make(), self::transferAction()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListItems::route('/'),
            'create' => CreateItem::route('/create'),
            'view' => ViewItem::route('/{record}'),
            'edit' => EditItem::route('/{record}/edit'),
        ];
    }
}
