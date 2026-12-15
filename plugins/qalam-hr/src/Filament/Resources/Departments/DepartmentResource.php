<?php

namespace QalamHr\Filament\Resources\Departments;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamHr\Filament\Resources\Departments\Pages\ManageDepartments;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Filament\Resources\Shared;
use QalamHr\Models\Department;

class DepartmentResource extends Resource
{
    use Shared;

    protected static ?string $model = Department::class;

    protected static ?string $slug = 'qalam-hr-departments';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return self::t('departments');
    }

    public static function getModelLabel(): string
    {
        return self::t('department');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('departments');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label(self::t('department_name'))->required()->maxLength(120),
            Select::make('manager_id')->label(self::t('manager'))->options(fn () => EmployeeResource::employeeOptions())->searchable()->placeholder('—'),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('manager:id,name')->withCount(['employees' => fn ($q) => $q->current()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(self::t('department_name'))->searchable()->weight('bold'),
                TextColumn::make('manager.name')->label(self::t('manager'))->placeholder('—'),
                TextColumn::make('employees_count')->label(self::t('employees'))->numeric(),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
