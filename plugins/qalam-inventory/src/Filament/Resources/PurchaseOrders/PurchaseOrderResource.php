<?php

namespace QalamInventory\Filament\Resources\PurchaseOrders;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamInventory\Filament\Resources\Items\ItemResource;
use QalamInventory\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use QalamInventory\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use QalamInventory\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use QalamInventory\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use QalamInventory\Filament\Resources\Shared;
use QalamInventory\Filament\Resources\Suppliers\SupplierResource;
use QalamInventory\Inventory;
use QalamInventory\Models\Item;
use QalamInventory\Models\PurchaseOrder;
use QalamInventory\Models\Supplier;

class PurchaseOrderResource extends Resource
{
    use Shared;

    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $slug = 'qalam-inventory-orders';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationLabel(): string
    {
        return self::t('purchase_orders');
    }

    public static function getModelLabel(): string
    {
        return self::t('purchase_order');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('purchase_orders');
    }

    public static function canEdit($record): bool
    {
        return self::canViewAny() && $record->isEditable();
    }

    public static function canDelete($record): bool
    {
        return self::canViewAny() && $record->isEditable();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(1)->components([
            Section::make($t('purchase_order'))->columns(2)->schema([
                Select::make('supplier_id')->label($t('supplier'))->required()->native(false)->searchable()
                    ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm(SupplierResource::fields())->createOptionUsing(fn (array $data) => Supplier::query()->create($data)->id),
                Select::make('warehouse_id')->label($t('receive_into'))->required()->native(false)
                    ->options(fn () => ItemResource::warehouses())->default(fn () => array_key_first(ItemResource::warehouses())),
                DatePicker::make('order_date')->label($t('order_date'))->native(false)->default(today())->required(),
                DatePicker::make('expected_date')->label($t('expected_date'))->native(false),
            ]),
            Section::make($t('lines'))->schema([
                Repeater::make('lines')->hiddenLabel()->relationship('lines')->orderColumn('sort')->minItems(1)->defaultItems(1)->columns(3)
                    ->addActionLabel($t('add_line'))
                    ->schema([
                        Select::make('item_id')->label($t('item'))->required()->native(false)->searchable()
                            ->options(fn () => Item::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => $i->name.($i->sku ? ' · '.$i->sku : '')])->all())
                            ->live()->afterStateUpdated(fn ($state, Set $set) => $set('unit_cost', (string) (Item::query()->whereKey($state)->value('cost') ?? '0'))),
                        TextInput::make('quantity')->label($t('quantity'))->integer()->minValue(1)->default(1)->required(),
                        TextInput::make('unit_cost')->label($t('unit_cost'))->numeric()->minValue(0)->default(0)->required()->suffix($t('currency')),
                    ]),
            ]),
            Textarea::make('notes')->label($t('notes'))->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label($t('number'))->searchable()->sortable(),
                TextColumn::make('supplier.name')->label($t('supplier'))->searchable(),
                TextColumn::make('warehouse.name')->label($t('receive_into'))->toggleable(),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => $t('po_'.$state))
                    ->color(fn ($state) => match ($state) {
                        'received' => 'success',
                        'ordered' => 'info',
                        'partial' => 'warning',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('total')->label($t('total'))->formatStateUsing(fn ($state) => Inventory::money((float) $state))->sortable(),
                TextColumn::make('order_date')->label($t('order_date'))->formatStateUsing(fn ($state) => qalam_admin_date($state, false))->sortable(),
                TextColumn::make('expected_date')->label($t('expected_date'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state, false) : null)->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(PurchaseOrder::statuses()),
                SelectFilter::make('supplier_id')->label($t('supplier'))->relationship('supplier', 'name'),
            ])
            ->recordUrl(fn (PurchaseOrder $o) => self::getUrl('view', ['record' => $o]))
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
