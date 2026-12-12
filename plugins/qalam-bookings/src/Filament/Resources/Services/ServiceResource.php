<?php

namespace QalamBookings\Filament\Resources\Services;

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
use Filament\Tables\Table;
use QalamBookings\Filament\Resources\Bookings\BookingResource;
use QalamBookings\Filament\Resources\Services\Pages\CreateService;
use QalamBookings\Filament\Resources\Services\Pages\EditService;
use QalamBookings\Filament\Resources\Services\Pages\ListServices;
use QalamBookings\Models\Service;
use UnitEnum;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static ?string $slug = 'qalam-bookings/services';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 56;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.bookings');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-bookings::messages.services');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-bookings::messages.service');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-bookings::messages.services');
    }

    public static function canViewAny(): bool
    {
        return BookingResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);

        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('service_name'))->required()->maxLength(160)->columnSpan(2),
                TextInput::make('slug')->label($t('slug'))->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('duration')->label($t('duration'))->numeric()->minValue(5)->maxValue(720)->default(30)->required()->suffix($t('minutes')),
                TextInput::make('buffer')->label($t('buffer'))->numeric()->minValue(0)->maxValue(240)->default(0)->suffix($t('minutes')),
                TextInput::make('capacity')->label($t('capacity'))->helperText($t('capacity_help'))->numeric()->minValue(1)->maxValue(500)->default(1)->required(),
                TextInput::make('price')->label($t('price'))->helperText($t('price_help'))->maxLength(60),
                TextInput::make('price_amount')->label($t('price_amount'))->helperText($t('price_amount_help'))->numeric()->minValue(0)->maxValue(10000000)
                    ->suffix(fn () => \App\Core\Business\Currency::code())->extraInputAttributes(['dir' => 'ltr'])
                    ->formatStateUsing(fn ($state) => $state === null ? null : number_format(((int) $state) / 100, 2, '.', ''))
                    ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 100)),
                TextInput::make('location')->label($t('location'))->maxLength(200)->columnSpan(2),
                Textarea::make('description')->label($t('description'))->rows(5)->maxLength(5000)->columnSpanFull(),
                Toggle::make('is_active')->label($t('active'))->default(true),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label($t('service_name'))->searchable()->weight('bold'),
                TextColumn::make('duration')->label($t('duration'))->suffix(' '.$t('minutes')),
                TextColumn::make('capacity')->label($t('capacity')),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/create'),
            'edit' => EditService::route('/{record}/edit'),
        ];
    }
}
