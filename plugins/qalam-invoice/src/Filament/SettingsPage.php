<?php

namespace QalamInvoice\Filament;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use QalamInvoice\Access;
use QalamInvoice\Config;
use QalamInvoice\Document\Builder;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;
use QalamInvoice\IssueException;
use QalamInvoice\Models\Egs;
use QalamInvoice\Onboarding;
use QalamInvoice\Support\Display;
use QalamInvoice\Support\Seller;
use QalamInvoice\Zatca\Codes;
use Throwable;
use UnitEnum;

class SettingsPage extends Page
{
    protected static ?string $slug = 'qalam-invoice-settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 2;

    protected string $view = 'qalam-invoice::settings';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return InvoiceResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return InvoiceResource::t('settings');
    }

    public function getTitle(): string
    {
        return InvoiceResource::t('settings_title');
    }

    public static function canAccess(): bool
    {
        return Access::allowed();
    }

    public function mount(): void
    {
        $this->form->fill(Config::get());
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => InvoiceResource::t($key);
        $ltr = ['dir' => 'ltr'];
        $private = fn (string $key) => FileUpload::make($key)->label($t($key))->helperText($t('private_image_help'))
            ->image()->disk(Builder::PRIVATE_DISK)->directory(Builder::PRIVATE_DIR)->visibility('private')
            ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048);
        $prefix = fn (string $key) => TextInput::make($key)->label($t($key))->required()->maxLength(8)->regex('/^[A-Za-z0-9]+$/')->extraInputAttributes($ltr);

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                    Tab::make($t('tab_general'))->icon('heroicon-o-adjustments-horizontal')->schema([
                        Radio::make('mode')->label($t('mode'))->options(InvoiceResource::options(Config::modes(), 'mode_'))
                            ->descriptions(InvoiceResource::options(Config::modes(), 'mode_help_'))->required()->live(),
                        Section::make($t('numbering'))->columns(4)->schema([
                            $prefix('prefix_invoice'),
                            $prefix('prefix_credit'),
                            $prefix('prefix_debit'),
                            Select::make('default_scope')->label($t('default_scope'))->options(InvoiceResource::options(['standard', 'simplified'], 'scope_'))
                                ->required()->native(false)->visible(fn (Get $get) => $get('mode') !== 'nontax'),
                        ]),
                        Section::make($t('defaults'))->columns(4)->schema([
                            Select::make('payment_means')->label($t('payment_means'))->options(InvoiceResource::options(Codes::PAYMENT_MEANS, 'means_'))->required()->native(false),
                            TextInput::make('due_days')->label($t('due_days'))->numeric()->minValue(0)->maxValue(365)->suffix($t('days')),
                            Select::make('paper')->label($t('paper'))->options(['A4' => 'A4', 'Letter' => 'Letter'])->required()->native(false),
                            ColorPicker::make('accent')->label($t('accent'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                        ]),
                        Section::make($t('store'))->visible(fn () => class_exists(\QalamStore\Models\Order::class))->schema([
                            Toggle::make('store_invoices')->label($t('store_invoices'))->helperText($t('store_invoices_help')),
                        ]),
                        Section::make($t('seller'))->description($t('seller_help'))->columns(3)->schema([
                            Select::make('seller_id_scheme')->label($t('seller_id_scheme'))->options(InvoiceResource::options(Codes::SELLER_SCHEMES, 'scheme_'))->required()->native(false),
                            TextInput::make('seller_id')->label($t('seller_id'))->helperText($t('seller_id_help'))->maxLength(40)->regex('/^[A-Za-z0-9]*$/')->extraInputAttributes($ltr),
                            TextEntry::make('seller_preview')->label($t('seller_preview'))->html()->state(fn () => self::sellerPreview()),
                        ]),
                    ]),
                    Tab::make($t('tab_zatca'))->icon('heroicon-o-shield-check')->visible(fn (Get $get) => $get('mode') === 'phase2')->schema([
                        TextEntry::make('egs_status')->hiddenLabel()->html()->state(fn () => self::egsStatus()),
                        Section::make($t('egs'))->description($t('egs_help'))->columns(3)->schema([
                            Select::make('environment')->label($t('environment'))->options(InvoiceResource::options(Config::ENVIRONMENTS, 'env_'))->required()->native(false)->live(),
                            Select::make('egs_invoice_types')->label($t('egs_invoice_types'))->options(InvoiceResource::options(['1100', '1000', '0100'], 'types_'))->required()->native(false),
                            TextInput::make('egs_common_name')->label($t('egs_common_name'))->helperText($t('egs_common_name_help'))->maxLength(64)->extraInputAttributes($ltr),
                            TextInput::make('egs_org_unit')->label($t('egs_org_unit'))->helperText($t('egs_org_unit_help'))->maxLength(64),
                            TextInput::make('egs_location')->label($t('egs_location'))->helperText($t('egs_location_help'))->maxLength(100),
                            TextInput::make('egs_industry')->label($t('egs_industry'))->helperText($t('egs_industry_help'))->maxLength(100),
                        ]),
                    ]),
                    Tab::make($t('tab_display'))->icon('heroicon-o-eye')->schema([
                        CheckboxList::make('display')->label($t('display_defaults'))->options(InvoiceResource::displayOptions())->columns(3)->bulkToggleable(),
                    ]),
                    Tab::make($t('tab_texts'))->icon('heroicon-o-language')->columns(2)->schema([
                        Textarea::make('notes_ar')->label($t('default_notes_ar'))->rows(4)->maxLength(5000),
                        Textarea::make('notes_en')->label($t('default_notes_en'))->rows(4)->maxLength(5000)->extraInputAttributes($ltr),
                        Textarea::make('terms_ar')->label($t('default_terms_ar'))->rows(6)->maxLength(5000),
                        Textarea::make('terms_en')->label($t('default_terms_en'))->rows(6)->maxLength(5000)->extraInputAttributes($ltr),
                    ]),
                    Tab::make($t('tab_bank'))->icon('heroicon-o-building-library')->schema([
                        Section::make($t('bank'))->columns(3)->schema([
                            TextInput::make('bank_name')->label($t('bank_name'))->maxLength(120),
                            TextInput::make('bank_account_name')->label($t('bank_account_name'))->maxLength(200),
                            TextInput::make('iban')->label($t('iban'))->maxLength(34)->extraInputAttributes($ltr)
                                ->rule(fn () => function (string $attribute, $value, \Closure $fail) use ($t) {
                                    if (filled($value) && ! preg_match('/^SA\d{22}$/', strtoupper(preg_replace('/\s/', '', (string) $value)))) {
                                        $fail($t('iban_invalid'));
                                    }
                                }),
                        ]),
                        Section::make($t('signing'))->columns(2)->schema([
                            TextInput::make('signatory_name')->label($t('signatory_name'))->maxLength(120),
                            TextInput::make('signatory_title')->label($t('signatory_title'))->maxLength(120),
                            $private('signature'),
                            $private('stamp'),
                        ]),
                    ]),
                    Tab::make($t('tab_email'))->icon('heroicon-o-envelope')->schema([
                        TextInput::make('email_subject')->label($t('email_subject'))->maxLength(200)->required(),
                        Textarea::make('email_body')->label($t('email_body'))->helperText($t('email_placeholders'))->rows(8)->maxLength(5000)->required(),
                    ]),
                ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => InvoiceResource::t($key);
        $otp = fn () => [TextInput::make('otp')->label($t('otp'))->helperText($t('otp_help'))->required()->regex('/^\d{6}$/')->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code'])];

        return [
            Action::make('onboard')->label($t('onboard'))->icon('heroicon-o-link')->color('primary')
                ->visible(fn () => Config::mode() === 'phase2')
                ->modalHeading($t('onboard_heading'))
                ->modalDescription(fn () => InvoiceResource::t('onboard_description', ['env' => InvoiceResource::t('env_'.Config::environment())]))
                ->schema($otp)
                ->action(function (array $data) use ($t) {
                    try {
                        $checks = Onboarding::run((string) $data['otp']);
                        $warnings = array_sum(array_column($checks, 'warnings'));
                        Notification::make()->title($t('onboarded'))->body($warnings > 0 ? InvoiceResource::t('onboarded_warnings', ['count' => $warnings]) : null)->success()->persistent()->send();
                    } catch (IssueException $e) {
                        Notification::make()->title($t('onboard_failed'))->body(implode(' • ', $e->messages()))->danger()->persistent()->send();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title($t('onboard_failed'))->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('renew')->label($t('renew'))->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => Config::mode() === 'phase2' && filled(Egs::for(Config::environment())?->production_token))
                ->modalHeading($t('renew_heading'))
                ->schema($otp)
                ->action(function (array $data) use ($t) {
                    try {
                        Onboarding::renew((string) $data['otp']);
                        Notification::make()->title($t('renewed'))->success()->send();
                    } catch (IssueException $e) {
                        Notification::make()->title($t('renew_failed'))->body(implode(' • ', $e->messages()))->danger()->persistent()->send();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title($t('renew_failed'))->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
        ];
    }

    public static function sellerPreview(): string
    {
        $s = Seller::current();
        $rows = [
            InvoiceResource::t('legal_name') => Seller::legalName($s),
            InvoiceResource::t('seller_vat') => $s['vat'] ?: '—',
            InvoiceResource::t('seller_id') => $s['id'] ?: '—',
            InvoiceResource::t('address') => Seller::addressLine($s) ?: '—',
        ];

        return implode('<br>', array_map(fn ($k, $v) => '<span style="opacity:.7">'.e($k).':</span> '.e($v), array_keys($rows), $rows));
    }

    public static function egsStatus(): string
    {
        $t = fn (string $key, array $r = []) => InvoiceResource::t($key, $r);
        $env = Config::environment();
        $egs = Egs::for($env);
        $ready = $egs?->ready() ?? false;
        $color = $ready ? '#047857' : '#b45309';
        $lines = [
            '<strong style="color:'.$color.'">'.e($ready ? $t('egs_ready') : $t('egs_not_ready')).'</strong> — '.e($t('env_'.$env)),
        ];

        if ($egs) {
            $lines[] = e($t('egs_serial')).': <span dir="ltr">'.e($egs->serial).'</span>';
            $lines[] = e($t('icv')).': '.(int) $egs->icv;

            if ($egs->expires_at) {
                $lines[] = e($t('expires_at')).': <span dir="ltr">'.e($egs->expires_at->format('Y/m/d')).'</span>';
            }

            foreach ((array) $egs->checks as $check) {
                $lines[] = ($check['passed'] ? '✅ ' : '❌ ').e($t('sample_'.$check['type'])).' — '.e((string) $check['status']).($check['message'] !== '' ? ' — <span dir="auto">'.e($check['message']).'</span>' : '');
            }
        }

        return '<div style="line-height:1.9">'.implode('<br>', $lines).'</div>';
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        foreach (['prefix_invoice', 'prefix_credit', 'prefix_debit'] as $key) {
            $state[$key] = strtoupper((string) $state[$key]);
        }

        if (array_key_exists('iban', $state)) {
            $iban = strtoupper(preg_replace('/\s/', '', (string) ($state['iban'] ?? '')));
            $state['iban'] = $iban !== '' ? trim(chunk_split($iban, 4, ' ')) : '';
        }

        if (array_key_exists('display', $state)) {
            $state['display'] = array_values(array_intersect((array) ($state['display'] ?? []), Display::KEYS));
        }

        Config::save($state);

        Notification::make()->title(InvoiceResource::t('saved'))->success()->send();
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return InvoiceResource::businessNotice();
    }
}
