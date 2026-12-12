<?php

namespace QalamChat\Filament;

use App\Core\Cache\PageCache;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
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
use QalamChat\Config;
use UnitEnum;

/** The chat settings, with the assistant name and greeting per language. */
class ChatSettingsPage extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-chat-settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 32;

    protected string $view = 'qalam-chat::settings';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-chat::messages.settings');
    }

    public function getTitle(): string
    {
        return __('qalam-chat::messages.settings');
    }

    public static function canAccess(): bool
    {
        // Same permission as the plugin settings page these fields came from (it holds the API key).
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    public function mount(): void
    {
        // The saved API key is never sent back to the browser.
        $this->form->fill(Config::get());
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-chat::messages.'.$key);
        $locales = Config::locales();
        $multi = count($locales) > 1;
        $site = qalam_setting('general.site_title', config('app.name'));
        $site = is_array($site) ? (string) reset($site) : (string) $site;
        // The built-in text in each field's own language, shown as the placeholder.
        $builtIn = fn (string $key, string $code) => __('qalam-chat::messages.'.$key, ['site' => $site], $code);

        $texts = fn (string $code) => [
            TextInput::make('bot_name_'.$code)->label($t('bot_name'))->placeholder($builtIn('assistant', $code))->maxLength(60)
                ->extraInputAttributes(['dir' => Config::dir($code)]),
            Textarea::make('greeting_'.$code)->label($t('greeting_field'))->placeholder($builtIn('greeting', $code))->rows(3)->maxLength(500)
                ->extraInputAttributes(['dir' => Config::dir($code)]),
        ];

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('appearance'))->columns(3)->schema([
                    Toggle::make('enabled')->label($t('enabled'))->columnSpanFull(),
                    Select::make('position')->label($t('position'))->options(['left' => $t('left'), 'right' => $t('right')])->native(false),
                    ColorPicker::make('color')->label($t('color')),
                ]),
                Section::make($t('texts'))
                    ->description($multi ? $t('locales_help') : null)
                    ->schema($multi
                        ? [Tabs::make('languages')->tabs(collect($locales)->map(fn (string $name, string $code) => Tab::make($name)->schema($texts($code)))->values()->all())]
                        : $texts((string) array_key_first($locales))),
                Section::make($t('answers'))->schema([
                    Toggle::make('ai')->label($t('ai'))->helperText($t('ai_help')),
                    \Filament\Forms\Components\Placeholder::make('api_key_note')->hiddenLabel()->content(fn () => \App\Core\Ai\Connection::configured() ? $t('api_key_core_saved') : $t('api_key_core_missing')),
                    TextInput::make('ai_daily_limit')->label($t('ai_daily_limit'))->helperText($t('ai_limit_help'))->numeric()->minValue(0)->maxValue(100000)->required(),
                    TextInput::make('ai_ip_daily_limit')->label($t('ai_ip_daily_limit'))->helperText($t('ai_limit_help'))->numeric()->minValue(0)->maxValue(10000)->required(),
                    TextInput::make('model')->label($t('model'))->placeholder(Config::DEFAULT_MODEL)->maxLength(100)->extraInputAttributes(['dir' => 'ltr']),
                    Textarea::make('instructions')->label($t('instructions'))->helperText($t('instructions_help'))->rows(4)->maxLength(5000),
                    TextInput::make('notify_email')->label($t('notify_email'))->email()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        // Config::save() merges into the stored settings, so texts of languages the form doesn't
        // show right now (e.g. a language that was switched off) are kept.
        Config::save($this->form->getState());
        app(PageCache::class)->flush();

        Notification::make()->title(__('qalam-chat::messages.saved'))->success()->send();
    }
}
