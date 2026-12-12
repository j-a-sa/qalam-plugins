<?php

namespace QalamPopups\Filament\Resources\Popups;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use QalamPopups\Filament\Resources\Popups\Pages\CreatePopup;
use QalamPopups\Filament\Resources\Popups\Pages\EditPopup;
use QalamPopups\Filament\Resources\Popups\Pages\ListPopups;
use QalamPopups\Locales;
use QalamPopups\Models\Popup;
use UnitEnum;

class PopupResource extends Resource
{
    protected static ?string $model = Popup::class;

    protected static ?string $slug = 'qalam-popups';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-window';

    protected static ?int $navigationSort = 47;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-popups::messages.popups');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-popups::messages.popup');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-popups::messages.popups');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-popups::messages.'.$key);
        $locales = Locales::editable();
        $multi = count($locales) > 1;
        // The built-in text in each field's own language, shown as the placeholder.
        $builtIn = fn (string $key, string $code) => __('qalam-popups::messages.'.$key, [], $code);
        $buttonDefault = ['email' => 'subscribe', 'coupon' => 'copy', 'link' => 'go'];
        // A popup limited to one language only needs that language's texts.
        $shows = fn (?string $target, string $code) => blank($target) || $target === $code || ! array_key_exists((string) $target, $locales);

        $texts = fn (string $code) => [
            TextInput::make('texts.'.$code.'.title')->label($t('title'))->maxLength(200)
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            TextInput::make('texts.'.$code.'.button')->label($t('button'))->maxLength(80)
                ->placeholder(fn (Get $get) => isset($buttonDefault[$get('goal')]) ? $builtIn($buttonDefault[$get('goal')], $code) : null)
                ->visible(fn (Get $get) => $get('goal') !== 'notice')
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            Textarea::make('texts.'.$code.'.body')->label($t('body'))->rows(3)->maxLength(1000)->columnSpanFull()
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            TextInput::make('texts.'.$code.'.success')->label($t('success'))->maxLength(300)->columnSpanFull()
                ->placeholder($builtIn('thanks', $code))->helperText($t('success_help'))
                ->visible(fn (Get $get) => $get('goal') === 'email')
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
        ];

        $textFields = $multi
            ? [Tabs::make('languages')->columnSpanFull()->tabs(collect($locales)->map(fn (string $name, string $code) => Tab::make($name)->columns(2)
                ->visible(fn (Get $get) => $shows($get('locale'), $code))
                ->schema($texts($code)))->values()->all())]
            : $texts((string) array_key_first($locales));

        return $schema->components([
            Section::make($t('content'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->helperText($t('name_help'))->required()->maxLength(160),
                Radio::make('layout')->label($t('layout'))->options(['modal' => $t('layout_modal'), 'slide' => $t('layout_slide'), 'bar' => $t('layout_bar')])->default('modal')->inline()->live(),
                Select::make('goal')->label($t('goal'))->options(['email' => $t('goal_email'), 'coupon' => $t('goal_coupon'), 'link' => $t('goal_link'), 'notice' => $t('goal_notice')])->default('email')->required()->native(false)->live(),
                ColorPicker::make('color')->label($t('color')),
                TextInput::make('coupon')->label($t('coupon'))->maxLength(60)->required(fn (Get $get) => $get('goal') === 'coupon')->visible(fn (Get $get) => $get('goal') === 'coupon')->extraInputAttributes(['dir' => 'ltr'])
                    ->datalist(fn () => self::storeCoupons())->helperText(fn () => self::storeCoupons() !== [] ? $t('coupon_store_help') : null),
                TextInput::make('link')->label($t('link'))->maxLength(1000)->required(fn (Get $get) => $get('goal') === 'link')->visible(fn (Get $get) => $get('goal') === 'link')->regex('~^(https?://|/)~')->extraInputAttributes(['dir' => 'ltr']),
                FileUpload::make('image')->label($t('image'))->image()->disk('uploads')->directory('popups')->maxSize(4096)->visible(fn (Get $get) => $get('layout') !== 'bar')->columnSpanFull(),
            ]),
            Section::make($t('texts'))->columns(2)->columnSpanFull()
                ->description($multi ? $t('locales_help') : null)
                ->schema($textFields),
            Section::make($t('when'))->columns(3)->columnSpanFull()->schema([
                Select::make('trigger')->label($t('trigger'))->options(['delay' => $t('trigger_delay'), 'scroll' => $t('trigger_scroll'), 'exit' => $t('trigger_exit'), 'load' => $t('trigger_load')])->default('delay')->required()->native(false)->live(),
                TextInput::make('trigger_value')->label(fn (Get $get) => $get('trigger') === 'scroll' ? $t('scroll_percent') : $t('seconds'))->numeric()->minValue(0)->maxValue(600)->default(5)
                    ->visible(fn (Get $get) => in_array($get('trigger'), ['delay', 'scroll'], true)),
                TextInput::make('frequency_days')->label($t('frequency'))->helperText($t('frequency_help'))->numeric()->minValue(0)->maxValue(365)->default(7),
                Textarea::make('include_paths')->label($t('include'))->helperText($t('paths_help'))->rows(3)->extraInputAttributes(['dir' => 'ltr']),
                Textarea::make('exclude_paths')->label($t('exclude'))->rows(3)->extraInputAttributes(['dir' => 'ltr']),
                CheckboxList::make('devices')->label($t('devices'))->options(['mobile' => $t('mobile'), 'tablet' => $t('tablet'), 'desktop' => $t('desktop')])->helperText($t('devices_help')),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->placeholder($t('all_languages'))->native(false)->live(),
                DateTimePicker::make('starts_at')->label($t('starts_at'))->seconds(false)->native(false),
                DateTimePicker::make('ends_at')->label($t('ends_at'))->seconds(false)->native(false),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-popups::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->weight('bold')->description(fn (Popup $r) => $t('goal_'.$r->goal).' · '.$t('trigger_'.$r->trigger)),
                TextColumn::make('views')->label($t('views'))->numeric()->sortable(),
                TextColumn::make('conversions')->label($t('conversions'))->numeric()->sortable(),
                TextColumn::make('rate')->label($t('rate'))->state(fn (Popup $r) => $r->rate()),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([ReplicateAction::make()->iconButton()->excludeAttributes(['views', 'conversions']), EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPopups::route('/'),
            'create' => CreatePopup::route('/create'),
            'edit' => EditPopup::route('/{record}/edit'),
        ];
    }

    /** Active Qalam Store coupon codes, offered as suggestions so the popup promises a code the store accepts. */
    public static function storeCoupons(): array
    {
        if (! app(\App\Plugins\PluginManager::class)->isActive('qalam-store') || ! class_exists(\QalamStore\Models\Coupon::class)) {
            return [];
        }

        try {
            return \QalamStore\Models\Coupon::query()->where('is_active', true)->orderBy('code')->limit(50)->pluck('code')->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
