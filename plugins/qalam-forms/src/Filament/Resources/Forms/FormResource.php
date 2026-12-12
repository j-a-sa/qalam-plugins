<?php

namespace QalamForms\Filament\Resources\Forms;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamForms\Filament\Resources\Forms\Pages\CreateForm;
use QalamForms\Filament\Resources\Forms\Pages\EditForm;
use QalamForms\Filament\Resources\Forms\Pages\ListForms;
use QalamForms\Filament\Resources\Forms\RelationManagers\SubmissionsRelationManager;
use QalamForms\Conditions;
use QalamForms\Formula;
use QalamForms\Templates;
use QalamForms\Locales;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;
use QalamForms\Payments\Payments;
use QalamForms\Plugin;
use UnitEnum;

class FormResource extends Resource
{
    protected static ?string $model = Form::class;

    protected static ?string $slug = 'qalam-forms';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 28;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-forms::messages.forms');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-forms::messages.form');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-forms::messages.forms');
    }

    public static function getNavigationBadge(): ?string
    {
        $unread = Submission::query()->whereNull('read_at')->count();

        return $unread > 0 ? (string) $unread : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('customers.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-forms::messages.'.$key);
        $locales = Locales::editable();
        $default = Locales::default();
        $multi = count($locales) > 1;
        $isChoice = fn (Get $get) => in_array($get('type'), ['select', 'radio', 'items'], true);
        $takesInput = fn (Get $get) => ! in_array($get('type'), Form::INPUTLESS, true);
        $typed = fn (string $type) => fn (Get $get) => $get('type') === $type;
        $amountRule = fn () => function (string $attribute, mixed $value, \Closure $fail) {
            if (filled($value) && Payments::minor($value) === null) {
                $fail(__('qalam-forms::messages.amount_format'));
            }
        };
        // The built-in text in each field's own language, shown as the placeholder.
        $builtIn = fn (string $key, string $code) => __('qalam-forms::messages.'.$key, [], $code);
        // One tab per language on a multilingual site (default language first), else plain inputs.
        $perLanguage = fn (\Closure $inputs) => $multi
            ? [Tabs::make('languages')->columnSpanFull()->tabs(collect($locales)->map(fn (string $name, string $code) => Tab::make($name)->columns(2)->schema($inputs($code)))->values()->all())]
            : $inputs($default);

        $fieldTexts = fn (string $code) => [
            TextInput::make('labels.'.$code)->label($t('label'))->required($code === $default)->maxLength(120)
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            TextInput::make('placeholders.'.$code)->label($t('placeholder'))->maxLength(120)->visible(fn (Get $get) => ! in_array($get('type'), [...Form::INPUTLESS, ...Form::PAYMENT_TYPES], true))
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            TextInput::make('helps.'.$code)->label($t('help'))->maxLength(200)->columnSpanFull()->visible(fn (Get $get) => $get('type') !== 'step')
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            // The default-language options are the values visitors submit and submissions keep;
            // other languages only translate how each option is shown.
            $code === $default
                ? Textarea::make('options')->label(fn (Get $get) => $get('type') === 'items' ? $t('items') : $t('options'))->helperText(fn (Get $get) => $get('type') === 'items' ? $t('items_help') : $t('options_help'))->rows(3)->columnSpanFull()
                    ->formatStateUsing(fn ($state) => is_array($state) ? implode("\n", Form::options($state)) : $state)
                    ->extraInputAttributes(['dir' => Locales::dir($code)])
                    ->visible($isChoice)
                    ->required($isChoice)
                : Textarea::make('option_labels.'.$code)->label($t('options'))->helperText(__('qalam-forms::messages.option_labels_help', ['language' => $locales[$default] ?? $default]))->rows(3)->columnSpanFull()
                    ->extraInputAttributes(['dir' => Locales::dir($code)])
                    ->visible($isChoice),
        ];

        $formTexts = fn (string $code) => [
            TextInput::make('submit_labels.'.$code)->label($t('submit_label'))->placeholder($builtIn('send', $code))->maxLength(60)
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
            Textarea::make('success_messages.'.$code)->label($t('success_message'))->placeholder($builtIn('sent', $code))->rows(2)->maxLength(500)
                ->extraInputAttributes(['dir' => Locales::dir($code)]),
        ];

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                Select::make('template')->label($t('template'))->helperText($t('template_help'))->columnSpanFull()->native(false)->live()->dehydrated(false)
                    ->options(collect(Templates::KEYS)->mapWithKeys(fn (string $key) => [$key => __('qalam-forms::messages.templates.'.$key)])->all())
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        if ($state !== null && ($template = Templates::get($state)) !== null) {
                            $set('name', $template['name']);
                            $set('fields', $template['fields']);
                        }
                    })
                    ->visibleOn('create'),
                TextInput::make('name')->label($t('name'))->required()->maxLength(120),
                TextInput::make('slug')->label($t('slug'))->helperText($t('slug_help'))->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                Repeater::make('fields')
                    ->label($t('fields'))
                    ->helperText($multi ? $t('locales_help') : null)
                    ->columnSpanFull()
                    ->columns(3)
                    ->reorderable()
                    ->collapsible()
                    ->minItems(1)
                    ->itemLabel(fn (array $state) => Form::pick((array) ($state['labels'] ?? []), $default))
                    ->default([
                        ['labels' => Plugin::builtIn('default_name'), 'name' => 'name', 'type' => 'text', 'required' => true],
                        ['labels' => Plugin::builtIn('default_email'), 'name' => 'email', 'type' => 'email', 'required' => true],
                        ['labels' => Plugin::builtIn('default_message'), 'name' => 'message', 'type' => 'textarea', 'required' => true],
                    ])
                    ->schema([
                        TextInput::make('name')->label($t('field_name'))->helperText($t('field_name_help'))->maxLength(60)->extraInputAttributes(['dir' => 'ltr']),
                        Select::make('type')->label($t('type'))->options(collect(Form::TYPES)->mapWithKeys(fn ($type) => [$type => __('qalam-forms::messages.types.'.$type)])->all())->required()->default('text')->live()->native(false),
                        Select::make('width')->label($t('width'))->options(['full' => $t('width_full'), 'half' => $t('width_half')])->default('full')->selectablePlaceholder(false)->native(false)
                            ->visible(fn (Get $get) => $get('type') !== 'step'),
                        Toggle::make('required')->label($t('required_field'))->inline(false)->columnSpanFull()->visible($takesInput),
                        TextInput::make('formula')->label($t('formula'))->helperText($t('formula_help'))->columnSpan(2)->maxLength(Formula::MAX_LENGTH)
                            ->extraInputAttributes(['dir' => 'ltr'])->required(fn (Get $get) => $get('type') === 'calculation')
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                                if (filled($value) && ! Formula::valid((string) $value)) {
                                    $fail(__('qalam-forms::messages.formula_invalid'));
                                }
                            })
                            ->visible(fn (Get $get) => $get('type') === 'calculation'),
                        Select::make('decimals')->label($t('decimals'))->options([0 => '0', 1 => '1', 2 => '2', 3 => '3'])->default(2)->selectablePlaceholder(false)->native(false)
                            ->visible(fn (Get $get) => $get('type') === 'calculation'),
                        Toggle::make('quantity')->label($t('items_quantity'))->helperText($t('items_quantity_help'))->inline(false)->columnSpanFull()->visible($typed('items')),
                        Textarea::make('presets')->label($t('presets'))->helperText($t('presets_help'))->rows(3)->columnSpanFull()->extraInputAttributes(['dir' => 'ltr'])
                            ->formatStateUsing(fn ($state) => is_array($state) ? implode("\n", Form::options($state)) : $state)
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                                foreach (Form::options($value) as $line) {
                                    if (Payments::minor($line) === null) {
                                        $fail(__('qalam-forms::messages.amount_format'));

                                        return;
                                    }
                                }
                            })
                            ->visible($typed('amount')),
                        Toggle::make('custom')->label($t('amount_custom'))->inline(false)->live()->visible($typed('amount')),
                        TextInput::make('min')->label($t('amount_min'))->maxLength(12)->extraInputAttributes(['dir' => 'ltr'])->rule($amountRule)
                            ->visible(fn (Get $get) => $get('type') === 'amount' && $get('custom')),
                        TextInput::make('max')->label($t('amount_max'))->maxLength(12)->extraInputAttributes(['dir' => 'ltr'])->rule($amountRule)
                            ->visible(fn (Get $get) => $get('type') === 'amount' && $get('custom')),
                        Select::make('show_if_field')->label($t('show_if'))->placeholder($t('always'))->native(false)->live()
                            ->options(fn (Get $get) => collect((array) $get('../../fields'))->pluck('name')->filter(fn ($n) => is_string($n) && $n !== '' && $n !== $get('name'))->mapWithKeys(fn ($n) => [$n => $n])->all()),
                        Select::make('show_if_operator')->label($t('show_if_operator'))->native(false)->live()->default('equals')->selectablePlaceholder(false)
                            ->options(collect(Conditions::OPERATORS)->mapWithKeys(fn ($o) => [$o => __('qalam-forms::messages.operators.'.$o)])->all())
                            ->visible(fn (Get $get) => filled($get('show_if_field'))),
                        TextInput::make('show_if_value')->label($t('show_if_value'))->helperText($t('show_if_value_help'))->maxLength(200)
                            ->visible(fn (Get $get) => filled($get('show_if_field')) && in_array($get('show_if_operator') ?? 'equals', ['equals', 'not_equals'], true)),
                        Grid::make(2)->columnSpanFull()->schema($perLanguage($fieldTexts)),
                    ]),
            ]),
            Section::make($t('payment'))->description($t('payment_help'))->columns(2)->columnSpanFull()->schema([
                Toggle::make('payment.enabled')->label($t('payment_enabled'))->live()->columnSpanFull(),
                Select::make('payment.source')->label($t('payment_source'))->native(false)->live()->default('fixed')->selectablePlaceholder(false)
                    ->options(collect(Payments::SOURCES)->mapWithKeys(fn (string $source) => [$source => __('qalam-forms::messages.payment_sources.'.$source)])->all())
                    ->visible(fn (Get $get) => (bool) $get('payment.enabled')),
                TextInput::make('payment.amount')->label($t('payment_amount_fixed'))->suffix(\App\Core\Business\Currency::symbol())->maxLength(12)->extraInputAttributes(['dir' => 'ltr'])
                    ->rule($amountRule)->required(fn (Get $get) => (bool) $get('payment.enabled') && ($get('payment.source') ?? 'fixed') === 'fixed')
                    ->visible(fn (Get $get) => (bool) $get('payment.enabled') && ($get('payment.source') ?? 'fixed') === 'fixed'),
                Select::make('payment.field')->label($t('payment_field'))->helperText($t('payment_field_help'))->native(false)
                    ->options(fn (Get $get) => Payments::amountFields((array) $get('fields')))
                    ->required(fn (Get $get) => (bool) $get('payment.enabled') && $get('payment.source') === 'field')
                    ->visible(fn (Get $get) => (bool) $get('payment.enabled') && $get('payment.source') === 'field'),
            ])->visible(fn () => Payments::available()),
            Section::make($t('after_submit'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('notify_email')->label($t('notify_email'))->helperText($t('notify_email_help'))->maxLength(255)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('redirect_url')->label($t('redirect_url'))->helperText($t('redirect_url_help'))->maxLength(255)->extraInputAttributes(['dir' => 'ltr']),
                Grid::make(2)->columnSpanFull()->schema($perLanguage($formTexts)),
                TextInput::make('webhook_url')->label($t('webhook_url'))->helperText($t('webhook_url_help'))->maxLength(500)->url()
                    ->rule('starts_with:https://')->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
                TextInput::make('webhook_secret')->label($t('webhook_secret'))->helperText($t('webhook_secret_help'))->readOnly()->dehydrated(false)
                    ->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull()->visible(fn (?Form $record) => filled($record?->webhook_secret)),
                Toggle::make('store_submissions')->label($t('store_submissions'))->default(true),
                Toggle::make('is_active')->label($t('active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('qalam-forms::messages.name'))->searchable(),
                TextColumn::make('slug')->label(__('qalam-forms::messages.slug'))->fontFamily('mono'),
                TextColumn::make('submissions_count')->counts('submissions')->label(__('qalam-forms::messages.submissions')),
                IconColumn::make('is_active')->boolean()->label(__('qalam-forms::messages.active')),
                TextColumn::make('updated_at')->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SubmissionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForms::route('/'),
            'create' => CreateForm::route('/create'),
            'edit' => EditForm::route('/{record}/edit'),
        ];
    }
}
