<?php

namespace QalamHr\Filament\Resources\Leaves;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Filament\Resources\Leaves\Pages\ManageLeaves;
use QalamHr\Filament\Resources\Shared;
use QalamHr\Hr;
use QalamHr\Models\Leave;

class LeaveResource extends Resource
{
    use Shared;

    protected static ?string $model = Leave::class;

    protected static ?string $slug = 'qalam-hr-leaves';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return self::t('leaves');
    }

    public static function getModelLabel(): string
    {
        return self::t('leave');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('leaves');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Leave::query()->where('status', 'pending')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(2)->components([
            Select::make('employee_id')->label($t('employee'))->options(fn () => EmployeeResource::employeeOptions())->searchable()->required()->columnSpanFull(),
            Select::make('type')->label($t('leave_type'))->options(Leave::types())->default('annual')->required()->native(false),
            DatePicker::make('starts_on')->label($t('starts_on'))->required()->native(false),
            DatePicker::make('ends_on')->label($t('ends_on'))->required()->native(false)->afterOrEqual('starts_on'),
            Textarea::make('reason')->label($t('reason'))->rows(2)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employee:id,name,number', 'decider:id,name']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('employee.name')->label($t('employee'))->searchable()->weight('bold')
                    ->description(fn (Leave $r) => Leave::types()[$r->type] ?? $r->type),
                TextColumn::make('starts_on')->label($t('period'))->sortable()
                    ->formatStateUsing(fn (Leave $r) => self::t('period_value', ['from' => $r->starts_on->toDateString(), 'to' => $r->ends_on->toDateString()])),
                TextColumn::make('days')->label($t('days'))->numeric(),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Leave::statuses()[$state] ?? $state)
                    ->color(fn ($state) => Leave::statusColor($state))
                    ->description(fn (Leave $r) => $r->decider?->name),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Leave::statuses()),
                SelectFilter::make('type')->label($t('leave_type'))->options(Leave::types()),
            ])
            ->recordActions([
                Action::make('approve')->label($t('approve'))->icon('heroicon-o-check')->color('success')->iconButton()
                    ->visible(fn (Leave $r) => $r->status === 'pending')
                    ->modalDescription(fn (Leave $r) => $r->employee ? $t('balance_note').' '.Hr::balance($r->employee) : null)
                    ->requiresConfirmation()->action(fn (Leave $r) => Hr::decide($r, true)),
                Action::make('reject')->label($t('reject'))->icon('heroicon-o-x-mark')->color('danger')->iconButton()
                    ->visible(fn (Leave $r) => $r->status === 'pending')
                    ->requiresConfirmation()->action(fn (Leave $r) => Hr::decide($r, false)),
                EditAction::make()->iconButton()->visible(fn (Leave $r) => $r->status === 'pending'),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaves::route('/')];
    }
}
