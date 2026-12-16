<?php

namespace QalamExpenses\Filament\Resources\Entries;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use QalamExpenses\Expenses;
use QalamExpenses\Filament\Resources\Entries\Pages\CreateEntry;
use QalamExpenses\Filament\Resources\Entries\Pages\EditEntry;
use QalamExpenses\Filament\Resources\Entries\Pages\ListEntries;
use QalamExpenses\Filament\Resources\Shared;
use QalamExpenses\Models\Account;
use QalamExpenses\Models\Category;
use QalamExpenses\Models\Entry;

class EntryResource extends Resource
{
    use Shared;

    protected static ?string $model = Entry::class;

    protected static ?string $slug = 'qalam-expenses';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return self::t('entries');
    }

    public static function getModelLabel(): string
    {
        return self::t('entry');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('entries');
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $replace = []) => self::t($key, $replace);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                ToggleButtons::make('type')->label($t('type'))->options(Entry::types())->default('expense')->required()->inline()->live()->columnSpanFull()
                    ->colors(['expense' => 'danger', 'income' => 'success', 'transfer' => 'gray']),
                DatePicker::make('entry_date')->label($t('entry_date'))->required()->native(false)->default(now()),
                TextInput::make('amount')->label($t('amount'))->required()->numeric()->minValue(0.01)->maxValue(999999999999)->suffix($t('currency'))->live(onBlur: true)
                    ->helperText($t('amount_help')),
                Select::make('vat_mode')->label($t('vat'))->options(['none' => $t('vat_none'), 'included' => $t('vat_included', ['rate' => rtrim(rtrim(number_format(Expenses::vatRate(), 2), '0'), '.')]), 'custom' => $t('vat_custom')])
                    ->default('none')->native(false)->live()->afterStateHydrated(fn ($component, ?Entry $record) => $component->state(Expenses::vatMode($record)))
                    ->hidden(fn ($get) => $get('type') === 'transfer'),
                TextInput::make('vat')->label($t('vat_amount'))->numeric()->minValue(0)->suffix($t('currency'))
                    ->visible(fn ($get) => $get('type') !== 'transfer' && $get('vat_mode') === 'custom'),
                Select::make('category_id')->label($t('category'))->searchable()->placeholder('—')
                    ->options(fn ($get) => Category::options($get('type') === 'income' ? 'income' : 'expense'))
                    ->createOptionForm([TextInput::make('name')->label($t('category_name'))->required()->maxLength(120)])
                    ->createOptionUsing(fn (array $data, $get) => Category::query()->create(['name' => $data['name'], 'kind' => $get('type') === 'income' ? 'income' : 'expense'])->id)
                    ->hidden(fn ($get) => $get('type') === 'transfer'),
                Select::make('account_id')->label(fn ($get) => $get('type') === 'transfer' ? $t('from_account') : $t('account'))->options(fn () => Account::options())->placeholder('—')
                    ->required(fn ($get) => $get('type') === 'transfer'),
                Select::make('to_account_id')->label($t('to_account'))->options(fn () => Account::options())->different('account_id')
                    ->visible(fn ($get) => $get('type') === 'transfer')->required(fn ($get) => $get('type') === 'transfer'),
                TextInput::make('payee')->label(fn ($get) => $get('type') === 'income' ? $t('payer') : $t('payee'))->maxLength(160)
                    ->hidden(fn ($get) => $get('type') === 'transfer'),
                TextInput::make('reference')->label($t('reference'))->maxLength(60),
                Select::make('repeat')->label($t('repeat'))->options(Entry::repeats())->default('none')->native(false)
                    ->helperText($t('repeat_help'))->hidden(fn ($get) => $get('type') === 'transfer'),
                FileUpload::make('receipt_path')->label($t('receipt'))->disk(Entry::DISK)->directory(Entry::DIRECTORY.'/'.now()->format('Y/m'))
                    ->visibility('private')->storeFileNamesIn('receipt_name')->maxSize(Entry::MAX_KB)->acceptedFileTypes(Entry::FILE_TYPES)->columnSpanFull(),
                Textarea::make('notes')->label($t('notes'))->rows(2)->maxLength(3000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category:id,name', 'account:id,name', 'toAccount:id,name']);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $replace = []) => self::t($key, $replace);

        return $table
            ->defaultSort('entry_date', 'desc')
            ->columns([
                TextColumn::make('entry_date')->label($t('entry_date'))->date()->sortable(),
                TextColumn::make('type')->label($t('type'))->badge()->formatStateUsing(fn ($state) => Entry::types()[$state] ?? $state)->color(fn ($state) => Entry::typeColor($state)),
                TextColumn::make('payee')->label($t('details'))->searchable(['payee', 'reference', 'notes'])->placeholder('—')
                    ->state(fn (Entry $e) => $e->type === 'transfer' ? $t('transfer_value', ['from' => $e->account?->name ?? '—', 'to' => $e->toAccount?->name ?? '—']) : ($e->payee ?: $e->category?->name))
                    ->description(fn (Entry $e) => implode(' · ', array_filter([$e->type !== 'transfer' && $e->payee ? $e->category?->name : null, $e->reference, $e->repeat !== 'none' ? Entry::repeats()[$e->repeat] : null]))),
                TextColumn::make('amount')->label($t('amount'))->sortable()->formatStateUsing(fn ($state) => Expenses::money($state))
                    ->color(fn (Entry $e) => $e->type === 'income' ? 'success' : null)
                    ->description(fn (Entry $e) => (float) $e->vat > 0 ? $t('vat').': '.Expenses::money($e->vat) : null),
                TextColumn::make('account.name')->label($t('account'))->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->label($t('type'))->options(Entry::types()),
                SelectFilter::make('category_id')->label($t('category'))->relationship('category', 'name'),
                SelectFilter::make('account_id')->label($t('account'))->options(fn () => Account::query()->orderBy('name')->pluck('name', 'id')->all()),
                Filter::make('dates')->schema([
                    DatePicker::make('from')->label($t('from'))->native(false),
                    DatePicker::make('until')->label($t('until'))->native(false),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))),
            ])
            ->recordActions([
                Action::make('receipt')->label($t('download_receipt'))->icon('heroicon-o-paper-clip')->color('gray')->iconButton()
                    ->visible(fn (Entry $e) => $e->hasReceipt())
                    ->action(fn (Entry $e) => Storage::disk(Entry::DISK)->download($e->receipt_path, $e->receipt_name ?: basename($e->receipt_path))),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEntries::route('/'),
            'create' => CreateEntry::route('/create'),
            'edit' => EditEntry::route('/{record}/edit'),
        ];
    }
}
