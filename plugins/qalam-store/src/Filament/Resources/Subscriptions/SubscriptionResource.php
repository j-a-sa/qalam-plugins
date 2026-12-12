<?php

namespace QalamStore\Filament\Resources\Subscriptions;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamStore\Filament\Resources\Orders\OrderResource;
use QalamStore\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use QalamStore\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use QalamStore\Models\Order;
use QalamStore\Models\Subscription;
use QalamStore\Subscriptions\Billing;
use QalamStore\Subscriptions\Interval;
use QalamStore\Support\Money;
use UnitEnum;

/** Sales > Subscriptions: staff see each subscription and its renewal orders, and cancel, pause, resume or move its next payment. */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static ?string $slug = 'qalam-store/subscriptions';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?int $navigationSort = 52;

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-store::subscriptions.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return OrderResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return self::t('subscriptions');
    }

    public static function getModelLabel(): string
    {
        return self::t('subscription');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('subscriptions');
    }

    public static function canViewAny(): bool
    {
        return self::allowed();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function allowed(): bool
    {
        return auth()->user()?->can('sales.manage') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Subscription::query()->where('status', 'past_due')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function statusColor(?string $state): string
    {
        return match ($state) {
            'active' => 'success',
            'past_due' => 'warning',
            'on_hold' => 'gray',
            default => 'danger',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);
        $m = fn (string $key) => __('qalam-store::messages.'.$key);

        return $schema->components([
            Section::make($t('subscription'))->columns(4)->columnSpanFull()->schema([
                TextEntry::make('id')->label($t('number'))->weight('bold')->state(fn (Subscription $r) => $r->number()),
                TextEntry::make('name')->label($m('product'))->columnSpan(2),
                TextEntry::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Subscription::statusLabels()[$state] ?? $state)->color(fn ($state) => self::statusColor($state)),
                TextEntry::make('price')->label($m('price'))->state(fn (Subscription $r) => Money::format($r->price).' '.Interval::per($r->interval)),
                TextEntry::make('next_payment_at')->label($t('next_payment'))->dateTime('Y/m/d H:i', 'Asia/Riyadh')->placeholder('—'),
                TextEntry::make('renewals_count')->label($t('renewals_done'))->state(fn (Subscription $r) => $r->renewals_limit ? $r->renewals_count.' / '.$r->renewals_limit : (string) $r->renewals_count),
                TextEntry::make('cancel_at_period_end')->label($t('cancel_at_period_end'))->state(fn (Subscription $r) => $r->cancel_at_period_end ? $t('yes') : $t('no')),
                TextEntry::make('customer_name')->label($m('customer')),
                TextEntry::make('phone')->label($m('phone'))->copyable(),
                TextEntry::make('email')->label($m('email'))->placeholder('—'),
                TextEntry::make('card_gateway')->label($t('payment_method'))->state(fn (Subscription $r) => $r->hasCard() ? $t('card_saved').' ('.OrderResource::methodLabel((string) $r->card_gateway).')' : OrderResource::methodLabel((string) $r->payment_method)),
            ]),
            Section::make($t('renewal_orders'))->columnSpanFull()->schema([
                RepeatableEntry::make('orders')->hiddenLabel()->columns(5)->schema([
                    TextEntry::make('number')->hiddenLabel()->fontFamily('mono')
                        ->url(fn (Order $record) => OrderResource::getUrl('edit', ['record' => $record])),
                    TextEntry::make('renewal_period')->hiddenLabel()->formatStateUsing(fn ($state) => (int) $state === 0 ? self::t('first_order') : self::t('renewal_number', ['number' => (int) $state])),
                    TextEntry::make('total')->hiddenLabel()->formatStateUsing(fn ($state) => Money::format((int) $state)),
                    TextEntry::make('payment_status')->hiddenLabel()->badge()->formatStateUsing(fn ($state) => Order::paymentLabels()[$state] ?? $state)->color(fn ($state) => $state === 'paid' ? 'success' : 'gray'),
                    TextEntry::make('created_at')->hiddenLabel()->dateTime('Y/m/d', 'Asia/Riyadh'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);
        $m = fn (string $key) => __('qalam-store::messages.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label($t('number'))->formatStateUsing(fn ($state, Subscription $r) => $r->number())->fontFamily('mono')->weight('bold'),
                TextColumn::make('customer_name')->label($m('customer'))->searchable(['customer_name', 'phone', 'email'])->description(fn (Subscription $r) => $r->phone),
                TextColumn::make('name')->label($m('product'))->searchable()->description(fn (Subscription $r) => Money::format($r->price).' '.Interval::per($r->interval)),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Subscription::statusLabels()[$state] ?? $state)->color(fn ($state) => self::statusColor($state)),
                TextColumn::make('next_payment_at')->label($t('next_payment'))->dateTime('Y/m/d', 'Asia/Riyadh')->sortable()->placeholder('—'),
                TextColumn::make('renewals_count')->label($t('renewals_done'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Subscription::statusLabels()),
            ])
            ->recordActions([ViewAction::make(), ...self::actions()]);
    }

    /** Cancel, pause, resume and next payment date, for the list and the subscription page. */
    public static function actions(): array
    {
        $t = fn (string $key) => self::t($key);
        $done = fn (bool $ok) => $ok
            ? Notification::make()->success()->title($t('saved'))->send()
            : Notification::make()->warning()->title($t('not_changed'))->send();

        return [
            Action::make('pause')->label($t('pause'))->icon('heroicon-o-pause')->color('gray')
                ->visible(fn (Subscription $r) => self::allowed() && in_array($r->status, ['active', 'past_due'], true))
                ->requiresConfirmation()
                ->action(function (Subscription $r) use ($done) {
                    abort_unless(self::allowed(), 403);
                    $done(Billing::hold($r));
                }),
            Action::make('resume')->label($t('resume'))->icon('heroicon-o-play')->color('success')
                ->visible(fn (Subscription $r) => self::allowed() && $r->status === 'on_hold')
                ->requiresConfirmation()
                ->action(function (Subscription $r) use ($done) {
                    abort_unless(self::allowed(), 403);
                    $done(Billing::resume($r));
                }),
            Action::make('reschedule')->label($t('change_next_payment'))->icon('heroicon-o-calendar')->color('gray')
                ->visible(fn (Subscription $r) => self::allowed() && ! $r->ended())
                ->fillForm(fn (Subscription $r) => ['next_payment_at' => $r->next_payment_at])
                ->schema([DateTimePicker::make('next_payment_at')->label($t('next_payment'))->seconds(false)->native(false)->required()])
                ->action(function (Subscription $r, array $data) use ($done) {
                    abort_unless(self::allowed(), 403);
                    $done(Billing::reschedule($r, \Carbon\CarbonImmutable::parse($data['next_payment_at'])));
                }),
            Action::make('cancel')->label($t('cancel_now'))->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (Subscription $r) => self::allowed() && ! $r->ended())
                ->requiresConfirmation()->modalDescription($t('cancel_now_confirm'))
                ->action(function (Subscription $r) use ($done) {
                    abort_unless(self::allowed(), 403);
                    $done(Billing::cancel($r, true));
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'view' => ViewSubscription::route('/{record}'),
        ];
    }
}
