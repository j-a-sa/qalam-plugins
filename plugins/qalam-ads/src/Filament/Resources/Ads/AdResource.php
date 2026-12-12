<?php

namespace QalamAds\Filament\Resources\Ads;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamAds\Filament\Resources\Ads\Pages\CreateAd;
use QalamAds\Filament\Resources\Ads\Pages\EditAd;
use QalamAds\Filament\Resources\Ads\Pages\ListAds;
use QalamAds\Models\Ad;
use UnitEnum;

class AdResource extends Resource
{
    protected static ?string $model = Ad::class;

    protected static ?string $slug = 'qalam-ads';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?int $navigationSort = 45;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-ads::messages.ads');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-ads::messages.ad_item');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-ads::messages.ads');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-ads::messages.'.$key);
        $image = fn (Get $get) => $get('type') === 'image';

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->helperText($t('name_help'))->required()->maxLength(160),
                Select::make('zone')->label($t('zone'))->options(Ad::zones())->required()->native(false),
                Radio::make('type')->label($t('type'))->options(['image' => $t('type_image'), 'html' => $t('type_html')])->default('image')->inline()->live()->columnSpanFull(),
                FileUpload::make('image')->label($t('image'))->image()->disk('uploads')->directory('ads')->maxSize(4096)->required($image)->visible($image),
                FileUpload::make('image_mobile')->label($t('image_mobile'))->helperText($t('image_mobile_help'))->image()->disk('uploads')->directory('ads')->maxSize(4096)->visible($image),
                TextInput::make('link')->label($t('link'))->url()->maxLength(1000)->extraInputAttributes(['dir' => 'ltr'])->visible($image),
                TextInput::make('alt')->label($t('alt'))->maxLength(200)->visible($image),
                Toggle::make('new_tab')->label($t('new_tab'))->default(true)->visible($image),
                Textarea::make('html')->label($t('html'))->helperText($t('html_help'))->rows(8)->maxLength(20000)->required(fn (Get $get) => $get('type') === 'html')
                    ->visible(fn (Get $get) => $get('type') === 'html')->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace'])->columnSpanFull(),
            ]),
            Section::make($t('schedule'))->columns(4)->columnSpanFull()->schema([
                DateTimePicker::make('starts_at')->label($t('starts_at'))->seconds(false)->native(false),
                DateTimePicker::make('ends_at')->label($t('ends_at'))->seconds(false)->native(false)->after('starts_at'),
                TextInput::make('weight')->label($t('weight'))->helperText($t('weight_help'))->numeric()->minValue(1)->maxValue(100)->default(1),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->placeholder($t('all_languages'))->native(false),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-ads::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->disk('uploads')->height(36),
                TextColumn::make('name')->label($t('name'))->searchable()->weight('bold')->description(fn (Ad $r) => Ad::zones()[$r->zone] ?? $r->zone),
                TextColumn::make('impressions')->label($t('impressions'))->numeric()->sortable(),
                TextColumn::make('clicks')->label($t('clicks'))->numeric()->sortable(),
                TextColumn::make('ctr')->label('CTR')->state(fn (Ad $r) => $r->ctr()),
                TextColumn::make('ends_at')->label($t('ends_at'))->date()->placeholder('—')->color(fn (Ad $r) => $r->ends_at?->isPast() ? 'danger' : null),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->filters([SelectFilter::make('zone')->label($t('zone'))->options(Ad::zones())])
            ->recordActions([
                Action::make('reset')->label($t('reset_stats'))->icon('heroicon-o-arrow-path')->color('gray')->iconButton()
                    ->requiresConfirmation()
                    ->action(fn (Ad $r) => $r->forceFill(['impressions' => 0, 'clicks' => 0])->save()),
                ReplicateAction::make()->iconButton()->excludeAttributes(['impressions', 'clicks']),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAds::route('/'),
            'create' => CreateAd::route('/create'),
            'edit' => EditAd::route('/{record}/edit'),
        ];
    }
}
