<?php

namespace QalamNotify\Filament;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use QalamNotify\Channels\Email;
use QalamNotify\Channels\Sms;
use QalamNotify\Channels\WhatsApp;
use QalamNotify\Config;
use UnitEnum;

class NotifyPage extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-notify';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?int $navigationSort = 73;

    protected string $view = 'qalam-notify::page';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-notify::messages.providers');
    }

    public function getTitle(): string
    {
        return __('qalam-notify::messages.providers');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $config = Config::get();

        foreach (Config::SECRETS as $secret) {
            $config[$secret] = '';
        }

        $this->form->fill($config);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-notify::messages.'.$key);
        $stored = Config::get();
        $secret = fn (string $name, string $label) => TextInput::make($name)->label($label)->password()->revealable()->maxLength(300)
            ->placeholder(filled($stored[$name]) ? $t('secret_kept') : null)->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'new-password']);
        $ltr = ['dir' => 'ltr'];

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('sms'))->columns(2)->schema([
                    Select::make('sms_provider')->label($t('provider'))->live()->native(false)->options([
                        'none' => $t('none'),
                        'unifonic' => 'Unifonic',
                        'taqnyat' => 'Taqnyat',
                        'msegat' => 'Msegat',
                        'twilio' => 'Twilio',
                    ]),
                    TextInput::make('sms_sender')->label($t('sender'))->helperText($t('sender_help'))->maxLength(15)->extraInputAttributes($ltr)
                        ->visible(fn (Get $get) => in_array($get('sms_provider'), ['unifonic', 'taqnyat', 'msegat'], true)),
                    $secret('unifonic_app_sid', $t('label_app_sid'))->visible(fn (Get $get) => $get('sms_provider') === 'unifonic'),
                    $secret('taqnyat_token', $t('label_bearer_token'))->visible(fn (Get $get) => $get('sms_provider') === 'taqnyat'),
                    TextInput::make('msegat_username')->label($t('username'))->maxLength(120)->extraInputAttributes($ltr)->visible(fn (Get $get) => $get('sms_provider') === 'msegat'),
                    $secret('msegat_api_key', $t('label_api_key'))->visible(fn (Get $get) => $get('sms_provider') === 'msegat'),
                    TextInput::make('twilio_sid')->label($t('label_account_sid'))->maxLength(64)->extraInputAttributes($ltr)->visible(fn (Get $get) => $get('sms_provider') === 'twilio'),
                    $secret('twilio_token', $t('label_auth_token'))->visible(fn (Get $get) => $get('sms_provider') === 'twilio'),
                    TextInput::make('twilio_from')->label($t('from_number'))->maxLength(40)->extraInputAttributes($ltr)->visible(fn (Get $get) => $get('sms_provider') === 'twilio'),
                ]),
                Section::make($t('whatsapp'))->description($t('whatsapp_help'))->columns(2)->schema([
                    TextInput::make('whatsapp_phone_id')->label($t('label_phone_number_id'))->maxLength(40)->extraInputAttributes($ltr)->rule('nullable')->rule('regex:/^\d*$/'),
                    $secret('whatsapp_token', $t('label_access_token')),
                ]),
                Section::make($t('admins'))->columns(3)->schema([
                    Textarea::make('admin_phones')->label($t('admin_phones'))->helperText($t('list_help'))->rows(2)->maxLength(1000)->extraInputAttributes($ltr),
                    Textarea::make('admin_emails')->label($t('admin_emails'))->helperText($t('list_help'))->rows(2)->maxLength(1000)->extraInputAttributes($ltr),
                    TextInput::make('country_code')->label($t('country_code'))->helperText($t('country_code_help'))->required()->maxLength(4)->rule('regex:/^\d{1,4}$/')->extraInputAttributes($ltr),
                    TextInput::make('customer_daily_limit')->label($t('customer_daily_limit'))->helperText($t('customer_daily_limit_help'))->numeric()->minValue(0)->maxValue(100)->required(),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        Config::save($this->form->getState());

        foreach (Config::SECRETS as $secret) {
            $this->data[$secret] = '';
        }

        Notification::make()->title(__('qalam-notify::messages.saved'))->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-notify::messages.'.$key);

        return [
            Action::make('test')
                ->label($t('send_test'))
                ->icon('heroicon-o-paper-airplane')
                ->schema([
                    Select::make('channel')->label($t('channel'))->required()->native(false)->default('sms')->live()->options([
                        'sms' => $t('channels.sms'),
                        'whatsapp' => $t('channels.whatsapp'),
                        'email' => $t('channels.email'),
                    ]),
                    TextInput::make('to')->label($t('send_to'))->required()->maxLength(160)->extraInputAttributes(['dir' => 'ltr'])
                        ->helperText(fn (Get $get) => $get('channel') === 'whatsapp' ? $t('whatsapp_test_help') : null),
                ])
                ->action(function (array $data) use ($t) {
                    abort_unless(static::canAccess(), 403);

                    $body = $t('test_body');

                    if ($data['channel'] === 'email') {
                        $to = filter_var($data['to'], FILTER_VALIDATE_EMAIL) ?: null;
                        $result = $to ? Email::send($to, $t('test_subject'), $body) : null;
                    } else {
                        $to = Config::phone($data['to']);
                        $result = $to ? ($data['channel'] === 'sms' ? Sms::send($to, $body) : WhatsApp::send($to, 'hello_world', 'en_US', [], $body)) : null;
                    }

                    if ($result === null) {
                        Notification::make()->title($t('invalid_recipient'))->danger()->send();
                    } elseif ($result->ok) {
                        Notification::make()->title($t('test_ok'))->success()->send();
                    } else {
                        Notification::make()->title($t('test_failed'))->body($result->error)->danger()->persistent()->send();
                    }
                }),
        ];
    }
}
