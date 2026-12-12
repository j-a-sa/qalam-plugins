<?php

namespace QalamTestimonials\Filament\Resources\Logos;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamTestimonials\Filament\Resources\Logos\Pages\CreateLogo;
use QalamTestimonials\Filament\Resources\Logos\Pages\EditLogo;
use QalamTestimonials\Filament\Resources\Logos\Pages\ListLogos;
use QalamTestimonials\Filament\Resources\Testimonials\TestimonialResource;
use QalamTestimonials\Locales;
use QalamTestimonials\Models\Logo;
use UnitEnum;

class LogoResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Logo::class;

    protected static ?string $slug = 'qalam-testimonials/logos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 37;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-testimonials::messages.logos');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-testimonials::messages.logo');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-testimonials::messages.logos');
    }

    public static function canViewAny(): bool
    {
        return TestimonialResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-testimonials::messages.'.$key);

        $locales = Locales::editable();
        $default = Locales::default();
        // One name per enabled language; the default language is required.
        $names = collect($locales)->map(fn (string $name, string $code) => TextInput::make('names.'.$code)
            ->label(count($locales) > 1 ? $t('client').' ('.$name.')' : $t('client'))
            ->helperText($code === $default ? $t('client_help') : null)
            ->required($code === $default)
            ->maxLength(120)
            ->extraInputAttributes(['dir' => Locales::dir($code)]))->values()->all();

        return $schema->components([
            ...$names,
            TextInput::make('url')->label($t('website'))->url()->maxLength(255)->extraInputAttributes(['dir' => 'ltr']),
            FileUpload::make('image')->label($t('logo'))->image()->required()->disk('uploads')->directory('testimonials/logos')->maxSize(2048)->columnSpanFull(),
            TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-testimonials::messages.'.$key);

        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                ImageColumn::make('image')->label($t('logo'))->disk('uploads')->height(36),
                TextColumn::make('name')->label($t('client'))->searchable()->getStateUsing(fn (Logo $record) => $record->displayName()),
                IconColumn::make('is_active')->label($t('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLogos::route('/'),
            'create' => CreateLogo::route('/create'),
            'edit' => EditLogo::route('/{record}/edit'),
        ];
    }
}
