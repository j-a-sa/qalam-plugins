<?php

namespace QalamStore\Filament\Resources\Orders;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamStore\Filament\Resources\Orders\Pages\EditOrder;
use QalamStore\Filament\Resources\Orders\Pages\ListOrders;
use QalamStore\Models\Order;
use QalamStore\Payments\Gateways;
use QalamStore\Support\Money;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'qalam-store/orders';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 51;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::salesGroup();
    }

    public static function salesGroup(): string
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::messages.orders');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::messages.order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::messages.orders');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Order::query()->where('status', 'pending')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('sales.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $schema->components([
            Section::make($t('order'))->columns(3)->columnSpanFull()->schema([
                TextEntry::make('number')->label($t('order_number')),
                TextEntry::make('created_at')->label($t('invoice_date'))->dateTime(),
                TextEntry::make('total')->label($t('total'))->formatStateUsing(fn ($state) => Money::format((int) $state)),
                TextEntry::make('adjustments')->label($t('adjustments'))->columnSpan(2)->visible(fn (Order $record) => (array) $record->adjustments !== [])
                    ->state(fn (Order $record) => implode(' · ', array_map(fn (array $row) => ($row['label'] ?? '').': '.Money::format((int) ($row['amount'] ?? 0)), array_merge($record->adjustmentRows('discount'), $record->adjustmentRows('tender'))))),
                TextEntry::make('prepaid')->label($t('amount_due'))->visible(fn (Order $record) => (int) $record->prepaid > 0)->state(fn (Order $record) => Money::format($record->due())),
                TextEntry::make('customer_name')->label($t('customer')),
                TextEntry::make('phone')->label($t('phone'))->copyable(),
                TextEntry::make('email')->label($t('email'))->placeholder('—'),
                TextEntry::make('address')->label($t('delivery_address'))->formatStateUsing(fn ($state, Order $record) => implode('، ', array_filter((array) $record->address)))->columnSpan(2),
                TextEntry::make('notes')->label($t('notes'))->placeholder('—'),
                RepeatableEntry::make('items')->label($t('products'))->columnSpanFull()->columns(4)->schema([
                    TextEntry::make('name')->hiddenLabel(),
                    TextEntry::make('quantity')->hiddenLabel()->prefix('× '),
                    TextEntry::make('unit_price')->hiddenLabel()->formatStateUsing(fn ($state) => Money::format((int) $state)),
                    TextEntry::make('total')->hiddenLabel()->formatStateUsing(fn ($state) => Money::format((int) $state)),
                ]),
            ]),
            Section::make($t('manage'))->columns(3)->columnSpanFull()->schema([
                Select::make('status')->label($t('order_status'))->options(Order::statusLabels())->required()->native(false),
                Select::make('payment_status')->label($t('payment_status'))->options(Order::paymentLabels())->required()->native(false),
                TextInput::make('payment_reference')->label($t('payment_reference'))->maxLength(120),
                TextInput::make('tracking_carrier')->label($t('tracking_carrier'))->maxLength(60)->placeholder('SMSA, Aramex, SPL...'),
                TextInput::make('tracking_number')->label($t('tracking_number'))->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('tracking_url')->label($t('tracking_url'))->helperText($t('tracking_url_help'))->url()->maxLength(500)
                    ->rule('starts_with:https://')->extraInputAttributes(['dir' => 'ltr']),
                TextEntry::make('shipment_status')->label(__('qalam-store::shipping.shipment_status'))->columnSpanFull()
                    ->formatStateUsing(fn ($state, Order $record) => \QalamStore\Shipping\ShipmentActions::statusLabel($record))->visible(fn (?Order $record) => filled($record?->shipment_status)),
                Textarea::make('admin_notes')->label($t('admin_notes'))->rows(3)->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    /** The order's gateway when it can send money back to the card it took (Qalam Payments). */
    public static function refunder(Order $order): ?object
    {
        $plugin = app(\App\Plugins\PluginManager::class)->instance('qalam-store');
        $gateway = $plugin instanceof \QalamStore\Plugin ? Gateways::find($plugin, (string) $order->payment_method) : null;

        return $gateway && method_exists($gateway, 'canRefund') && method_exists($gateway, 'refund') && $gateway->canRefund($order) ? $gateway : null;
    }

    public static function refundAction(): Action
    {
        $t = fn (string $key, array $replace = []) => __('qalam-store::messages.'.$key, $replace);

        return Action::make('refund')->label($t('refund'))->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->visible(fn (Order $r) => $r->payment_status === 'paid' && (auth()->user()?->can('sales.manage') ?? false) && self::refunder($r) !== null)
            ->requiresConfirmation()
            ->modalDescription(fn (Order $r) => $t('refund_confirm', ['amount' => Money::format($r->due())]))
            ->action(function (Order $r) use ($t) {
                abort_unless(auth()->user()?->can('sales.manage'), 403);
                $gateway = self::refunder($r);
                $result = $gateway ? $gateway->refund($r) : 'unsupported';

                if ($result === true) {
                    $r->update(['payment_status' => 'refunded', 'status' => 'cancelled']);
                    Notification::make()->success()->title($t('refund_done'))->send();

                    return;
                }

                Notification::make()->danger()->title($t('refund_failed', ['reason' => (string) $result]))->send();
            });
    }

    /** Staff see which company took a card payment (a gateway's adminLabel()), shoppers only its label(). */
    public static function methodLabel(string $method): string
    {
        $plugin = app(\App\Plugins\PluginManager::class)->instance('qalam-store');
        $gateway = $plugin instanceof \QalamStore\Plugin ? Gateways::find($plugin, $method) : null;

        if (! $gateway) {
            return $method;
        }

        return method_exists($gateway, 'adminLabel') ? (string) $gateway->adminLabel() : $gateway->label();
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-store::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->label($t('order_number'))->searchable()->weight('bold')->fontFamily('mono'),
                TextColumn::make('customer_name')->label($t('customer'))->searchable(['customer_name', 'phone', 'email'])->description(fn (Order $r) => $r->phone),
                TextColumn::make('total')->label($t('total'))->formatStateUsing(fn ($state) => Money::format((int) $state))->sortable(),
                TextColumn::make('status')->label($t('order_status'))->badge()->formatStateUsing(fn ($state) => Order::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'pending' => 'warning', 'cancelled' => 'danger', 'completed' => 'success', default => 'info' }),
                TextColumn::make('payment_status')->label($t('payment_status'))->badge()->formatStateUsing(fn ($state) => Order::paymentLabels()[$state] ?? $state)
                    ->color(fn ($state) => $state === 'paid' ? 'success' : 'gray')
                    ->description(fn (Order $r) => self::methodLabel((string) $r->payment_method)),
                TextColumn::make('created_at')->label($t('invoice_date'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('order_status'))->options(Order::statusLabels()),
                SelectFilter::make('payment_status')->label($t('payment_status'))->options(Order::paymentLabels()),
            ])
            ->recordActions([
                self::refundAction(),
                Action::make('markPaid')->label($t('mark_paid'))->icon('heroicon-o-banknotes')->color('success')
                    ->visible(fn (Order $r) => $r->payment_status !== 'paid' && $r->status !== 'cancelled')
                    ->requiresConfirmation()
                    ->action(function (Order $r) use ($t) {
                        $r->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => $r->status === 'pending' ? 'processing' : $r->status]);
                        Notification::make()->title($t('marked_paid'))->success()->send();
                    }),
                Action::make('invoice')->label($t('invoice'))->icon('heroicon-o-printer')->color('gray')->iconButton()
                    ->url(fn (Order $r) => $r->url(), shouldOpenInNewTab: true),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
