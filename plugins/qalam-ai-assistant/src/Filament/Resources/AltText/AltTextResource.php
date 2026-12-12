<?php

namespace QalamAiAssistant\Filament\Resources\AltText;

use App\Models\Media;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamAiAssistant\Filament\Resources\AltText\Pages\ListAltText;
use QalamAiAssistant\Filament\Resources\Writing\WritingResource;
use QalamAiAssistant\Tools;
use Throwable;
use UnitEnum;

class AltTextResource extends Resource
{
    protected static ?string $model = Media::class;

    protected static ?string $slug = 'qalam-ai/alt-text';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static ?int $navigationSort = 22;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-ai-assistant::messages.alt_title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-ai-assistant::messages.alt_title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('media.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function missing(Media $media, string $locale): bool
    {
        return blank(($media->alt ?? [])[$locale] ?? null);
    }

    public static function generate(Media $media, string $locale): string
    {
        $alt = Tools::altText($media, $locale);
        $media->update(['alt' => array_merge((array) $media->alt, [$locale => $alt])]);

        return $alt;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $r = []) => __('qalam-ai-assistant::messages.'.$key, $r);
        $locale = fn () => app()->getLocale();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('mime', 'like', 'image/%'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('path')->label('')->disk('uploads')->height(48),
                TextColumn::make('original_name')->label($t('file'))->searchable()->limit(40),
                TextColumn::make('alt')->label($t('alt'))->state(fn (Media $r) => $r->altText($locale()))->placeholder($t('missing'))->wrap()->color(fn (Media $r) => self::missing($r, $locale()) ? 'danger' : null),
            ])
            ->filters([
                TernaryFilter::make('without_alt')->label($t('without_alt'))->default(true)
                    ->queries(true: fn (Builder $query) => $query->where(fn ($w) => $w->whereNull('alt')
                        ->orWhere('alt', 'not like', '%"'.app()->getLocale().'"%')
                        ->orWhere('alt', 'like', '%"'.app()->getLocale().'":""%')
                        ->orWhere('alt', 'like', '%"'.app()->getLocale().'": ""%')
                        ->orWhere('alt', 'like', '%"'.app()->getLocale().'":null%')
                        ->orWhere('alt', 'like', '%"'.app()->getLocale().'": null%')), false: fn (Builder $query) => $query, blank: fn (Builder $query) => $query),
            ])
            ->recordActions([
                Action::make('generate')->label($t('generate'))->icon('heroicon-o-sparkles')->color('gray')
                    ->fillForm(fn (Media $r) => ['alt' => WritingResource::attempt(fn () => Tools::altText($r, $locale()))])
                    ->schema([TextInput::make('alt')->label($t('alt'))->maxLength(160)->required()])
                    ->action(fn (Media $r, array $data) => $r->update(['alt' => array_merge((array) $r->alt, [$locale() => $data['alt']])])),
            ])
            ->toolbarActions([
                BulkAction::make('bulk')->label($t('generate_selected'))->icon('heroicon-o-sparkles')
                    ->requiresConfirmation()->modalDescription($t('bulk_help'))
                    ->action(function (Collection $records) use ($t, $locale) {
                        $ids = $records->take(25)->modelKeys();
                        $lang = $locale();

                        \Illuminate\Support\defer(function () use ($ids, $lang) {
                            ignore_user_abort(true);
                            @set_time_limit(0);

                            foreach (Media::query()->whereKey($ids)->get() as $media) {
                                try {
                                    self::generate($media, $lang);
                                } catch (Throwable $e) {
                                    report($e);
                                }
                            }
                        });

                        Notification::make()->title($t('bulk_started', ['count' => count($ids)]))->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAltText::route('/')];
    }
}
