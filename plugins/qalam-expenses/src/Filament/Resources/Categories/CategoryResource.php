<?php

namespace QalamExpenses\Filament\Resources\Categories;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamExpenses\Filament\Resources\Categories\Pages\ManageCategories;
use QalamExpenses\Filament\Resources\Shared;
use QalamExpenses\Models\Category;

class CategoryResource extends Resource
{
    use Shared;

    protected static ?string $model = Category::class;

    protected static ?string $slug = 'qalam-expenses-categories';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return self::t('categories');
    }

    public static function getModelLabel(): string
    {
        return self::t('category');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('categories');
    }

    public static function kinds(): array
    {
        return ['expense' => self::t('type_expense'), 'income' => self::t('type_income')];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label(self::t('category_name'))->required()->maxLength(120),
            Select::make('kind')->label(self::t('type'))->options(self::kinds())->default('expense')->required()->native(false),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('entries');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(self::t('category_name'))->searchable()->weight('bold'),
                TextColumn::make('kind')->label(self::t('type'))->badge()->formatStateUsing(fn ($state) => self::kinds()[$state] ?? $state)
                    ->color(fn ($state) => $state === 'income' ? 'success' : 'danger'),
                TextColumn::make('entries_count')->label(self::t('entries'))->numeric(),
            ])
            ->filters([SelectFilter::make('kind')->label(self::t('type'))->options(self::kinds())])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
