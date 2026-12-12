<?php

namespace QalamBookings\Filament\Resources\Events;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamBookings\Filament\Resources\Bookings\BookingResource;
use QalamBookings\Filament\Resources\Events\Pages\CreateEvent;
use QalamBookings\Filament\Resources\Events\Pages\EditEvent;
use QalamBookings\Filament\Resources\Events\Pages\ListEvents;
use QalamBookings\Models\Event;
use UnitEnum;

class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static ?string $slug = 'qalam-bookings/events';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?int $navigationSort = 57;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.bookings');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-bookings::messages.events');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-bookings::messages.event');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-bookings::messages.events');
    }

    public static function canViewAny(): bool
    {
        return BookingResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('event_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                DateTimePicker::make('starts_at')->label($t('starts_at'))->required()->seconds(false)->native(false),
                DateTimePicker::make('ends_at')->label($t('ends_at'))->seconds(false)->native(false)->after('starts_at'),
                TextInput::make('location')->label($t('location'))->maxLength(200),
                TextInput::make('capacity')->label($t('capacity'))->helperText($t('event_capacity_help'))->numeric()->minValue(1),
                TextInput::make('price')->label($t('price'))->helperText($t('price_help'))->maxLength(60),
                TextInput::make('price_amount')->label($t('price_amount'))->helperText($t('price_amount_help'))->numeric()->minValue(0)->maxValue(10000000)
                    ->suffix(fn () => \App\Core\Business\Currency::code())->extraInputAttributes(['dir' => 'ltr'])
                    ->formatStateUsing(fn ($state) => $state === null ? null : number_format(((int) $state) / 100, 2, '.', ''))
                    ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 100)),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                Textarea::make('description')->label($t('description'))->rows(5)->maxLength(5000)->columnSpanFull(),
                FileUpload::make('cover')->label($t('cover'))->image()->disk('uploads')->directory('events')->maxSize(8192)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->withSum(['bookings as seats_taken' => fn ($bookings) => $bookings->whereIn('status', \QalamBookings\Models\Booking::HOLDING)], 'seats'))
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('event_title'))->searchable()->weight('bold'),
                TextColumn::make('starts_at')->label($t('starts_at'))->dateTime()->sortable(),
                TextColumn::make('seats')->label($t('registered'))->state(fn (Event $r) => (int) ($r->seats_taken ?? $r->seatsTaken()).($r->capacity ? ' / '.$r->capacity : '')),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
            'create' => CreateEvent::route('/create'),
            'edit' => EditEvent::route('/{record}/edit'),
        ];
    }
}
