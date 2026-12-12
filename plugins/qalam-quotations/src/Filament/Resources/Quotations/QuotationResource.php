<?php

namespace QalamQuotations\Filament\Resources\Quotations;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamQuotations\Access;
use QalamQuotations\Config;
use QalamQuotations\Filament\Resources\Quotations\Pages\CreateQuotation;
use QalamQuotations\Filament\Resources\Quotations\Pages\EditQuotation;
use QalamQuotations\Filament\Resources\Quotations\Pages\ListQuotations;
use QalamQuotations\Mailer;
use QalamQuotations\Models\Product;
use QalamQuotations\Models\Quotation;
use QalamQuotations\Support\Calculator;
use QalamQuotations\Support\Display;
use Throwable;
use UnitEnum;

class QuotationResource extends Resource
{
    protected static ?string $model = Quotation::class;

    protected static ?string $slug = 'qalam-quotations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'number';

    public static function salesGroup(): string
    {
        return __('admin.nav.sales');
    }

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-quotations::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return self::t('quotations');
    }

    public static function getModelLabel(): string
    {
        return self::t('quotation');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('quotations');
    }

    public static function canViewAny(): bool
    {
        return Access::allowed();
    }

    public static function canCreate(): bool
    {
        return Access::allowed();
    }

    public static function canEdit($record): bool
    {
        return Access::allowed();
    }

    public static function canDelete($record): bool
    {
        return Access::allowed();
    }

    public static function statusOptions(): array
    {
        return collect(Quotation::STATUSES)->mapWithKeys(fn (string $s) => [$s => self::t('status_'.$s)])->all();
    }

    public static function displayOptions(): array
    {
        return collect(Display::KEYS)->mapWithKeys(fn (string $k) => [$k => self::t('show_'.$k)])->all();
    }

    public static function productOptions(): array
    {
        return Product::query()->active()->orderBy('sort')->orderBy('name_ar')->get()
            ->mapWithKeys(fn (Product $p) => [$p->id => $p->label()])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);
        $config = Config::get();
        $ltr = ['dir' => 'ltr'];

        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make($t('tab_quote'))->icon('heroicon-o-document-text')->schema([
                    Section::make($t('customer'))->columns(3)->schema([
                        TextInput::make('customer_name')->label($t('customer_name'))->required()->maxLength(160),
                        TextInput::make('customer_company')->label($t('customer_company'))->maxLength(200),
                        TextInput::make('customer_phone')->label($t('customer_phone'))->tel()->maxLength(25)->extraInputAttributes($ltr),
                        TextInput::make('customer_email')->label($t('customer_email'))->email()->maxLength(160)->extraInputAttributes($ltr),
                        TextInput::make('customer_vat')->label($t('customer_vat'))->maxLength(20)->extraInputAttributes($ltr + ['inputmode' => 'numeric'])
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail) use ($t) {
                                if (filled($value) && ! preg_match('/^3\d{13}3$/', \App\Core\Documents\Text::digits($value))) {
                                    $fail($t('vat_invalid'));
                                }
                            }),
                        TextInput::make('customer_cr')->label($t('customer_cr'))->maxLength(20)->extraInputAttributes($ltr + ['inputmode' => 'numeric']),
                        TextInput::make('customer_address')->label($t('customer_address'))->maxLength(300)->columnSpanFull(),
                    ]),
                    Section::make($t('details'))->columns(4)->schema([
                        TextInput::make('number')->label($t('number'))->disabled()->dehydrated(false)->visibleOn('edit')->extraInputAttributes($ltr),
                        Select::make('status')->label($t('status'))->options(self::statusOptions())->default('draft')->required()->native(false),
                        DatePicker::make('issue_date')->label($t('issue_date'))->default(now())->required()->native(false)->displayFormat('Y/m/d'),
                        DatePicker::make('valid_until')->label($t('valid_until'))->default(now()->addDays(max(0, (int) $config['validity_days'])))->native(false)->displayFormat('Y/m/d')->afterOrEqual('issue_date'),
                        TextInput::make('subject_ar')->label($t('subject_ar'))->maxLength(200)->columnSpan(2),
                        TextInput::make('subject_en')->label($t('subject_en'))->maxLength(200)->columnSpan(2)->extraInputAttributes($ltr),
                    ]),
                    Section::make($t('items'))->schema([
                        Grid::make(4)->schema([
                            TextInput::make('vat_rate')->label($t('vat_rate'))->numeric()->minValue(0)->maxValue(100)->suffix('%')->default(fn () => \App\Core\Business\Vat::rate())->required()->live(onBlur: true),
                            Toggle::make('prices_include_vat')->label($t('prices_include_vat'))->default(fn () => \App\Core\Business\Vat::inclusive())->live()->inline(false),
                        ]),
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship('items')
                            ->orderColumn('sort')
                            ->reorderable()
                            ->collapsible()
                            ->cloneable()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel($t('add_item'))
                            ->itemLabel(fn (array $state) => trim(($state['name_ar'] ?? '') ?: ($state['name_en'] ?? '')) ?: null)
                            ->columns(12)
                            ->live()
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => self::catalogue($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => self::catalogue($data))
                            ->schema([
                                Select::make('product_id')->label($t('pick_product'))->placeholder($t('manual_entry'))
                                    ->options(fn () => self::productOptions())->searchable()->live()->columnSpan(12)
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        $product = $state ? Product::query()->find($state) : null;

                                        if ($product) {
                                            foreach ($product->toLine() as $key => $value) {
                                                if ($key !== 'product_id') {
                                                    $set($key, $value);
                                                }
                                            }
                                        }
                                    }),
                                TextInput::make('name_ar')->label($t('name_ar'))->maxLength(200)->columnSpan(6)
                                    ->required(fn (Get $get) => blank($get('name_en'))),
                                TextInput::make('name_en')->label($t('name_en'))->maxLength(200)->columnSpan(6)->extraInputAttributes($ltr),
                                TextInput::make('quantity')->label($t('quantity'))->numeric()->minValue(0.001)->default(1)->required()->live(onBlur: true)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('unit_price')->label($t('unit_price'))->numeric()->minValue(0)->default(0)->required()->live(onBlur: true)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('discount_percent')->label($t('discount_percent'))->numeric()->minValue(0)->maxValue(100)->default(0)->suffix('%')->live(onBlur: true)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('unit_ar')->label($t('unit_ar'))->maxLength(40)->columnSpan(2),
                                TextInput::make('unit_en')->label($t('unit_en'))->maxLength(40)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('sku')->label($t('sku'))->maxLength(80)->columnSpan(2)->extraInputAttributes($ltr),
                                Textarea::make('description')->label($t('item_description'))->rows(2)->maxLength(2000)->columnSpan(8),
                                Toggle::make('taxable')->label($t('taxable'))->default(true)->live()->inline(false)->columnSpan(2),
                                Toggle::make('save_to_catalog')->label($t('save_to_catalog'))->default(false)->inline(false)->columnSpan(2)
                                    ->visible(fn (Get $get) => blank($get('product_id'))),
                            ]),
                        TextEntry::make('live_totals')->hiddenLabel()->html()
                            ->state(fn (Get $get) => self::liveTotals((array) $get('items'), (float) $get('vat_rate'), (bool) $get('prices_include_vat'))),
                    ]),
                ]),
                Tab::make($t('tab_texts'))->icon('heroicon-o-language')->columns(2)->schema([
                    Textarea::make('notes_ar')->label($t('notes_ar'))->rows(4)->maxLength(5000)->default($config['notes_ar']),
                    Textarea::make('notes_en')->label($t('notes_en'))->rows(4)->maxLength(5000)->default($config['notes_en'])->extraInputAttributes($ltr),
                    Textarea::make('terms_ar')->label($t('terms_ar'))->rows(6)->maxLength(5000)->default($config['terms_ar']),
                    Textarea::make('terms_en')->label($t('terms_en'))->rows(6)->maxLength(5000)->default($config['terms_en'])->extraInputAttributes($ltr),
                ]),
                Tab::make($t('tab_display'))->icon('heroicon-o-eye')->schema([
                    CheckboxList::make('display')->label($t('display'))->helperText($t('display_help'))
                        ->options(self::displayOptions())->default((array) $config['display'])->columns(3)->bulkToggleable(),
                ]),
            ]),
        ]);
    }

    public static function catalogue(array $data): array
    {
        $save = (bool) ($data['save_to_catalog'] ?? false);
        unset($data['save_to_catalog']);

        if ($save && blank($data['product_id'] ?? null) && filled($data['name_ar'] ?? $data['name_en'] ?? null)) {
            $product = Product::query()->create([
                'name_ar' => (string) ($data['name_ar'] ?: $data['name_en']),
                'name_en' => $data['name_en'] ?? null,
                'sku' => $data['sku'] ?? null,
                'unit_ar' => $data['unit_ar'] ?? null,
                'unit_en' => $data['unit_en'] ?? null,
                'price' => Calculator::decimal(Calculator::halalas($data['unit_price'] ?? 0)),
                'taxable' => (bool) ($data['taxable'] ?? true),
                'description' => $data['description'] ?? null,
            ]);
            $data['product_id'] = $product->id;
        }

        return $data;
    }

    public static function liveTotals(array $items, float $rate, bool $inclusive): string
    {
        $r = Calculator::totals($items, $rate, $inclusive);
        $row = fn (string $label, int $value, bool $strong = false) => '<div style="display:flex;justify-content:space-between;gap:2rem;padding:.25rem 0'.($strong ? ';font-weight:700;font-size:1.05rem;border-top:1px solid rgba(127,127,127,.3);margin-top:.25rem;padding-top:.5rem' : '').'"><span>'.e($label).'</span><span dir="ltr">'.Calculator::money($value).' '.e(\App\Core\Business\Currency::code()).'</span></div>';

        return '<div style="max-width:24rem;margin-inline-start:auto">'
            .$row(self::t('gross'), $r['gross'])
            .($r['discount'] > 0 ? $row(self::t('discount'), -$r['discount']) : '')
            .($rate > 0 ? $row(self::t('subtotal'), $r['subtotal']).$row(self::t('vat').' '.rtrim(rtrim(number_format($rate, 2), '0'), '.').'%', $r['vat']) : '')
            .($r['rounding'] !== 0 ? $row(self::t('rounding'), $r['rounding']) : '')
            .$row(self::t('total'), $r['total'], true)
            .'</div>';
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label($t('number'))->searchable()->sortable()->weight('bold'),
                TextColumn::make('customer_name')->label($t('customer_name'))->searchable()
                    ->description(fn (Quotation $r) => $r->customer_company),
                TextColumn::make('issue_date')->label($t('issue_date'))->date('Y/m/d')->sortable(),
                TextColumn::make('valid_until')->label($t('valid_until'))->date('Y/m/d')->sortable()
                    ->color(fn (Quotation $r) => $r->isExpired() ? 'danger' : null),
                TextColumn::make('total')->label($t('total'))->sortable()
                    ->formatStateUsing(fn ($state) => Calculator::money((int) $state).' '.\App\Core\Business\Currency::code()),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->formatStateUsing(fn (string $state) => self::t('status_'.$state))
                    ->color(fn (string $state) => match ($state) {
                        'accepted' => 'success',
                        'sent' => 'info',
                        'rejected' => 'danger',
                        'expired' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(self::statusOptions()),
            ])
            ->recordActions([
                Action::make('print')->label($t('print'))->icon('heroicon-o-printer')->color('gray')->iconButton()
                    ->url(fn (Quotation $r) => route('qalam-quotations.print', ['id' => $r->id, 'autoprint' => 1]), shouldOpenInNewTab: true),
                Action::make('pdf')->label($t('download_pdf'))->icon('heroicon-o-arrow-down-tray')->color('gray')->iconButton()
                    ->url(fn (Quotation $r) => route('qalam-quotations.pdf', ['id' => $r->id])),
                ActionGroup::make([
                    self::emailAction(),
                    self::duplicateAction(),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function emailAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('email')->label($t('send_email'))->icon('heroicon-o-envelope')
            ->fillForm(fn (Quotation $record) => [
                'to' => $record->customer_email,
                'subject' => Mailer::subject($record),
                'body' => Mailer::body($record),
            ])
            ->schema([
                TextInput::make('to')->label($t('email_to'))->email()->required()->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('subject')->label($t('email_subject'))->required()->maxLength(200),
                Textarea::make('body')->label($t('email_body'))->rows(8)->required()->maxLength(5000),
            ])
            ->modalSubmitActionLabel($t('send'))
            ->action(function (Quotation $record, array $data) use ($t) {
                try {
                    Mailer::send($record, $data['to'], $data['subject'], $data['body']);
                    Notification::make()->title($t('email_sent'))->success()->send();
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->title($t('email_failed'))->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function duplicateAction(): Action
    {
        return Action::make('duplicate')->label(self::t('duplicate'))->icon('heroicon-o-document-duplicate')
            ->requiresConfirmation()
            ->action(function (Quotation $record) {
                $copy = $record->duplicate();
                Notification::make()->title(self::t('duplicated', ['number' => $copy->number]))->success()->send();

                return redirect(self::getUrl('edit', ['record' => $copy]));
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotations::route('/'),
            'create' => CreateQuotation::route('/create'),
            'edit' => EditQuotation::route('/{record}/edit'),
        ];
    }
}
