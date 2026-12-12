<?php

namespace QalamInvoice\Filament\Resources\Invoices;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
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
use Illuminate\Database\Eloquent\Model;
use QalamInvoice\Access;
use QalamInvoice\Config;
use QalamInvoice\Filament\Resources\Invoices\Pages\CreateInvoice;
use QalamInvoice\Filament\Resources\Invoices\Pages\EditInvoice;
use QalamInvoice\Filament\Resources\Invoices\Pages\ListInvoices;
use QalamInvoice\Filament\Resources\Invoices\Pages\ViewInvoice;
use QalamInvoice\Issuer;
use QalamInvoice\IssueException;
use QalamInvoice\Mailer;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Submitter;
use QalamInvoice\Support\Calculator;
use QalamInvoice\Support\Display;
use App\Core\Documents\Text;
use QalamInvoice\Zatca\Codes;
use Throwable;
use UnitEnum;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $slug = 'qalam-invoices';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function salesGroup(): string
    {
        return __('admin.nav.sales');
    }

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-invoice::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return self::t('invoices');
    }

    public static function getModelLabel(): string
    {
        return self::t('invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('invoices');
    }

    public static function canViewAny(): bool
    {
        return Access::allowed();
    }

    public static function canView(Model $record): bool
    {
        return Access::allowed();
    }

    public static function canCreate(): bool
    {
        return Access::allowed();
    }

    public static function canEdit(Model $record): bool
    {
        return Access::allowed() && $record instanceof Invoice && $record->isDraft();
    }

    public static function canDelete(Model $record): bool
    {
        return Access::allowed() && $record instanceof Invoice && $record->isDraft();
    }

    public static function options(array $keys, string $prefix): array
    {
        return collect($keys)->mapWithKeys(fn (string $k) => [$k => self::t($prefix.$k)])->all();
    }

    public static function displayOptions(): array
    {
        return self::options(Display::KEYS, 'show_');
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);
        $config = Config::get();
        $tax = Config::mode() !== 'nontax';
        $ltr = ['dir' => 'ltr'];
        $numeric = $ltr + ['inputmode' => 'numeric'];

        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make($t('tab_invoice'))->icon('heroicon-o-document-text')->schema([
                    Section::make($t('details'))->columns(4)->schema([
                        Select::make('kind')->label($t('kind'))->options(self::options(Invoice::KINDS, 'kind_'))->default('invoice')->required()->native(false)->live()
                            ->disabledOn('edit'),
                        Select::make('scope')->label($t('scope'))->options(self::options(Config::scopes(), 'scope_'))
                            ->default(in_array($config['default_scope'], Config::scopes(), true) ? $config['default_scope'] : Config::scopes()[0])
                            ->required()->native(false)->live()->visible($tax),
                        Select::make('payment_means')->label($t('payment_means'))->options(self::options(Codes::PAYMENT_MEANS, 'means_'))
                            ->default((string) $config['payment_means'])->required()->native(false),
                        DatePicker::make('due_date')->label($t('due_date'))->native(false)->displayFormat('Y/m/d'),
                        DatePicker::make('supply_date')->label($t('supply_date'))->helperText($t('supply_date_help'))->native(false)->displayFormat('Y/m/d'),
                        DatePicker::make('supply_end_date')->label($t('supply_end_date'))->native(false)->displayFormat('Y/m/d')->afterOrEqual('supply_date'),
                    ]),
                    Section::make($t('adjustment'))->columns(3)->visible(fn (Get $get) => $get('kind') !== 'invoice')->schema([
                        Select::make('original_id')->label($t('original_invoice'))->searchable()->native(false)->live()
                            ->options(fn () => Invoice::query()->where('status', 'issued')->where('kind', 'invoice')->latest('id')->limit(300)->get()
                                ->mapWithKeys(fn (Invoice $i) => [$i->id => $i->number.' — '.($i->customer_name ?: '—').' — '.Calculator::money((int) $i->total)])->all())
                            ->afterStateUpdated(function ($state, Set $set) {
                                $original = $state ? Invoice::query()->find($state) : null;
                                $set('original_number', $original?->number);
                                $set('original_date', $original?->issue_date?->toDateString());
                            }),
                        TextInput::make('original_number')->label($t('original_number'))->maxLength(60)->required(fn (Get $get) => $get('kind') !== 'invoice')->extraInputAttributes($ltr),
                        DatePicker::make('original_date')->label($t('original_date'))->native(false)->displayFormat('Y/m/d'),
                        Textarea::make('reason')->label($t('reason'))->rows(2)->maxLength(1000)->required(fn (Get $get) => $get('kind') !== 'invoice')->columnSpanFull(),
                    ]),
                    Section::make($t('customer'))->columns(4)->schema([
                        TextInput::make('customer_name')->label($t('customer_name'))->maxLength(200)->columnSpan(2)
                            ->required(fn (Get $get) => $tax && $get('scope') === 'standard'),
                        TextInput::make('customer_vat')->label($t('customer_vat'))->maxLength(20)->extraInputAttributes($numeric)->visible($tax)
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail) use ($t) {
                                if (filled($value) && ! preg_match('/^3\d{13}3$/', Text::digits($value))) {
                                    $fail($t('err_customer_vat'));
                                }
                            }),
                        Select::make('customer_id_scheme')->label($t('customer_id_scheme'))->options(self::options(Codes::BUYER_SCHEMES, 'scheme_'))->native(false),
                        TextInput::make('customer_id_number')->label($t('customer_id_number'))->maxLength(40)->extraInputAttributes($ltr)->regex('/^[A-Za-z0-9]*$/'),
                        TextInput::make('customer_building')->label($t('building'))->maxLength(10)->extraInputAttributes($numeric),
                        TextInput::make('customer_street')->label($t('street'))->maxLength(120)->columnSpan(2),
                        TextInput::make('customer_district')->label($t('district'))->maxLength(120),
                        TextInput::make('customer_city')->label($t('city'))->maxLength(80),
                        TextInput::make('customer_postal')->label($t('postal'))->maxLength(10)->extraInputAttributes($numeric),
                        TextInput::make('customer_additional')->label($t('additional'))->maxLength(10)->extraInputAttributes($numeric),
                        TextInput::make('customer_country')->label($t('country'))->default('SA')->required()->length(2)->extraInputAttributes($ltr + ['style' => 'text-transform:uppercase']),
                        TextInput::make('customer_phone')->label($t('phone'))->tel()->maxLength(25)->extraInputAttributes($ltr),
                        TextInput::make('customer_email')->label($t('email'))->email()->maxLength(160)->extraInputAttributes($ltr)->columnSpan(2),
                    ]),
                    Section::make($t('items'))->schema([
                        Grid::make(4)->visible($tax)->schema([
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
                            ->schema(array_values(array_filter([
                                class_exists(\QalamQuotations\Models\Product::class)
                                    ? Select::make('product_pick')->label($t('pick_product'))->placeholder($t('manual_entry'))->dehydrated(false)
                                        ->options(fn () => \QalamQuotations\Models\Product::query()->active()->orderBy('sort')->orderBy('name_ar')->get()->mapWithKeys(fn ($p) => [$p->id => $p->label()])->all())
                                        ->searchable()->live()->columnSpan(12)
                                        ->afterStateUpdated(function ($state, Set $set) {
                                            $product = $state ? \QalamQuotations\Models\Product::query()->find($state) : null;

                                            if ($product) {
                                                foreach (['name_ar', 'name_en', 'description', 'sku', 'unit_ar', 'unit_en'] as $key) {
                                                    $set($key, $product->{$key});
                                                }

                                                $set('unit_price', number_format((float) $product->price, 2, '.', ''));
                                                $set('tax_category', $product->taxable ? 'S' : 'O');
                                                $set('exemption_code', $product->taxable ? null : 'VATEX-SA-OOS');
                                            }
                                        })
                                    : null,
                                TextInput::make('name_ar')->label($t('name_ar'))->maxLength(200)->columnSpan(6)->required(fn (Get $get) => blank($get('name_en'))),
                                TextInput::make('name_en')->label($t('name_en'))->maxLength(200)->columnSpan(6)->extraInputAttributes($ltr),
                                TextInput::make('quantity')->label($t('quantity'))->numeric()->minValue(0.001)->default(1)->required()->live(onBlur: true)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('unit_price')->label($t('unit_price'))->numeric()->minValue(0)->default(0)->required()->live(onBlur: true)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('discount_percent')->label($t('discount_percent'))->numeric()->minValue(0)->maxValue(100)->default(0)->suffix('%')->live(onBlur: true)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('unit_ar')->label($t('unit_ar'))->maxLength(40)->columnSpan(2),
                                TextInput::make('unit_en')->label($t('unit_en'))->maxLength(40)->columnSpan(2)->extraInputAttributes($ltr),
                                TextInput::make('sku')->label($t('sku'))->maxLength(80)->columnSpan(2)->extraInputAttributes($ltr),
                                Select::make('tax_category')->label($t('tax_category'))->options(self::options(Calculator::CATEGORIES, 'cat_'))->default('S')->required()->native(false)->live()->columnSpan(4)->visible($tax)
                                    ->afterStateUpdated(fn ($state, Set $set) => $set('exemption_code', $state === 'O' ? 'VATEX-SA-OOS' : null)),
                                Select::make('exemption_code')->label($t('exemption_code'))->native(false)->columnSpan(5)->live()
                                    ->options(fn (Get $get) => Codes::exemptions((string) $get('tax_category'), app()->getLocale()))
                                    ->visible(fn (Get $get) => $tax && in_array($get('tax_category'), ['Z', 'E', 'O'], true))
                                    ->required(fn (Get $get) => $tax && in_array($get('tax_category'), ['Z', 'E', 'O'], true)),
                                TextInput::make('exemption_reason')->label($t('exemption_reason'))->maxLength(300)->columnSpan(3)
                                    ->visible(fn (Get $get) => $tax && $get('exemption_code') === 'VATEX-SA-OOS'),
                                Textarea::make('description')->label($t('item_description'))->rows(2)->maxLength(2000)->columnSpan(12),
                            ]))),
                        TextEntry::make('live_totals')->hiddenLabel()->html()
                            ->state(fn (Get $get) => self::liveTotals((array) $get('items'), $tax ? (float) $get('vat_rate') : 0.0, (bool) $get('prices_include_vat'), $tax)),
                    ]),
                ]),
                Tab::make($t('tab_texts'))->icon('heroicon-o-language')->columns(2)->schema([
                    Textarea::make('notes_ar')->label($t('notes_ar'))->rows(4)->maxLength(5000)->default($config['notes_ar']),
                    Textarea::make('notes_en')->label($t('notes_en'))->rows(4)->maxLength(5000)->default($config['notes_en'])->extraInputAttributes($ltr),
                    Textarea::make('terms_ar')->label($t('terms_ar'))->rows(6)->maxLength(5000)->default($config['terms_ar']),
                    Textarea::make('terms_en')->label($t('terms_en'))->rows(6)->maxLength(5000)->default($config['terms_en'])->extraInputAttributes($ltr),
                ]),
                Tab::make($t('tab_display'))->icon('heroicon-o-eye')->schema([
                    CheckboxList::make('display')->label($t('display'))->options(self::displayOptions())->default((array) $config['display'])->columns(3)->bulkToggleable(),
                ]),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->components([
            Section::make($t('details'))->columns(4)->columnSpanFull()->schema([
                TextEntry::make('number')->label($t('number'))->weight('bold')->state(fn (Invoice $r) => $r->displayNumber()),
                TextEntry::make('kind')->label($t('kind'))->formatStateUsing(fn (string $state, Invoice $r) => implode(' / ', \QalamInvoice\Document\Builder::title($r))),
                TextEntry::make('status')->label($t('status'))->badge()->formatStateUsing(fn (string $state) => self::t('status_'.$state))
                    ->color(fn (string $state) => $state === 'issued' ? 'success' : 'gray'),
                TextEntry::make('zatca_status')->label($t('zatca_status'))->badge()->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => $state ? self::t('zatca_'.$state) : '—')
                    ->color(fn (?string $state) => self::zatcaColor($state)),
                TextEntry::make('issued_at')->label($t('issued_at'))->dateTime('Y/m/d H:i', 'Asia/Riyadh')->placeholder('—'),
                TextEntry::make('customer_name')->label($t('customer_name'))->placeholder('—'),
                TextEntry::make('reference')->label($t('reference'))->placeholder('—'),
                TextEntry::make('total')->label($t('total'))->formatStateUsing(fn ($state) => Calculator::money((int) $state).' '.\App\Core\Business\Currency::code()),
                TextEntry::make('vat')->label($t('vat'))->formatStateUsing(fn ($state) => Calculator::money((int) $state).' '.\App\Core\Business\Currency::code()),
                TextEntry::make('original_number')->label($t('original_invoice'))->visible(fn (Invoice $r) => $r->kind !== 'invoice'),
                TextEntry::make('reason')->label($t('reason'))->visible(fn (Invoice $r) => $r->kind !== 'invoice')->columnSpan(3),
            ]),
            Section::make($t('zatca'))->columns(4)->columnSpanFull()->visible(fn (Invoice $r) => $r->mode === 'phase2')->schema([
                TextEntry::make('uuid')->label('UUID')->copyable()->extraAttributes(['dir' => 'ltr'])->columnSpan(2),
                TextEntry::make('icv')->label($t('icv')),
                TextEntry::make('environment')->label($t('environment'))->formatStateUsing(fn (?string $state) => $state ? self::t('env_'.$state) : '—'),
                TextEntry::make('hash')->label($t('hash'))->copyable()->extraAttributes(['dir' => 'ltr'])->columnSpan(2),
                TextEntry::make('submitted_at')->label($t('submitted_at'))->dateTime('Y/m/d H:i', 'Asia/Riyadh')->placeholder('—'),
                TextEntry::make('attempts')->label($t('attempts')),
                TextEntry::make('zatca_messages')->label($t('zatca_messages'))->columnSpanFull()->html()
                    ->state(fn (Invoice $r) => self::messagesHtml((array) $r->zatca_messages)),
            ]),
        ]);
    }

    public static function businessNotice(): ?\Illuminate\Support\HtmlString
    {
        $box = fn (string $text, ?string $link = null, ?string $label = null) => '<span style="display:block;margin-top:.35rem;padding:.75rem 1rem;border-radius:.5rem;background:rgba(245,158,11,.12);color:#b45309;font-weight:500">'
            .e($text).($link ? ' <a href="'.e($link).'" style="text-decoration:underline;font-weight:700">'.e((string) $label).'</a>' : '').'</span>';
        $html = '';
        $missing = \QalamInvoice\Support\Seller::missing(Config::mode());

        if ($missing !== []) {
            $labels = implode(app()->getLocale() === 'ar' ? '، ' : ', ', array_map(fn (string $f) => self::t('biz_'.$f), $missing));
            $html .= $box(self::t('business_warning', ['fields' => $labels]), \QalamInvoice\Support\Seller::businessUrl(), self::t('business_fix'));
        }

        if (Config::mode() === 'phase2') {
            $settings = \QalamInvoice\Filament\SettingsPage::getUrl();
            $env = Config::environment();
            $egs = \QalamInvoice\Models\Egs::for($env);

            if ($env !== 'production') {
                $html .= $box(self::t('warn_sandbox', ['env' => self::t('env_'.$env)]), $settings, self::t('settings'));
            }

            if ($egs?->expires_at && $egs->expires_at->isPast()) {
                $html .= $box(self::t('warn_expired'), $settings, self::t('settings'));
            } elseif ($egs?->expires_at && $egs->expires_at->lt(now()->addDays(30))) {
                $html .= $box(self::t('warn_expiring', ['date' => $egs->expires_at->format('Y/m/d')]), $settings, self::t('settings'));
            }

            $unsent = Invoice::query()->where('status', 'issued')->where('mode', 'phase2')->whereIn('zatca_status', ['pending', 'failed'])
                ->where('issued_at', '<', now()->subHours(12))->count();

            if ($unsent > 0) {
                $html .= $box(self::t('warn_unsent', ['count' => $unsent]));
            }
        }

        return $html === '' ? null : new \Illuminate\Support\HtmlString($html);
    }

    public static function messagesHtml(array $messages): string
    {
        if ($messages === []) {
            return '—';
        }

        return '<ul style="margin:0;padding-inline-start:1.2rem">'.implode('', array_map(
            fn (array $m) => '<li dir="auto" style="color:'.(($m['type'] ?? '') === 'ERROR' ? '#b91c1c' : '#b45309').'"><strong>'.e($m['code'] ?? '').'</strong> '.e($m['message'] ?? '').'</li>',
            $messages,
        )).'</ul>';
    }

    public static function zatcaColor(?string $state): string
    {
        return match ($state) {
            'cleared', 'reported' => 'success',
            'pending' => 'warning',
            'rejected', 'failed' => 'danger',
            default => 'gray',
        };
    }

    public static function liveTotals(array $items, float $rate, bool $inclusive, bool $tax): string
    {
        $lines = array_map(fn ($i) => (array) $i + ['tax_category' => $tax ? ($i['tax_category'] ?? 'S') : 'O'], $items);
        $r = Calculator::document($lines, $rate, $inclusive);
        $row = fn (string $label, int $value, bool $strong = false) => '<div style="display:flex;justify-content:space-between;gap:2rem;padding:.25rem 0'.($strong ? ';font-weight:700;font-size:1.05rem;border-top:1px solid rgba(127,127,127,.3);margin-top:.25rem;padding-top:.5rem' : '').'"><span>'.e($label).'</span><span dir="ltr">'.Calculator::money($value).' '.e(\App\Core\Business\Currency::code()).'</span></div>';

        return '<div style="max-width:24rem;margin-inline-start:auto">'
            .$row(self::t('gross'), $r['gross'])
            .($r['discount'] > 0 ? $row(self::t('discount'), -$r['discount']) : '')
            .($tax ? $row(self::t('subtotal'), $r['subtotal']).$row(self::t('vat'), $r['vat']) : '')
            .($r['rounding'] !== 0 ? $row(self::t('total'), $r['total']).$row(self::t('rounding'), $r['rounding']) : '')
            .$row(self::t($r['rounding'] !== 0 ? 'amount_due' : 'total'), $r['payable'], true)
            .'</div>';
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label($t('number'))->searchable()->sortable()->weight('bold')
                    ->state(fn (Invoice $r) => $r->displayNumber()),
                TextColumn::make('kind')->label($t('kind'))->badge()->formatStateUsing(fn (string $state) => self::t('kind_'.$state))
                    ->color(fn (string $state) => match ($state) { 'credit' => 'danger', 'debit' => 'warning', default => 'info' }),
                TextColumn::make('scope')->label($t('scope'))->formatStateUsing(fn (string $state) => self::t('scope_'.$state))->toggleable(),
                TextColumn::make('customer_name')->label($t('customer_name'))->searchable()->placeholder('—'),
                TextColumn::make('reference')->label($t('reference'))->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('issue_date')->label($t('issue_date'))->date('Y/m/d')->sortable()->placeholder('—'),
                TextColumn::make('total')->label($t('total'))->sortable()->formatStateUsing(fn ($state) => Calculator::money((int) $state).' '.\App\Core\Business\Currency::code()),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn (string $state) => self::t('status_'.$state))
                    ->color(fn (string $state) => $state === 'issued' ? 'success' : 'gray'),
                TextColumn::make('zatca_status')->label($t('zatca_status'))->badge()->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => $state ? self::t('zatca_'.$state) : '—')
                    ->color(fn (?string $state) => self::zatcaColor($state)),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(self::options(['draft', 'issued'], 'status_')),
                SelectFilter::make('kind')->label($t('kind'))->options(self::options(Invoice::KINDS, 'kind_')),
                SelectFilter::make('zatca_status')->label($t('zatca_status'))->options(self::options(Invoice::ZATCA_STATUSES, 'zatca_')),
            ])
            ->recordUrl(fn (Invoice $r) => self::getUrl($r->isDraft() ? 'edit' : 'view', ['record' => $r]))
            ->recordActions([
                Action::make('print')->label($t('print'))->icon('heroicon-o-printer')->color('gray')->iconButton()
                    ->url(fn (Invoice $r) => route('qalam-invoice.print', ['id' => $r->id, 'autoprint' => 1]), shouldOpenInNewTab: true),
                Action::make('pdf')->label($t('download_pdf'))->icon('heroicon-o-arrow-down-tray')->color('gray')->iconButton()
                    ->url(fn (Invoice $r) => route('qalam-invoice.pdf', ['id' => $r->id])),
                ActionGroup::make([
                    self::issueAction(),
                    self::emailAction(),
                    self::submitAction(),
                    self::adjustmentAction('credit'),
                    self::adjustmentAction('debit'),
                    self::duplicateAction(),
                    ViewAction::make()->visible(fn (Invoice $r) => $r->isIssued()),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function issueAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('issue')->label($t('issue'))->icon('heroicon-o-check-badge')->color('success')
            ->visible(fn (Invoice $r) => $r->isDraft())
            ->requiresConfirmation()
            ->modalHeading($t('issue_heading'))
            ->modalDescription(fn () => self::t('issue_confirm_'.Config::mode()))
            ->modalSubmitActionLabel($t('issue'))
            ->action(function (Invoice $record) use ($t) {
                try {
                    $issued = Issuer::issue($record);
                } catch (IssueException $e) {
                    Notification::make()->title($t('issue_failed'))->body(implode(' • ', $e->messages()))->danger()->persistent()->send();

                    return null;
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->title($t('issue_failed'))->body($e->getMessage())->danger()->persistent()->send();

                    return null;
                }

                self::notifyZatca($issued, self::t('issued', ['number' => $issued->number]));

                return redirect(self::getUrl('view', ['record' => $issued]));
            });
    }

    public static function submitAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('submit')->label($t('resubmit'))->icon('heroicon-o-arrow-path')->color('warning')
            ->visible(fn (Invoice $r) => $r->isIssued() && $r->mode === 'phase2' && in_array($r->zatca_status, ['pending', 'failed'], true))
            ->action(function (Invoice $record) {
                self::notifyZatca(Submitter::submit($record), self::t('resubmitted'));
            });
    }

    public static function notifyZatca(Invoice $invoice, string $title): void
    {
        $n = Notification::make()->title($title);

        if ($invoice->mode !== 'phase2') {
            $n->success()->send();

            return;
        }

        $body = self::t('zatca_'.$invoice->zatca_status);
        $messages = array_slice((array) $invoice->zatca_messages, 0, 5);

        if ($messages !== []) {
            $body .= ' — '.implode(' • ', array_map(fn ($m) => trim(($m['code'] ?? '').' '.($m['message'] ?? '')), $messages));
        }

        $n->body($body);

        match ($invoice->zatca_status) {
            'cleared', 'reported' => $n->success(),
            'pending' => $n->warning()->persistent(),
            default => $n->danger()->persistent(),
        };

        $n->send();
    }

    public static function emailAction(): Action
    {
        $t = fn (string $key) => self::t($key);

        return Action::make('email')->label($t('send_email'))->icon('heroicon-o-envelope')
            ->visible(fn (Invoice $r) => Mailer::shareable($r))
            ->fillForm(fn (Invoice $record) => [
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
            ->action(function (Invoice $record, array $data) use ($t) {
                try {
                    Mailer::send($record, $data['to'], $data['subject'], $data['body']);
                    Notification::make()->title($t('email_sent'))->success()->send();
                } catch (IssueException $e) {
                    Notification::make()->title($t('email_failed'))->body(implode(' • ', $e->messages()))->danger()->send();
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->title($t('email_failed'))->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function adjustmentAction(string $kind): Action
    {
        return Action::make($kind.'_note')->label(self::t('new_'.$kind))->icon($kind === 'credit' ? 'heroicon-o-receipt-refund' : 'heroicon-o-plus-circle')
            ->visible(fn (Invoice $r) => $r->isIssued() && $r->kind === 'invoice' && ! in_array($r->zatca_status, ['rejected'], true))
            ->requiresConfirmation()
            ->action(function (Invoice $record) use ($kind) {
                $note = $record->adjustment($kind);
                Notification::make()->title(self::t('note_created'))->success()->send();

                return redirect(self::getUrl('edit', ['record' => $note]));
            });
    }

    public static function duplicateAction(): Action
    {
        return Action::make('duplicate')->label(self::t('duplicate'))->icon('heroicon-o-document-duplicate')
            ->requiresConfirmation()
            ->action(function (Invoice $record) {
                $copy = $record->duplicate();
                Notification::make()->title(self::t('duplicated'))->success()->send();

                return redirect(self::getUrl('edit', ['record' => $copy]));
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'create' => CreateInvoice::route('/create'),
            'view' => ViewInvoice::route('/{record}'),
            'edit' => EditInvoice::route('/{record}/edit'),
        ];
    }
}
