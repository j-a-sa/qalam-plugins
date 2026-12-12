<?php

namespace QalamAds\Adsense\Filament;

use App\Core\Cache\PageCache;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use QalamAds\Adsense\Config;
use UnitEnum;

class AdsensePage extends Page
{
    protected static ?string $slug = 'qalam-adsense';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?int $navigationSort = 46;

    protected string $view = 'qalam-ads::adsense.page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return 'AdSense';
    }

    public function getTitle(): string
    {
        return __('qalam-ads::adsense.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $config = Config::get();
        $config['zones'] = array_replace(array_fill_keys(Config::ZONES, ''), (array) $config['zones']);
        $this->form->fill($config);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-ads::adsense.'.$key);
        $units = fn (Get $get) => collect((array) $get('units'))->filter(fn ($u) => is_array($u) && filled($u['name'] ?? null))
            ->mapWithKeys(fn ($u) => [($u['key'] ?? '') ?: Str::slug((string) $u['name']) => $u['name']])->filter(fn ($v, $k) => $k !== '')->all();

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('account'))->columns(2)->schema([
                    TextInput::make('publisher')->label($t('publisher'))->helperText($t('publisher_help'))->placeholder('pub-1234567890123456')
                        ->regex('/^(ca-)?pub-\d{10,20}$/i')->extraInputAttributes(['dir' => 'ltr']),
                    Toggle::make('auto_ads')->label($t('auto_ads'))->helperText($t('auto_ads_help'))->inline(false),
                ]),
                Section::make($t('units'))->description($t('units_help'))->schema([
                    Repeater::make('units')->hiddenLabel()->columns(4)->addActionLabel($t('add_unit'))
                        ->itemLabel(fn (array $state) => $state['name'] ?? null)
                        ->schema([
                            TextInput::make('name')->label($t('unit_name'))->required()->maxLength(80)->live(onBlur: true),
                            TextInput::make('slot')->label($t('slot'))->required()->regex('/^\d{6,15}$/')->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric']),
                            Select::make('format')->label($t('format'))->options([
                                'auto' => $t('format_auto'), 'in-article' => $t('format_in_article'), 'fluid' => $t('format_fluid'),
                                'horizontal' => $t('format_horizontal'), 'rectangle' => $t('format_rectangle'), 'vertical' => $t('format_vertical'),
                            ])->default('auto')->required()->native(false)->live(),
                            TextInput::make('layout_key')->label($t('layout_key'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])->visible(fn (Get $get) => $get('format') === 'fluid'),
                        ]),
                ]),
                Section::make($t('placements'))->columns(3)->schema([
                    ...collect(Config::ZONES)->map(fn (string $zone) => Select::make('zones.'.$zone)->label($t('zone_'.$zone))->options($units)->placeholder($t('none'))->native(false))->all(),
                    TextInput::make('in_content_after')->label($t('in_content_after'))->numeric()->minValue(1)->maxValue(30)->required(),
                    Textarea::make('exclude')->label($t('exclude'))->helperText($t('exclude_help'))->rows(3)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
                ]),
                Section::make('ads.txt')->columns(2)->schema([
                    Toggle::make('ads_txt')->label($t('ads_txt'))->helperText(fn () => url('/ads.txt'))->inline(false),
                    Textarea::make('ads_txt_extra')->label($t('ads_txt_extra'))->helperText($t('ads_txt_extra_help'))->rows(3)->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $state['publisher'] = strtolower(preg_replace('/^ca-/i', '', trim((string) ($state['publisher'] ?? ''))));
        $state['units'] = collect((array) ($state['units'] ?? []))->filter(fn ($u) => is_array($u) && filled($u['name'] ?? null))
            ->map(fn ($u) => array_merge($u, ['key' => ($u['key'] ?? '') ?: (Str::slug((string) $u['name']) ?: 'unit-'.Str::lower(Str::random(5)))]))
            ->values()->all();
        Config::save($state);
        app(PageCache::class)->flush();

        Notification::make()->title(__('qalam-ads::adsense.saved'))->success()->send();
    }
}
