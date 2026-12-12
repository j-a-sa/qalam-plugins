<?php

namespace QalamListings\Filament\Resources\Listings;

use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamListings\Filament\Resources\Listings\Pages\CreateListing;
use QalamListings\Filament\Resources\Listings\Pages\EditListing;
use QalamListings\Filament\Resources\Listings\Pages\ListListings;
use QalamListings\Models\Listing;
use UnitEnum;

class ListingResource extends Resource
{
    protected static ?string $model = Listing::class;

    protected static ?string $slug = 'qalam-listings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 36;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-listings::messages.listings');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-listings::messages.listing');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-listings::messages.listings');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-listings::messages.'.$key);
        $options = fn (array $keys) => collect($keys)->mapWithKeys(fn (string $key) => [$key => $t($key)])->all();

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('listing_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('kind')->label($t('kind'))->helperText($t('kind_help'))->maxLength(80)->datalist(fn () => Listing::values('kind')),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->default(app()->getLocale())->required()->native(false),
                Select::make('offer')->label($t('offer'))->options($options(Listing::OFFERS))->native(false)->live(),
                Select::make('period')->label($t('period'))->options($options(Listing::PERIODS))->native(false)->visible(fn (Get $get) => $get('offer') === 'rent'),
                TextInput::make('price')->label($t('price'))->helperText($t('price_help'))->numeric()->minValue(0)->maxValue(999999999999)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('area')->label($t('area'))->numeric()->minValue(0)->maxValue(4000000000)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('city')->label($t('city'))->maxLength(80)->datalist(fn () => Listing::values('city')),
                TextInput::make('district')->label($t('district'))->maxLength(120),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(300)->columnSpanFull(),
                Textarea::make('body')->label($t('body'))->rows(8)->maxLength(20000)->columnSpanFull(),
            ]),
            Section::make($t('specs'))->description($t('specs_help'))->columnSpanFull()->schema([
                Repeater::make('specs')->hiddenLabel()->columns(2)->maxItems(30)->defaultItems(0)->addActionLabel($t('add_spec'))->reorderable()->schema([
                    TextInput::make('label')->label($t('spec_label'))->required()->maxLength(60),
                    TextInput::make('value')->label($t('spec_value'))->required()->maxLength(120),
                ]),
            ]),
            Section::make($t('images'))->columnSpanFull()->schema([
                FileUpload::make('cover')->label($t('cover'))->image()->disk('uploads')->directory('listings')->maxSize(8192),
                FileUpload::make('images')->label($t('gallery'))->image()->multiple()->reorderable()->panelLayout('grid')->disk('uploads')->directory('listings')->maxSize(8192)->maxFiles(40),
            ]),
            Section::make($t('location'))->description($t('location_help'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('lat')->label($t('lat'))->numeric()->minValue(-90)->maxValue(90)->extraInputAttributes(['dir' => 'ltr', 'step' => 'any']),
                TextInput::make('lng')->label($t('lng'))->numeric()->minValue(-180)->maxValue(180)->extraInputAttributes(['dir' => 'ltr', 'step' => 'any']),
            ]),
            Section::make()->columns(4)->columnSpanFull()->schema([
                Select::make('status')->label($t('status'))->options($options(Listing::STATUSES))->default('available')->required()->native(false),
                Toggle::make('is_published')->label($t('published'))->default(true),
                Toggle::make('is_featured')->label($t('featured')),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-listings::messages.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                ImageColumn::make('cover')->label('')->disk('uploads'),
                TextColumn::make('title')->label($t('listing_title'))->searchable()->description(fn (Listing $r) => implode(' · ', array_filter([(string) $r->district, (string) $r->city]))),
                TextColumn::make('kind')->label($t('kind'))->badge()->placeholder('—'),
                TextColumn::make('offer')->label($t('offer'))->formatStateUsing(fn (?string $state) => $state ? $t($state) : '—')->placeholder('—'),
                TextColumn::make('price')->label($t('price'))->formatStateUsing(fn (Listing $r) => $r->priceText())->placeholder('—'),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn (string $state) => $t($state))
                    ->color(fn (string $state) => ['available' => 'success', 'reserved' => 'warning'][$state] ?? 'gray'),
                IconColumn::make('is_featured')->label($t('featured'))->boolean(),
                IconColumn::make('is_published')->label($t('published'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')->label($t('kind'))->options(fn () => array_combine(Listing::values('kind'), Listing::values('kind')) ?: []),
                SelectFilter::make('offer')->label($t('offer'))->options(['sale' => $t('sale'), 'rent' => $t('rent')]),
                SelectFilter::make('status')->label($t('status'))->options(collect(Listing::STATUSES)->mapWithKeys(fn (string $s) => [$s => $t($s)])->all()),
            ])
            ->recordActions([
                Action::make('view')->label($t('view'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Listing $r) => url('/'.app(PluginManager::class)->instance('qalam-listings')->base().'/'.$r->slug), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListings::route('/'),
            'create' => CreateListing::route('/create'),
            'edit' => EditListing::route('/{record}/edit'),
        ];
    }
}
