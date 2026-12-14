<?php

namespace QalamPush\Filament\Resources\Messages;

use App\Support\Locales;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamPush\Filament\Resources\Messages\Pages\CreateMessage;
use QalamPush\Filament\Resources\Messages\Pages\ListMessages;
use QalamPush\Models\Message;
use QalamPush\Models\Subscription;
use UnitEnum;

class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static ?string $slug = 'qalam-push';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?int $navigationSort = 46;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-push::messages.nav');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-push::messages.message');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-push::messages.nav');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function audience(?string $locale): int
    {
        return Subscription::query()->when($locale, fn ($q) => $q->where(fn ($q) => $q->where('locale', $locale)->orWhereNull('locale')))->count();
    }

    public static function audienceText(?string $locale): string
    {
        $count = self::audience($locale);

        return trans_choice('qalam-push::messages.audience', $count, ['count' => $count]);
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $r = []) => __('qalam-push::messages.'.$key, $r);
        $locales = collect(Locales::enabled())->mapWithKeys(fn ($code) => [$code => Locales::name($code)])->all();

        return $schema->components([
            Section::make()->columnSpanFull()->description(fn () => self::audienceText(null))->schema([
                TextInput::make('title')->label($t('title'))->required()->maxLength(115),
                Textarea::make('body')->label($t('body'))->rows(3)->maxLength(290),
                TextInput::make('url')->label($t('url'))->helperText($t('url_help'))->url()->maxLength(500)->default(fn () => url('/'))->extraInputAttributes(['dir' => 'ltr']),
                Select::make('locale')->label($t('language'))->options($locales)->placeholder($t('all_languages'))->visible(count($locales) > 1)
                    ->helperText(fn ($state) => self::audienceText($state ?: null))->live(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-push::messages.'.$key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('title'))->searchable()->weight('bold')->description(fn (Message $r) => $r->body)->wrap(),
                TextColumn::make('post_id')->label($t('source'))->badge()->formatStateUsing(fn ($state) => $state ? $t('source_post') : $t('source_manual'))->placeholder($t('source_manual')),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => $t('status_'.$state))
                    ->color(fn ($state) => $state === 'sent' ? 'success' : 'warning'),
                TextColumn::make('sent_count')->label($t('delivered'))->numeric(),
                TextColumn::make('failed_count')->label($t('failed'))->numeric()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label($t('date'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->sortable(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessages::route('/'),
            'create' => CreateMessage::route('/create'),
        ];
    }
}
