<?php

namespace QalamCrm\Filament\Resources\Companies;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamCrm\Crm;
use QalamCrm\Filament\Resources\Companies\Pages\CreateCompany;
use QalamCrm\Filament\Resources\Companies\Pages\EditCompany;
use QalamCrm\Filament\Resources\Companies\Pages\ListCompanies;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Models\Company;
use UnitEnum;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $slug = 'qalam-crm-companies';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ContactResource::group();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-crm::messages.companies');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-crm::messages.company');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-crm::messages.companies');
    }

    public static function canViewAny(): bool
    {
        return ContactResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('company_name'))->required()->maxLength(200),
                TextInput::make('website')->label($t('website'))->url()->maxLength(300)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('email')->label($t('email'))->email()->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('phone')->label($t('phone'))->tel()->maxLength(30)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('city')->label($t('city'))->maxLength(80),
                TextInput::make('vat')->label($t('vat'))->maxLength(20)->extraInputAttributes(['dir' => 'ltr']),
                Select::make('owner_id')->label($t('owner'))->options(fn () => Crm::team())->default(fn () => auth()->id())->placeholder('—'),
                Textarea::make('notes')->label($t('notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('contacts')->with('owner:id,name');
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('company_name'))->searchable(['name', 'email', 'phone', 'vat'])->weight('bold')->description(fn (Company $r) => $r->city),
                TextColumn::make('contacts_count')->label($t('contacts'))->numeric()->sortable()
                    ->url(fn (Company $r) => ContactResource::getUrl('index', ['filters' => ['company_id' => ['value' => $r->id]]])),
                TextColumn::make('phone')->label($t('phone'))->placeholder('—')->toggleable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('owner.name')->label($t('owner'))->placeholder('—')->toggleable(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
