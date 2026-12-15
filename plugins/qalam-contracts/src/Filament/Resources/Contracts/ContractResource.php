<?php

namespace QalamContracts\Filament\Resources\Contracts;

use App\Support\Locales;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use QalamContracts\Contracts;
use QalamContracts\Filament\Resources\Contracts\Pages\CreateContract;
use QalamContracts\Filament\Resources\Contracts\Pages\EditContract;
use QalamContracts\Filament\Resources\Contracts\Pages\ListContracts;
use QalamContracts\Filament\Resources\Contracts\Pages\ViewContract;
use QalamContracts\Models\Contract;
use UnitEnum;

class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;

    protected static ?string $slug = 'qalam-contracts';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'number';

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-contracts::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return self::t('contracts');
    }

    public static function getModelLabel(): string
    {
        return self::t('contract');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('contracts');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('sales.manage');
    }

    public static function canEdit($record): bool
    {
        return self::canViewAny() && $record->isEditable();
    }

    public static function canDelete($record): bool
    {
        return self::canViewAny() && $record->status !== 'signed';
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Contract::query()->where('status', 'sent')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(1)->components([
            Section::make($t('client'))->columns(2)->schema([
                TextInput::make('client_name')->label($t('client_name'))->required()->maxLength(160),
                TextInput::make('client_email')->label($t('client_email'))->email()->required()->maxLength(190)
                    ->dehydrateStateUsing(fn ($state) => mb_strtolower(trim((string) $state))),
                TextInput::make('client_company')->label($t('client_company'))->maxLength(200),
                TextInput::make('client_phone')->label($t('client_phone'))->tel()->maxLength(30),
            ]),
            Section::make($t('contract'))->columns(2)->schema([
                TextInput::make('title')->label($t('title'))->required()->maxLength(200)->columnSpanFull(),
                Select::make('locale')->label($t('language'))->native(false)
                    ->options(fn () => collect(Locales::enabled())->mapWithKeys(fn ($code) => [$code => Locales::name($code)])->all())
                    ->default(fn () => Locales::default())->required()->live()
                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                        if (trim((string) $get('body')) === '') {
                            $set('body', Contracts::fill(Contracts::template((string) $state), ['client' => $get('client_name'), 'company' => $get('client_company')]));
                        }
                    }),
                DatePicker::make('valid_until')->label($t('valid_until'))->native(false)->default(now()->addDays(30))->minDate(today()),
                Select::make('quotation_id')->label($t('quotation'))->native(false)->searchable()
                    ->visible(fn () => app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations'))
                    ->options(fn () => app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations')
                        ? \QalamQuotations\Models\Quotation::query()->latest('id')->limit(300)->get()->mapWithKeys(fn ($q) => [$q->id => $q->number.' — '.$q->customer_name])->all()
                        : []),
                MarkdownEditor::make('body')->label($t('body'))->required()->columnSpanFull()
                    ->toolbarButtons([['bold', 'italic'], ['heading', 'bulletList', 'orderedList'], ['undo', 'redo']])
                    ->default(fn () => Contracts::fill(Contracts::template(Locales::default()), []))
                    ->helperText($t('body_help')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label($t('number'))->searchable()->sortable(),
                TextColumn::make('title')->label($t('title'))->searchable()->limit(40),
                TextColumn::make('client_name')->label($t('client'))->searchable(['client_name', 'client_email', 'client_company'])
                    ->description(fn (Contract $c) => $c->client_company ?: $c->client_email),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->formatStateUsing(fn ($state) => $t('status_'.$state))
                    ->color(fn ($state) => match ($state) {
                        'signed' => 'success',
                        'sent' => 'warning',
                        'declined' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('signed_at')->label($t('signed_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label($t('created'))->formatStateUsing(fn ($state) => qalam_admin_date($state, false))->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Contract::statuses()),
            ])
            ->recordUrl(fn (Contract $c) => self::getUrl('view', ['record' => $c]))
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([
                DeleteBulkAction::make()->action(fn (Collection $records) => $records->reject(fn (Contract $c) => $c->status === 'signed')->each->delete()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContracts::route('/'),
            'create' => CreateContract::route('/create'),
            'view' => ViewContract::route('/{record}'),
            'edit' => EditContract::route('/{record}/edit'),
        ];
    }
}
