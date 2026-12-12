<?php

namespace QalamBookings\Filament;

use App\Core\Cache\PageCache;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use QalamBookings\Config;
use UnitEnum;

class BookingSettingsPage extends Page
{
    protected static ?string $slug = 'qalam-bookings/settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 58;

    protected string $view = 'qalam-bookings::settings';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.bookings');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-bookings::messages.settings');
    }

    public function getTitle(): string
    {
        return __('qalam-bookings::messages.settings');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $config = Config::get();
        $config['closed_dates'] = array_values((array) $config['closed_dates']);

        foreach (Config::DAYS as $day) {
            $config['hours'][$day] = array_replace(['open' => false, 'from' => '09:00', 'to' => '17:00'], (array) ($config['hours'][$day] ?? []));
        }

        $this->form->fill($config);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-bookings::messages.'.$key);

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('general'))->columns(3)->schema([
                    TextInput::make('base')->label($t('base'))->required()->regex('/^[a-z0-9\-]{2,40}$/')->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('title_ar')->label($t('title_ar'))->maxLength(120),
                    TextInput::make('title_en')->label($t('title_en'))->maxLength(120),
                    Toggle::make('auto_confirm')->label($t('auto_confirm'))->helperText($t('auto_confirm_help')),
                    Toggle::make('require_email')->label($t('require_email')),
                    TextInput::make('notify_email')->label($t('notify_email'))->email(),
                    TextInput::make('lead_hours')->label($t('lead_hours'))->numeric()->minValue(0)->maxValue(720)->required(),
                    TextInput::make('max_days')->label($t('max_days'))->numeric()->minValue(1)->maxValue(180)->required(),
                    TextInput::make('reminder_hours')->label($t('reminder_hours'))->numeric()->minValue(1)->maxValue(168)->required(),
                    TextInput::make('pending_expiry_hours')->label($t('pending_expiry_hours'))->helperText($t('pending_expiry_help'))->numeric()->minValue(0)->maxValue(2160)->required(),
                ]),
                Section::make($t('hours'))->schema(
                    collect(Config::DAYS)->map(fn (string $day) => Grid::make(3)->schema([
                        Toggle::make("hours.{$day}.open")->label(__('qalam-bookings::messages.days.'.$day))->inline(false),
                        TimePicker::make("hours.{$day}.from")->label($t('from'))->seconds(false)->format('H:i')->timezone(config('app.timezone')),
                        TimePicker::make("hours.{$day}.to")->label($t('to'))->seconds(false)->format('H:i')->timezone(config('app.timezone')),
                    ]))->all(),
                ),
                Section::make($t('closed_dates'))->description($t('closed_help'))->schema([
                    Repeater::make('closed_dates')->hiddenLabel()->simple(DatePicker::make('date')->native(false)->required())->addActionLabel($t('add_date'))->grid(3),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $state['closed_dates'] = collect($state['closed_dates'] ?? [])->map(fn ($d) => is_array($d) ? ($d['date'] ?? null) : $d)->filter()->map(fn ($d) => substr((string) $d, 0, 10))->unique()->sort()->values()->all();
        Config::save($state);
        app(PageCache::class)->flush();

        Notification::make()->title(__('qalam-bookings::messages.saved'))->body(__('qalam-bookings::messages.saved_body'))->success()->send();
    }
}
