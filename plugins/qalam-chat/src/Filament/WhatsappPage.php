<?php

namespace QalamChat\Filament;

use App\Core\Cache\PageCache;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use QalamChat\WhatsappConfig as Config;
use UnitEnum;

class WhatsappPage extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-chat/whatsapp';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 20;

    protected string $view = 'qalam-chat::whatsapp-page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-chat::whatsapp.title');
    }

    public function getTitle(): string
    {
        return __('qalam-chat::whatsapp.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $config = Config::get();

        foreach (Config::DAYS as $day) {
            $config['hours'][$day] = array_replace(['open' => false, 'from' => '09:00', 'to' => '17:00'], (array) ($config['hours'][$day] ?? []));
        }

        $this->form->fill($config);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-chat::whatsapp.'.$key);
        $locales = Config::locales();
        $multi = count($locales) > 1;
        // "Agent name (English)" only when there is more than one language to fill in.
        $in = fn (string $key, string $name) => $multi ? $t($key).' ('.$name.')' : $t($key);
        // The built-in text in each field's own language, shown as the placeholder.
        $builtIn = fn (string $key, string $code) => __('qalam-chat::whatsapp.'.$key, [], $code);

        $texts = fn (string $code) => [
            TextInput::make('label_'.$code)->label($t('label'))->helperText($t('label_help'))->maxLength(40)
                ->extraInputAttributes(['dir' => $this->dirOf($code)]),
            Textarea::make('greeting_'.$code)->label($t('greeting'))->placeholder($builtIn('default_greeting', $code))->rows(2)->maxLength(200)
                ->extraInputAttributes(['dir' => $this->dirOf($code)]),
            Textarea::make('message_'.$code)->label($t('message'))->placeholder($builtIn('default_message', $code))->helperText($t('message_help'))->rows(2)->maxLength(500)
                ->extraInputAttributes(['dir' => $this->dirOf($code)]),
        ];

        $messages = $multi
            ? [Tabs::make('languages')->tabs(collect($locales)->map(fn (string $name, string $code) => Tab::make($name)->schema($texts($code)))->values()->all())]
            : $texts((string) array_key_first($locales));

        $agentTexts = collect($locales)->flatMap(fn (string $name, string $code) => [
            TextInput::make('name_'.$code)->label($in('agent_name', $name))->maxLength(60)->extraInputAttributes(['dir' => $this->dirOf($code)]),
            TextInput::make('role_'.$code)->label($in('agent_role', $name))->maxLength(60)->extraInputAttributes(['dir' => $this->dirOf($code)]),
        ])->values()->all();

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('appearance'))->columns(3)->schema([
                    Toggle::make('enabled')->label($t('enabled'))->columnSpanFull(),
                    Select::make('position')->label($t('position'))->options(['right' => $t('right'), 'left' => $t('left')])->native(false),
                    ColorPicker::make('color')->label($t('color')),
                    Grid::make(1)->schema([
                        Toggle::make('show_on_desktop')->label($t('desktop')),
                        Toggle::make('show_on_mobile')->label($t('mobile')),
                    ]),
                ]),
                Section::make($t('messages'))
                    ->description($multi ? $t('locales_help') : null)
                    ->schema($messages),
                Section::make($t('agents'))->schema([
                    Repeater::make('agents')
                        ->hiddenLabel()
                        ->columns(2)
                        ->reorderable()
                        ->addActionLabel($t('add_agent'))
                        ->itemLabel(fn (array $state) => Config::text($state, 'name'))
                        ->schema([
                            ...$agentTexts,
                            TextInput::make('phone')->label($t('agent_phone'))->helperText($t('phone_help'))->required()->maxLength(25)->extraInputAttributes(['dir' => 'ltr'])
                                ->rule('regex:/^[0-9+\s\-()]{8,25}$/'),
                            TextInput::make('photo')->label($t('agent_photo'))->url()->maxLength(500)->extraInputAttributes(['dir' => 'ltr']),
                            Toggle::make('active')->label($t('active'))->default(true),
                        ]),
                ]),
                Section::make($t('hours'))->schema([
                    Toggle::make('hours_enabled')->label($t('hours_enabled'))->helperText($t('hours_help'))->live(),
                    Select::make('offline')->label($t('offline'))->options(['note' => $t('offline_note_option'), 'hide' => $t('offline_hide')])->native(false)
                        ->visible(fn (Get $get) => (bool) $get('hours_enabled')),
                    Grid::make(1)->visible(fn (Get $get) => (bool) $get('hours_enabled'))->schema(
                        collect(Config::DAYS)->map(fn (string $day) => Grid::make(3)->schema([
                            Toggle::make("hours.{$day}.open")->label(__('qalam-chat::whatsapp.days.'.$day))->inline(false),
                            TimePicker::make("hours.{$day}.from")->label($t('from'))->seconds(false)->format('H:i'),
                            TimePicker::make("hours.{$day}.to")->label($t('to'))->seconds(false)->format('H:i'),
                        ]))->all(),
                    ),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        // Keep texts of languages the form doesn't show right now (e.g. a language that was switched off):
        // an agent keeps its other translations, matched by phone number.
        $stored = collect(Config::get()['agents'] ?? [])->filter(fn ($agent) => is_array($agent))->keyBy(fn ($a) => Config::phone((string) ($a['phone'] ?? '')));
        $state['agents'] = array_values(array_map(
            fn ($agent) => array_replace((array) $stored->get(Config::phone((string) ($agent['phone'] ?? '')), []), (array) $agent),
            (array) ($state['agents'] ?? []),
        ));
        Config::save($state);
        app(PageCache::class)->flush();

        Notification::make()->title(__('qalam-chat::whatsapp.saved'))->success()->send();
    }

    /** Text direction of a language, from config('qalam.locales'). */
    private function dirOf(string $code): string
    {
        return (string) (config('qalam.locales.'.$code.'.dir') ?? 'auto');
    }
}
