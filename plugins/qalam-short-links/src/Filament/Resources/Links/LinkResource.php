<?php

namespace QalamShortLinks\Filament\Resources\Links;

use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use QalamShortLinks\Filament\Resources\Links\Pages\ManageLinks;
use QalamShortLinks\Models\Link;
use QalamShortLinks\ShortLinks;
use UnitEnum;

class LinkResource extends Resource
{
    protected static ?string $model = Link::class;

    protected static ?string $slug = 'qalam-short-links';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-link';

    protected static ?int $navigationSort = 60;

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-short-links::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return self::t('links');
    }

    public static function getModelLabel(): string
    {
        return self::t('link');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('links');
    }

    public static function canViewAny(): bool
    {
        return ShortLinks::canManage();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $r = []) => self::t($key, $r);

        return $schema->columns(1)->components([
            TextInput::make('target_url')->label($t('target'))->required()->maxLength(2000)->extraInputAttributes(['dir' => 'ltr'])
                ->placeholder('https://')->helperText($t('target_help'))
                ->rule(fn () => function (string $attribute, $value, Closure $fail) use ($t) {
                    if (! ShortLinks::validTarget((string) $value)) {
                        $fail($t('bad_target'));
                    }
                }),
            TextInput::make('code')->label($t('code'))->maxLength(40)->prefix(url(ShortLinks::PREFIX).'/')->extraInputAttributes(['dir' => 'ltr'])
                ->helperText($t('code_help'))
                ->dehydrateStateUsing(fn ($state) => filled($state) ? ShortLinks::cleanCode((string) $state) : null)
                ->rule(fn (?Link $record) => function (string $attribute, $value, Closure $fail) use ($t, $record) {
                    if (blank($value)) {
                        return;
                    }

                    $code = ShortLinks::cleanCode((string) $value);

                    if ($code === '' || ! preg_match(ShortLinks::CODE_RULE, $code)) {
                        $fail($t('bad_code'));
                    } elseif (! ShortLinks::available($code, $record?->id)) {
                        $fail($t('code_taken'));
                    }
                }),
            TextInput::make('title')->label($t('title'))->maxLength(160)->helperText($t('title_help')),
            Toggle::make('is_active')->label($t('active'))->default(true),
            DateTimePicker::make('expires_at')->label($t('expires_at'))->native(false)->helperText($t('expires_help')),
            TextInput::make('notes')->label($t('notes'))->maxLength(500),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $r = []) => self::t($key, $r);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('redirect:id,hits,last_hit_at,is_active'))
            ->columns([
                TextColumn::make('code')->label($t('short_link'))->searchable(['code', 'title', 'target_url'])->weight('bold')
                    ->formatStateUsing(fn (Link $l) => $l->shortUrl())->copyable()->copyableState(fn (Link $l) => $l->shortUrl())->copyMessage($t('copied'))
                    ->description(fn (Link $l) => $l->title)->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('target_url')->label($t('target'))->limit(50)->tooltip(fn (Link $l) => $l->target_url)->extraAttributes(['dir' => 'ltr'])->url(fn (Link $l) => $l->target_url, true),
                TextColumn::make('clicks')->label($t('clicks'))->state(fn (Link $l) => $l->clicks())->numeric()
                    ->description(fn (Link $l) => $l->redirect?->last_hit_at ? $t('last_click', ['time' => $l->redirect->last_hit_at->diffForHumans()]) : null),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->state(fn (Link $l) => ! $l->is_active ? 'off' : ($l->isLive() ? 'live' : 'expired'))
                    ->formatStateUsing(fn ($state) => $t('status_'.$state))
                    ->color(fn ($state) => match ($state) { 'live' => 'success', 'expired' => 'warning', default => 'gray' }),
            ])
            ->filters([TernaryFilter::make('is_active')->label($t('active'))])
            ->recordActions([
                Action::make('qr')->label($t('qr'))->icon('heroicon-o-qr-code')->color('gray')->iconButton()
                    ->modalHeading(fn (Link $l) => $l->title ?: $l->shortUrl())->modalWidth('sm')
                    ->modalContent(fn (Link $l) => view('qalam-short-links::qr', ['link' => $l, 'svg' => ShortLinks::svg($l)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel($t('close'))
                    ->extraModalFooterActions(fn (Link $l) => array_values(array_filter([
                        Action::make('svg')->label($t('download_svg'))->icon('heroicon-o-arrow-down-tray')
                            ->action(fn () => response()->streamDownload(fn () => print(ShortLinks::svg($l)), ShortLinks::filename($l, 'svg'), ['Content-Type' => 'image/svg+xml'])),
                        function_exists('imagecreatetruecolor') ? Action::make('png')->label($t('download_png'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                            ->action(fn () => response()->streamDownload(fn () => print(ShortLinks::png($l)), ShortLinks::filename($l, 'png'), ['Content-Type' => 'image/png'])) : null,
                    ]))),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLinks::route('/')];
    }
}
