<?php

namespace QalamNotify\Filament\Resources\Automations;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use QalamNotify\Config;
use QalamNotify\Filament\Resources\Automations\Pages\CreateAutomation;
use QalamNotify\Filament\Resources\Automations\Pages\EditAutomation;
use QalamNotify\Filament\Resources\Automations\Pages\ListAutomations;
use QalamNotify\Models\Automation;
use QalamNotify\Sender;
use QalamNotify\Triggers;
use UnitEnum;

class AutomationResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Automation::class;

    protected static ?string $slug = 'qalam-notify/automations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?int $navigationSort = 74;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-notify::messages.automations');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-notify::messages.automation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-notify::messages.automations');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function channels(): array
    {
        return collect(['sms', 'whatsapp', 'email'])->mapWithKeys(fn ($c) => [$c => __('qalam-notify::messages.channels.'.$c)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-notify::messages.'.$key);
        $ltr = ['dir' => 'ltr'];

        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(160),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                Select::make('trigger')->label($t('trigger'))->options(Triggers::options())->required()->native(false)->live(),
                Select::make('form_slug')->label($t('form'))->placeholder($t('any_form'))->native(false)
                    ->options(fn () => DbSchema::hasTable('qalam_forms_forms') ? DB::table('qalam_forms_forms')->orderBy('name')->pluck('name', 'slug')->all() : [])
                    ->visible(fn (Get $get) => $get('trigger') === 'form_submitted'),
            ]),
            Section::make($t('delivery'))->columns(2)->schema([
                Radio::make('channel')->label($t('channel'))->options(static::channels())->required()->default('sms')->inline()->live(),
                Radio::make('recipient')->label($t('recipient'))->required()->default('customer')->inline()->live()
                    ->helperText(fn (Get $get) => $get('recipient') === 'customer' ? $t('customer_warning') : null)
                    ->options(fn (Get $get) => collect(['customer', 'admin', 'custom'])
                        ->reject(fn ($r) => $r === 'customer' && in_array($get('trigger'), Triggers::CUSTOMERLESS, true))
                        ->mapWithKeys(fn ($r) => [$r => $t('recipients.'.$r)])->all()),
                Textarea::make('custom_to')->label($t('custom_to'))->helperText($t('list_help'))->rows(2)->maxLength(300)->extraInputAttributes($ltr)->columnSpanFull()
                    ->visible(fn (Get $get) => $get('recipient') === 'custom')->required(fn (Get $get) => $get('recipient') === 'custom'),
            ]),
            Section::make($t('content'))->columns(2)->schema([
                TextInput::make('subject')->label($t('subject'))->maxLength(200)->columnSpanFull()->visible(fn (Get $get) => $get('channel') === 'email'),
                TextInput::make('template')->label($t('template'))->helperText($t('template_help'))->maxLength(120)->extraInputAttributes($ltr)->rule('nullable')->rule('regex:/^[a-z0-9_]*$/')
                    ->visible(fn (Get $get) => $get('channel') === 'whatsapp')->live(onBlur: true),
                TextInput::make('template_language')->label($t('template_language'))->placeholder('ar')->maxLength(12)->extraInputAttributes($ltr)
                    ->visible(fn (Get $get) => $get('channel') === 'whatsapp' && filled($get('template'))),
                TextInput::make('template_params')->label($t('template_params'))->helperText($t('template_params_help'))->maxLength(500)->extraInputAttributes($ltr)->columnSpanFull()
                    ->visible(fn (Get $get) => $get('channel') === 'whatsapp' && filled($get('template'))),
                Textarea::make('message')->label($t('message'))->rows(5)->maxLength(2000)->columnSpanFull()
                    ->helperText(fn (Get $get) => $t('placeholders').': '.Triggers::placeholders((string) $get('trigger')))
                    ->required(fn (Get $get) => $get('channel') !== 'whatsapp' || blank($get('template')))
                    ->visible(fn (Get $get) => $get('channel') !== 'whatsapp' || blank($get('template'))),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-notify::messages.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable(),
                TextColumn::make('trigger')->label($t('trigger'))->badge()->formatStateUsing(fn (string $state) => Triggers::options()[$state] ?? $state),
                TextColumn::make('channel')->label($t('channel'))->badge()->formatStateUsing(fn (string $state) => static::channels()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) { 'whatsapp' => 'success', 'email' => 'info', default => 'warning' }),
                TextColumn::make('recipient')->label($t('recipient'))->formatStateUsing(fn (string $state) => $t('recipients.'.$state)),
                TextColumn::make('sent')->label($t('sent'))->numeric()->sortable(),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([
                Action::make('test')
                    ->label($t('send_test'))
                    ->icon('heroicon-o-paper-airplane')
                    ->iconButton()
                    ->schema([TextInput::make('to')->label($t('send_to'))->required()->maxLength(160)->extraInputAttributes(['dir' => 'ltr'])])
                    ->action(function (Automation $record, array $data) use ($t) {
                        abort_unless(static::canViewAny(), 403);

                        $to = $record->channel === 'email' ? (filter_var($data['to'], FILTER_VALIDATE_EMAIL) ?: null) : Config::phone($data['to']);

                        if (! $to) {
                            Notification::make()->title($t('invalid_recipient'))->danger()->send();

                            return;
                        }

                        $vars = collect(Triggers::ALL[$record->trigger] ?? [])->mapWithKeys(fn ($p) => [$p => $t('sample.'.$p)])->all();
                        $test = $record->replicate();
                        $test->id = $record->id;
                        $test->recipient = 'custom';
                        $test->custom_to = $to;
                        $sent = Sender::run($test, ['vars' => $vars]);

                        $sent > 0
                            ? Notification::make()->title($t('test_ok'))->success()->send()
                            : Notification::make()->title($t('test_failed'))->body((string) \QalamNotify\Models\LogEntry::query()->where('automation_id', $record->id)->latest('id')->value('error'))->danger()->persistent()->send();
                    }),
                ReplicateAction::make()->iconButton()->excludeAttributes(['sent']),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAutomations::route('/'),
            'create' => CreateAutomation::route('/create'),
            'edit' => EditAutomation::route('/{record}/edit'),
        ];
    }
}
