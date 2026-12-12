<?php

namespace QalamBookings\Filament\Resources\Bookings;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamBookings\Filament\Resources\Bookings\Pages\ListBookings;
use QalamBookings\Models\Booking;
use QalamBookings\Notifier;
use UnitEnum;

class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static ?string $slug = 'qalam-bookings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 55;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.bookings');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-bookings::messages.bookings');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-bookings::messages.booking');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-bookings::messages.bookings');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Booking::query()->where('status', 'pending')->where('starts_at', '>', now())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('customers.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array{0: \Carbon\CarbonImmutable, 1: \Carbon\CarbonImmutable} today's start and end in the site timezone, as UTC */
    public static function localDay(): array
    {
        $now = now()->toImmutable()->setTimezone(\QalamBookings\Config::timezone());

        return [$now->startOfDay()->utc(), $now->endOfDay()->utc()];
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);
        $status = function (Booking $r, string $to) {
            $r->update(['status' => $to]);

            if (in_array($to, ['confirmed', 'cancelled'], true)) {
                Notifier::customer($r, $to);
            }

            \App\Plugins\Hooks::doAction('qalam-bookings.status', $r, $to);
        };

        return $table
            ->defaultSort('starts_at')
            ->columns([
                TextColumn::make('starts_at')->label($t('when'))->dateTime()->sortable()->description(fn (Booking $r) => $r->starts_at->diffForHumans()),
                TextColumn::make('title')->label($t('booking_for'))->searchable()->description(fn (Booking $r) => $r->seats > 1 ? $t('seats').': '.$r->seats : null),
                TextColumn::make('name')->label($t('name'))->searchable(['name', 'phone', 'email'])->description(fn (Booking $r) => $r->phone),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Booking::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'pending' => 'warning', 'confirmed' => 'success', 'cancelled', 'no_show' => 'danger', default => 'gray' }),
            ])
            ->filters([
                // Day bounds in the site timezone, converted back to UTC for the stored values.
                Filter::make('upcoming')->label($t('upcoming'))->default()->query(fn (Builder $query) => $query->where('starts_at', '>=', static::localDay()[0])),
                Filter::make('today')->label($t('today'))->query(fn (Builder $query) => $query->whereBetween('starts_at', static::localDay())),
                SelectFilter::make('status')->label($t('status'))->options(Booking::statusLabels()),
            ])
            ->recordActions([
                Action::make('confirm')->label($t('do_confirm'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Booking $r) => $r->status === 'pending')
                    ->action(fn (Booking $r) => $status($r, 'confirmed')),
                Action::make('whatsapp')->label($t('whatsapp'))->icon('heroicon-o-chat-bubble-oval-left')->color('gray')->iconButton()
                    ->visible(fn (Booking $r) => $r->whatsappUrl() !== null)
                    ->url(fn (Booking $r) => $r->whatsappUrl(), shouldOpenInNewTab: true),
                Action::make('complete')->label($t('do_complete'))->icon('heroicon-o-check-badge')->color('gray')
                    ->visible(fn (Booking $r) => $r->status === 'confirmed' && $r->starts_at->isPast())
                    ->action(fn (Booking $r) => $status($r, 'completed')),
                Action::make('noShow')->label($t('do_no_show'))->icon('heroicon-o-user-minus')->color('gray')
                    ->visible(fn (Booking $r) => $r->status === 'confirmed' && $r->starts_at->isPast())
                    ->action(fn (Booking $r) => $status($r, 'no_show')),
                Action::make('invoice')->label($t('create_invoice'))->icon('heroicon-o-document-text')->color('gray')
                    ->visible(fn (Booking $r) => self::invoiceable($r))
                    ->action(fn (Booking $r) => redirect(\QalamInvoice\Filament\Resources\Invoices\InvoiceResource::getUrl('edit', ['record' => \QalamInvoice\Models\Invoice::fromBooking($r)]))),
                Action::make('cancel')->label($t('cancel'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Booking $r) => in_array($r->status, Booking::HOLDING, true))
                    ->requiresConfirmation()
                    ->action(fn (Booking $r) => $status($r, 'cancelled')),
            ])
            ->toolbarActions([
                BulkAction::make('confirmSelected')->label($t('do_confirm'))->icon('heroicon-o-check')
                    ->action(fn (Collection $records) => $records->where('status', 'pending')->each(fn (Booking $r) => $status($r, 'confirmed')))
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBookings::route('/')];
    }

    public static function invoiceable(Booking $booking): bool
    {
        $item = $booking->service ?? $booking->event;

        return $item !== null && (int) $item->price_amount > 0
            && ! in_array($booking->status, ['cancelled', 'no_show'], true)
            && app(\App\Plugins\PluginManager::class)->isActive('qalam-invoice')
            && method_exists(\QalamInvoice\Models\Invoice::class, 'fromBooking')
            && (auth()->user()?->can('sales.manage') ?? false);
    }
}
