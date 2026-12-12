<?php

namespace QalamGallery\Filament\Resources\Galleries;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamGallery\Filament\Resources\Galleries\Pages\CreateGallery;
use QalamGallery\Filament\Resources\Galleries\Pages\EditGallery;
use QalamGallery\Filament\Resources\Galleries\Pages\ListGalleries;
use QalamGallery\Models\Gallery;
use UnitEnum;

class GalleryResource extends Resource
{
    protected static ?string $model = Gallery::class;

    protected static ?string $slug = 'qalam-gallery';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 34;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-gallery::messages.galleries');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-gallery::messages.gallery');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-gallery::messages.galleries');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('media.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-gallery::messages.'.$key);

        return $schema->components([
            TextInput::make('name')->label($t('name'))->required()->maxLength(120)->columnSpanFull(),
            FileUpload::make('images')->label($t('images'))->image()->multiple()->reorderable()->panelLayout('grid')->required()->disk('uploads')->directory('gallery')->maxSize(8192)->maxFiles(60)->columnSpanFull(),
            KeyValue::make('captions')->label($t('captions'))->helperText($t('captions_help'))->keyLabel($t('file'))->valueLabel($t('caption'))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('images')->label('')->disk('uploads')->stacked()->limit(4)->circular(),
                TextColumn::make('name')->label(__('qalam-gallery::messages.name'))->searchable(),
                TextColumn::make('count')->label(__('qalam-gallery::messages.images'))->getStateUsing(fn (Gallery $r) => count((array) $r->images)),
                TextColumn::make('updated_at')->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGalleries::route('/'),
            'create' => CreateGallery::route('/create'),
            'edit' => EditGallery::route('/{record}/edit'),
        ];
    }
}
