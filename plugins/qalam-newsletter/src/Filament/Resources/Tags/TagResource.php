<?php

namespace QalamNewsletter\Filament\Resources\Tags;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;
use QalamNewsletter\Filament\Resources\Tags\Pages\ManageTags;
use QalamNewsletter\Models\Tag;
use UnitEnum;

class TagResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Tag::class;

    protected static ?string $slug = 'qalam-newsletter/tags';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 62;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-newsletter::messages.tags');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-newsletter::messages.tag');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-newsletter::messages.tags');
    }

    public static function canViewAny(): bool
    {
        return SubscriberResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-newsletter::messages.'.$key);

        return $schema->components([
            TextInput::make('name')->label($t('name'))->required()->maxLength(80),
            TextInput::make('slug')->label($t('tag_slug'))->helperText($t('tag_slug_help'))->maxLength(70)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-newsletter::messages.'.$key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->sortable()->weight('bold'),
                TextColumn::make('slug')->label($t('tag_slug'))->copyable()->fontFamily('mono'),
                TextColumn::make('subscribers_count')->label($t('subscribers'))->counts('subscribers')->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTags::route('/')];
    }
}
