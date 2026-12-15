<?php

namespace QalamExpenses\Filament\Resources\Accounts;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamExpenses\Expenses;
use QalamExpenses\Filament\Resources\Accounts\Pages\ManageAccounts;
use QalamExpenses\Filament\Resources\Shared;
use QalamExpenses\Models\Account;

class AccountResource extends Resource
{
    use Shared;

    protected static ?string $model = Account::class;

    protected static ?string $slug = 'qalam-expenses-accounts';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return self::t('accounts');
    }

    public static function getModelLabel(): string
    {
        return self::t('account');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('accounts');
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(1)->components([
            TextInput::make('name')->label($t('account_name'))->required()->maxLength(120),
            Select::make('kind')->label($t('account_kind'))->options(Account::kinds())->default('bank')->required()->native(false),
            TextInput::make('iban')->label('IBAN')->maxLength(40)->regex('/^[A-Za-z]{2}[0-9A-Za-z ]{10,36}$/')->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('opening_balance')->label($t('opening_balance'))->numeric()->default(0)->suffix($t('currency'))->helperText($t('opening_balance_help')),
            Toggle::make('is_active')->label($t('in_use'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('account_name'))->searchable()->weight('bold')->description(fn (Account $a) => Account::kinds()[$a->kind] ?? $a->kind),
                TextColumn::make('balance')->label($t('balance'))->state(fn (Account $a) => $a->balance())->formatStateUsing(fn ($state) => Expenses::money($state))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : null),
                IconColumn::make('is_active')->label($t('in_use'))->boolean(),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAccounts::route('/')];
    }
}
