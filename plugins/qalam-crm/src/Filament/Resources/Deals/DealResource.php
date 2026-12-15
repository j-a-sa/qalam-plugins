<?php

namespace QalamCrm\Filament\Resources\Deals;

use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamCrm\Crm;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Deals\Pages\CreateDeal;
use QalamCrm\Filament\Resources\Deals\Pages\EditDeal;
use QalamCrm\Filament\Resources\Deals\Pages\ListDeals;
use QalamCrm\Models\Contact;
use QalamCrm\Models\Deal;
use UnitEnum;

class DealResource extends Resource
{
    protected static ?string $model = Deal::class;

    protected static ?string $slug = 'qalam-crm-deals';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ContactResource::group();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-crm::messages.deals');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-crm::messages.deal');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-crm::messages.deals');
    }

    public static function canViewAny(): bool
    {
        return ContactResource::canViewAny();
    }

    public static function contactOptions(): array
    {
        return Contact::query()->latest('last_activity_at')->limit(500)->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('deal_title'))->required()->maxLength(200)->columnSpanFull(),
                Select::make('contact_id')->label($t('contact'))->options(fn () => self::contactOptions())->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Contact::query()->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => Contact::query()->whereKey($value)->value('name'))->placeholder('—'),
                Select::make('company_id')->label($t('company'))->options(fn () => ContactResource::companyOptions())->searchable()->placeholder('—'),
                TextInput::make('value')->label($t('value'))->numeric()->minValue(0)->maxValue(999999999999)->default(0)->suffix($t('currency')),
                Select::make('stage')->label($t('stage'))->options(Deal::stages())->default('new')->required()->selectablePlaceholder(false),
                DatePicker::make('expected_close')->label($t('expected_close'))->native(false),
                Select::make('owner_id')->label($t('owner'))->options(fn () => Crm::team())->default(fn () => auth()->id())->placeholder('—'),
                Textarea::make('notes')->label($t('notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['contact:id,name', 'company:id,name', 'owner:id,name']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('deal_title'))->searchable()->weight('bold')
                    ->description(fn (Deal $r) => implode(' · ', array_filter([$r->contact?->name, $r->company?->name]))),
                TextColumn::make('value')->label($t('value'))->formatStateUsing(fn ($state) => Crm::money($state))->sortable(),
                SelectColumn::make('stage')->label($t('stage'))->options(Deal::stages())->selectablePlaceholder(false),
                TextColumn::make('expected_close')->label($t('expected_close'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state, false) : null)->placeholder('—')->sortable(),
                TextColumn::make('owner.name')->label($t('owner'))->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('stage')->label($t('stage'))->options(Deal::stages()),
                SelectFilter::make('owner_id')->label($t('owner'))->options(fn () => Crm::team()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeals::route('/'),
            'create' => CreateDeal::route('/create'),
            'edit' => EditDeal::route('/{record}/edit'),
        ];
    }
}
