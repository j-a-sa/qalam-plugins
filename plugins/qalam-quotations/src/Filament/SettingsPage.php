<?php

namespace QalamQuotations\Filament;

use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use QalamQuotations\Access;
use QalamQuotations\Config;
use QalamQuotations\Document\Builder;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Support\Display;
use UnitEnum;

class SettingsPage extends Page
{
    protected static ?string $slug = 'qalam-quotations-settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 5;

    protected string $view = 'qalam-quotations::settings';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return QuotationResource::salesGroup();
    }

    public static function getNavigationLabel(): string
    {
        return QuotationResource::t('settings');
    }

    public function getTitle(): string
    {
        return QuotationResource::t('settings_title');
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
        $t = fn (string $key) => QuotationResource::t($key);
        $ltr = ['dir' => 'ltr'];
        $private = fn (string $key) => FileUpload::make($key)->label($t($key))->helperText($t('private_image_help'))
            ->image()->disk(Builder::PRIVATE_DISK)->directory(Builder::PRIVATE_DIR)->visibility('private')
            ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048);

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()->columnSpanFull()->tabs([
                    Tab::make($t('tab_general'))->icon('heroicon-o-adjustments-horizontal')->columns(3)->schema([
                        TextInput::make('prefix')->label($t('prefix'))->helperText($t('prefix_help'))->required()->maxLength(8)->regex('/^[A-Za-z0-9]+$/')->extraInputAttributes($ltr),
                        TextInput::make('validity_days')->label($t('validity_days'))->numeric()->minValue(0)->maxValue(365)->required()->suffix($t('days')),
                        Select::make('paper')->label($t('paper'))->options(['A4' => 'A4', 'Letter' => 'Letter'])->required()->native(false),
                        ColorPicker::make('accent')->label($t('accent'))->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                    ]),
                    Tab::make($t('tab_display'))->icon('heroicon-o-eye')->schema([
                        CheckboxList::make('display')->label($t('display_defaults'))->helperText($t('display_defaults_help'))
                            ->options(QuotationResource::displayOptions())->columns(3)->bulkToggleable(),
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

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $state['prefix'] = strtoupper((string) $state['prefix']);
        $state['iban'] = strtoupper(preg_replace('/\s/', '', (string) ($state['iban'] ?? '')));
        $state['iban'] = $state['iban'] !== '' ? trim(chunk_split($state['iban'], 4, ' ')) : '';
        $state['display'] = array_values(array_intersect((array) ($state['display'] ?? []), Display::KEYS));
        Config::save($state);

        Notification::make()->title(QuotationResource::t('saved'))->success()->send();
    }
}
