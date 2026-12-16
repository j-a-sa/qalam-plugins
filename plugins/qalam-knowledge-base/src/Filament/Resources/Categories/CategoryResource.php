<?php

namespace QalamKnowledgeBase\Filament\Resources\Categories;

use App\Support\Locales;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamKnowledgeBase\Filament\Resources\Articles\ArticleResource;
use QalamKnowledgeBase\Filament\Resources\Categories\Pages\ManageCategories;
use QalamKnowledgeBase\KnowledgeBase;
use QalamKnowledgeBase\Models\Category;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'qalam-knowledge-base-categories';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ArticleResource::t('nav');
    }

    public static function getNavigationLabel(): string
    {
        return ArticleResource::t('categories');
    }

    public static function getModelLabel(): string
    {
        return ArticleResource::t('category');
    }

    public static function getPluralModelLabel(): string
    {
        return ArticleResource::t('categories');
    }

    public static function canViewAny(): bool
    {
        return KnowledgeBase::canManage();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => ArticleResource::t($key);

        return $schema->columns(1)->components([
            TextInput::make('name')->label($t('category_name'))->required()->maxLength(120),
            TextInput::make('description')->label($t('description'))->maxLength(300),
            Select::make('locale')->label($t('language'))->options(ArticleResource::locales())->placeholder($t('all_languages'))->visible(fn () => Locales::multilingual()),
            TextInput::make('slug')->label($t('slug'))->maxLength(140)->helperText($t('slug_help'))->extraInputAttributes(['dir' => 'ltr'])->rule('regex:/^[\p{L}\p{N}\-]+$/u'),
            TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => ArticleResource::t($key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->modifyQueryUsing(fn ($query) => $query->withCount('articles'))
            ->columns([
                TextColumn::make('name')->label($t('category_name'))->searchable()->weight('bold')->description(fn (Category $c) => $c->description),
                TextColumn::make('locale')->label($t('language'))->badge()->placeholder($t('all_languages'))->formatStateUsing(fn ($state) => Locales::name($state))->visible(fn () => Locales::multilingual()),
                TextColumn::make('articles_count')->label($t('articles'))->numeric(),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
