<?php

namespace QalamCrm\Filament\Resources\Contacts;

use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamCrm\Crm;
use QalamCrm\Filament\Resources\Contacts\Pages\CreateContact;
use QalamCrm\Filament\Resources\Contacts\Pages\EditContact;
use QalamCrm\Filament\Resources\Contacts\Pages\ListContacts;
use QalamCrm\Filament\Resources\Contacts\Pages\ViewContact;
use QalamCrm\Models\Company;
use QalamCrm\Models\Contact;
use UnitEnum;

class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static ?string $slug = 'qalam-crm';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::group();
    }

    public static function group(): string
    {
        return __('qalam-crm::messages.nav');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-crm::messages.contacts');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-crm::messages.contact');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-crm::messages.contacts');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('customers.manage') ?? false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'phone'];
    }

    public static function companyOptions(): array
    {
        return Company::query()->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(160),
                Select::make('company_id')->label($t('company'))->options(fn () => self::companyOptions())->searchable()->placeholder('—')
                    ->createOptionForm([TextInput::make('name')->label($t('company_name'))->required()->maxLength(200)])
                    ->createOptionUsing(fn (array $data) => Company::query()->create(['name' => $data['name'], 'owner_id' => auth()->id()])->id),
                TextInput::make('email')->label($t('email'))->email()->maxLength(190)->extraInputAttributes(['dir' => 'ltr'])
                    ->unique(table: 'qalam_crm_contacts', column: 'email', ignoreRecord: true),
                TextInput::make('phone')->label($t('phone'))->tel()->maxLength(30)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('job_title')->label($t('job_title'))->maxLength(120),
                Select::make('stage')->label($t('stage'))->options(Contact::stages())->default('lead')->required()->selectablePlaceholder(false),
                Select::make('owner_id')->label($t('owner'))->options(fn () => Crm::team())->default(fn () => auth()->id())->placeholder('—'),
                Select::make('source')->label($t('source'))->options(Contact::sources())->default('manual')->required()->selectablePlaceholder(false),
                Textarea::make('notes')->label($t('notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['company:id,name', 'owner:id,name']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return $table
            ->defaultSort('last_activity_at', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable(['name', 'email', 'phone'])->weight('bold')
                    ->description(fn (Contact $r) => implode(' · ', array_filter([$r->job_title, $r->company?->name]))),
                TextColumn::make('email')->label($t('email'))->placeholder('—')->copyable()->toggleable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('phone')->label($t('phone'))->placeholder('—')->toggleable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('stage')->label($t('stage'))->badge()->formatStateUsing(fn ($state) => $t('stage_'.$state))
                    ->color(fn ($state) => match ($state) { 'customer' => 'success', 'prospect' => 'info', 'lead' => 'warning', default => 'gray' }),
                TextColumn::make('source')->label($t('source'))->formatStateUsing(fn ($state) => $t('source_'.$state))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('owner.name')->label($t('owner'))->placeholder('—')->toggleable(),
                TextColumn::make('last_activity_at')->label($t('last_activity'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('stage')->label($t('stage'))->options(Contact::stages()),
                SelectFilter::make('source')->label($t('source'))->options(Contact::sources()),
                SelectFilter::make('owner_id')->label($t('owner'))->options(fn () => Crm::team()),
                SelectFilter::make('company_id')->label($t('company'))->options(fn () => self::companyOptions())->searchable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([
                BulkAction::make('stage')->label($t('change_stage'))->icon('heroicon-o-arrows-right-left')
                    ->schema([Select::make('stage')->label($t('stage'))->options(Contact::stages())->required()])
                    ->action(fn (Collection $records, array $data) => $records->each(fn (Contact $c) => $c->update(['stage' => $data['stage']]))),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContacts::route('/'),
            'create' => CreateContact::route('/create'),
            'view' => ViewContact::route('/{record}'),
            'edit' => EditContact::route('/{record}/edit'),
        ];
    }
}
