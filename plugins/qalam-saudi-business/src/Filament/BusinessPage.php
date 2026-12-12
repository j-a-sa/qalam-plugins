<?php

namespace QalamSaudiBusiness\Filament;

use App\Core\Cache\PageCache;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use QalamSaudiBusiness\Config;
use QalamSaudiBusiness\Saudi;
use UnitEnum;

class BusinessPage extends Page
{
    protected static ?string $slug = 'qalam-saudi-business';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 25;

    protected string $view = 'qalam-saudi-business::page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-saudi-business::messages.title');
    }

    public function getTitle(): string
    {
        return __('qalam-saudi-business::messages.title');
    }

    /** Until the owner says whether the business is Saudi, the menu item asks for attention. */
    public static function getNavigationBadge(): ?string
    {
        return Config::get()['region'] === '' ? '!' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $config = Config::get();
        $config['footer_items'] = self::allowed((array) $config['footer_items'], (string) $config['region'], 'footer');
        $config['badge_items'] = self::allowed((array) $config['badge_items'], (string) $config['region'], 'badges');
        $this->form->fill($config);
    }

    /** Footer details and badges a business outside Saudi Arabia can show: the Saudi-only ones are dropped. */
    private static function allowed(array $items, string $region, string $list): array
    {
        if ($region === 'saudi') {
            return array_values($items);
        }

        $keep = $list === 'footer' ? ['legal_name', 'cr', 'vat', 'address', 'phone', 'email'] : ['cr', 'vat'];

        return array_values(array_intersect($items, $keep));
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-saudi-business::messages.'.$key);
        $ltr = ['dir' => 'ltr', 'inputmode' => 'numeric'];
        $rule = fn (callable $check, string $message) => fn () => function (string $attribute, $value, \Closure $fail) use ($check, $message) {
            if (filled($value) && ! $check($value)) {
                $fail($message);
            }
        };

        $saudi = fn (Get $get) => $get('region') === 'saudi';
        $international = fn (Get $get) => $get('region') === 'international';
        $chosen = fn (Get $get) => in_array($get('region'), Config::REGIONS, true);

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('region'))->description($t('region_help'))->schema([
                    Radio::make('region')->hiddenLabel()->options(['saudi' => $t('region_saudi'), 'international' => $t('region_international')])
                        ->descriptions(['saudi' => $t('region_saudi_help'), 'international' => $t('region_international_help')])
                        ->required()->live()
                        ->afterStateUpdated(function (Get $get, Set $set) {
                            $set('footer_items', self::allowed((array) $get('footer_items'), (string) $get('region'), 'footer'));
                            $set('badge_items', self::allowed((array) $get('badge_items'), (string) $get('region'), 'badges'));
                        }),
                ]),
                Section::make($t('identity'))->columns(2)->visible($chosen)->schema([
                    TextInput::make('legal_name_ar')->label($t('legal_name_ar'))->maxLength(200),
                    TextInput::make('legal_name_en')->label($t('legal_name_en'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                    Radio::make('entity')->label($t('entity'))->options(['company' => $t('entity_company'), 'establishment' => $t('entity_establishment'), 'freelancer' => $t('entity_freelancer')])->inline()->columnSpanFull()->visible($saudi),
                    TextInput::make('cr_number')->label($t('cr'))->helperText($t('cr_help'))->maxLength(14)->extraInputAttributes($ltr)->visible($saudi)
                        ->rule($rule(fn ($v) => Saudi::validCr($v), $t('cr_invalid'))),
                    TextInput::make('freelance_number')->label($t('freelance'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])->visible($saudi),
                    TextInput::make('vat_number')->label($t('vat'))->helperText($t('vat_help'))->maxLength(20)->extraInputAttributes($ltr)->visible($saudi)
                        ->rule($rule(fn ($v) => Saudi::validVat($v), $t('vat_invalid'))),
                    TextInput::make('sbc_url')->label($t('sbc_url'))->helperText($t('sbc_help'))->url()->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])->visible($saudi)
                        ->rule($rule(fn ($v) => Saudi::businessLink($v) !== null, $t('https_required'))),
                    TextInput::make('registration_number')->label($t('registration_number'))->helperText($t('registration_help'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])->visible($international),
                    TextInput::make('tax_id')->label($t('tax_id'))->helperText($t('tax_id_help'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])->visible($international),
                    Select::make('currency')->label($t('currency'))->helperText($t('currency_help'))->options(fn () => \App\Core\Business\Currency::options())
                        ->default('SAR')->selectablePlaceholder(false)->visible($international),
                ]),
                Section::make(fn (Get $get) => $t($get('region') === 'saudi' ? 'national_address' : 'address'))
                    ->description(fn (Get $get) => $get('region') === 'saudi' ? $t('national_address_help') : null)
                    ->columns(3)->visible($chosen)->schema([
                        TextInput::make('building_number')->label($t('building_number'))->maxLength(4)->extraInputAttributes($ltr)->rules(['nullable', 'digits:4'])->visible($saudi),
                        TextInput::make('street')->label(fn (Get $get) => $t($get('region') === 'saudi' ? 'street' : 'address_line_1'))->maxLength(160),
                        TextInput::make('address_line_2')->label($t('address_line_2'))->maxLength(160)->visible($international),
                        TextInput::make('district')->label($t('district'))->maxLength(120)->visible($saudi),
                        TextInput::make('city')->label($t('city'))->maxLength(80),
                        TextInput::make('state')->label($t('state'))->maxLength(80)->visible($international),
                        TextInput::make('postal_code')->label($t('postal_code'))->maxLength(20)->extraInputAttributes(['dir' => 'ltr'])
                            ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get, $t) {
                                if ($get('region') === 'saudi' && filled($value) && ! Saudi::validPostalCode($value)) {
                                    $fail($t('postal_invalid'));
                                }
                            }),
                        TextInput::make('country')->label($t('country'))->maxLength(80)->visible($international),
                        TextInput::make('additional_number')->label($t('additional_number'))->maxLength(4)->extraInputAttributes($ltr)->rules(['nullable', 'digits:4'])->visible($saudi),
                        TextInput::make('short_address')->label($t('short_address'))->helperText($t('short_address_help'))->maxLength(9)->extraInputAttributes(['dir' => 'ltr'])->visible($saudi)
                            ->rule($rule(fn ($v) => Saudi::validShortAddress($v), $t('short_invalid'))),
                        TextInput::make('map_url')->label($t('map_url'))->url()->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])->columnSpan(2),
                    ]),
                Section::make($t('vat_settings'))->description($t('vat_settings_help'))->columns(3)->visible($chosen)->schema([
                    Toggle::make('vat_registered')->label($t('vat_registered'))->live()->inline(false),
                    TextInput::make('vat_rate')->label($t('vat_rate'))->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                        ->visible(fn (Get $get) => (bool) $get('vat_registered')),
                    Toggle::make('prices_include_vat')->label($t('prices_include_vat'))->helperText($t('prices_include_vat_help'))->inline(false)
                        ->visible(fn (Get $get) => (bool) $get('vat_registered')),
                ]),
                Section::make($t('contact'))->columns(2)->visible($chosen)->schema([
                    TextInput::make('phone')->label($t('phone'))->tel()->maxLength(25)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('email')->label($t('email'))->email()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                ]),
                Section::make($t('display'))->columns(2)->visible($chosen)->schema([
                    Toggle::make('footer')->label($t('show_footer')),
                    Toggle::make('badges')->label($t('show_badges')),
                    CheckboxList::make('footer_items')->label($t('footer_items'))->options(fn (Get $get) => $get('region') === 'saudi' ? [
                        'legal_name' => $t('legal_name'), 'cr' => $t('cr'), 'freelance' => $t('freelance'), 'vat' => $t('vat'),
                        'address' => $t('address'), 'short_address' => $t('short_address'), 'phone' => $t('phone'), 'email' => $t('email'),
                    ] : [
                        'legal_name' => $t('legal_name'), 'cr' => $t('registration_number'), 'vat' => $t('tax_id'),
                        'address' => $t('address'), 'phone' => $t('phone'), 'email' => $t('email'),
                    ])->columns(2),
                    CheckboxList::make('badge_items')->label($t('badge_items'))->options(fn (Get $get) => $get('region') === 'saudi' ? [
                        'cr' => $t('badge_cr'), 'freelance' => $t('badge_freelance'), 'vat' => $t('badge_vat'), 'sbc' => $t('badge_sbc'),
                    ] : [
                        'cr' => $t('badge_cr'), 'vat' => $t('badge_tax'),
                    ]),
                    Toggle::make('schema')->label($t('schema'))->helperText($t('schema_help'))->columnSpanFull(),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        if (($state['region'] ?? null) === 'saudi') {
            foreach (['cr_number', 'vat_number', 'building_number', 'postal_code', 'additional_number'] as $key) {
                $state[$key] = Saudi::digits($state[$key] ?? '');
            }

            $state['short_address'] = strtoupper(preg_replace('/\s/', '', (string) ($state['short_address'] ?? '')));
        }
        Config::save($state);
        app(PageCache::class)->flush();

        Notification::make()->title(__('qalam-saudi-business::messages.saved'))->success()->send();
    }
}
