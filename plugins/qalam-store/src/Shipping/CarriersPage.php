<?php

namespace QalamStore\Shipping;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use QalamStore\Filament\Resources\Orders\OrderResource;
use UnitEnum;

/** Store settings > Shipping carriers: SMSA and Aramex accounts, the shipper address and the default weight. */
class CarriersPage extends Page
{
    protected static ?string $slug = 'qalam-store/shipping-carriers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 58;

    protected string $view = 'qalam-store::carriers';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return OrderResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::shipping.carriers');
    }

    public function getTitle(): string
    {
        return __('qalam-store::shipping.carriers');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $values = Config::stored();

        foreach (Config::SECRETS as $key) {
            $values[$key] = null;
        }

        foreach (Config::business() as $key => $value) {
            if (trim((string) ($values[$key] ?? '')) === '') {
                $values[$key] = $value;
            }
        }

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-store::shipping.'.$key);
        $secret = fn (string $key) => TextInput::make($key)->password()->maxLength(500)->autocomplete('new-password')->extraInputAttributes(['dir' => 'ltr'])
            ->helperText(fn () => Config::hasSecret($key) ? __('plugins.password_saved') : null);
        $ltr = fn (string $key, int $max = 120) => TextInput::make($key)->maxLength($max)->extraInputAttributes(['dir' => 'ltr']);

        return $schema->statePath('data')->components([
            Section::make($t('smsa'))->description($t('smsa_help'))->columns(2)->schema([
                Toggle::make('smsa_enabled')->label($t('enabled')),
                Toggle::make('smsa_test')->label($t('test_mode'))->helperText($t('test_mode_help')),
                $secret('smsa_api_key')->label($t('smsa_api_key')),
                Select::make('smsa_service')->label($t('smsa_service'))->options(['EDDL' => $t('smsa_service_eddl'), 'EDDH' => $t('smsa_service_eddh')])->native(false)->required(),
            ]),
            Section::make($t('aramex'))->description($t('aramex_help'))->columns(2)->schema([
                Toggle::make('aramex_enabled')->label($t('enabled')),
                Toggle::make('aramex_test')->label($t('test_mode'))->helperText($t('test_mode_help')),
                $ltr('aramex_username', 160)->label($t('aramex_username')),
                $secret('aramex_password')->label($t('aramex_password')),
                $ltr('aramex_account_number', 40)->label($t('aramex_account_number')),
                $secret('aramex_account_pin')->label($t('aramex_account_pin')),
                $ltr('aramex_account_entity', 10)->label($t('aramex_account_entity'))->placeholder('RUH'),
                $ltr('aramex_account_country', 2)->label($t('aramex_account_country'))->placeholder('SA')->regex('/^[A-Za-z]{2}$/'),
                Select::make('aramex_product_type')->label($t('aramex_product_type'))->options(collect(Aramex::PRODUCT_TYPES)->mapWithKeys(fn ($c) => [$c => $t('aramex_product_'.strtolower($c))])->all())->native(false)->required(),
            ]),
            Section::make($t('shipper'))->description($t('shipper_help'))->columns(2)->schema([
                TextInput::make('shipper_name')->label($t('shipper_name'))->maxLength(150),
                $ltr('shipper_phone', 25)->label($t('shipper_phone')),
                TextInput::make('shipper_email')->label($t('shipper_email'))->email()->maxLength(160),
                TextInput::make('shipper_city')->label($t('shipper_city'))->maxLength(80),
                TextInput::make('shipper_district')->label($t('shipper_district'))->maxLength(120),
                TextInput::make('shipper_street')->label($t('shipper_street'))->maxLength(160),
                $ltr('shipper_building', 20)->label($t('shipper_building')),
                $ltr('shipper_postal_code', 10)->label($t('shipper_postal_code')),
            ]),
            Section::make($t('defaults'))->schema([
                TextInput::make('default_weight')->label($t('default_weight'))->helperText($t('default_weight_help'))->numeric()->minValue(0.1)->maxValue(1000)->step(0.001)->required(),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return collect(Carriers::IDS)->map(fn (string $id) => Action::make('test_'.$id)
            ->label(__('qalam-store::shipping.test_connection', ['carrier' => Carriers::options()[$id]]))
            ->icon('heroicon-o-signal')->color('gray')
            ->action(fn () => $this->testCarrier($id)))->all();
    }

    public function testCarrier(string $id): void
    {
        abort_unless(static::canAccess(), 403);
        $carrier = Carriers::find($id, Config::resolved((array) $this->data));

        if (! $carrier || ! $carrier->configured()) {
            Notification::make()->warning()->title(__('qalam-store::shipping.test_missing'))->send();

            return;
        }

        try {
            $carrier->test();
        } catch (CarrierException $e) {
            Notification::make()->danger()->title(__('qalam-store::shipping.test_failed'))->body($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title(__('qalam-store::shipping.test_ok', ['carrier' => $carrier->name()]))->send();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        if (\App\Demo\DemoGuard::locksSettings(auth()->user(), 'qalam-store')) {
            Notification::make()->title(__('admin.demo.blocked'))->warning()->send();

            return;
        }

        $state = $this->form->getState();
        $state['aramex_account_country'] = strtoupper((string) ($state['aramex_account_country'] ?? 'SA'));
        $state['aramex_account_entity'] = strtoupper((string) ($state['aramex_account_entity'] ?? ''));
        Config::save($state);

        foreach (Config::SECRETS as $key) {
            $this->data[$key] = null;
        }

        Notification::make()->success()->title(__('settings.saved'))->send();
    }
}
