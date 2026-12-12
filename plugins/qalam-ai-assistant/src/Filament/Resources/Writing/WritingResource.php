<?php

namespace QalamAiAssistant\Filament\Resources\Writing;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamAiAssistant\Ai;
use QalamAiAssistant\Filament\Resources\Writing\Pages\ListWriting;
use QalamAiAssistant\Tools;
use Throwable;
use UnitEnum;

class WritingResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static ?string $slug = 'qalam-ai';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-ai-assistant::messages.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-ai-assistant::messages.title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('posts.create') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function editUrl(Post $post): string
    {
        return $post->type === Post::TYPE_PAGE ? PageResource::getUrl('edit', ['record' => $post]) : PostResource::getUrl('edit', ['record' => $post]);
    }

    public static function attempt(callable $callback, mixed $fallback = []): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            Notification::make()->title(__('qalam-ai-assistant::messages.failed'))->body($e->getMessage())->danger()->persistent()->send();

            throw new Halt;
        }
    }

    public static function locales(): array
    {
        return collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all();
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-ai-assistant::messages.'.$key);
        $user = fn () => auth()->user();

        return $table
            // Same reach as the core Posts and Pages screens: authors see only their own posts, and pages
            // only with pages.manage.
            ->modifyQueryUsing(function (Builder $query) use ($user) {
                $types = $user()->can('pages.manage') ? [Post::TYPE_POST, Post::TYPE_PAGE] : [Post::TYPE_POST];
                $query->whereIn('type', $types);

                if (! $user()->can('posts.edit_any')) {
                    $query->where(fn (Builder $q) => $q->where('type', '!=', Post::TYPE_POST)->orWhere('author_id', $user()->getKey()));
                }

                return $query;
            })
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('post'))->searchable()->weight('bold')->limit(60)
                    ->description(fn (Post $r) => Tools::language($r->locale).' · '.__('content.status.'.$r->status)),
                TextColumn::make('meta_description')->label($t('seo'))->placeholder($t('missing'))->limit(50)->color(fn ($state) => blank($state) ? 'danger' : null),
                TextColumn::make('excerpt')->label($t('excerpt'))->placeholder($t('missing'))->limit(40)->color(fn ($state) => blank($state) ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('locale')->label($t('language'))->options(self::locales()),
                SelectFilter::make('missing')->label($t('needs'))->options(['seo' => $t('seo'), 'excerpt' => $t('excerpt')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'seo' => $query->where(fn ($w) => $w->whereNull('meta_description')->orWhere('meta_description', '')),
                        'excerpt' => $query->where(fn ($w) => $w->whereNull('excerpt')->orWhere('excerpt', '')),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('seo')->label($t('seo'))->icon('heroicon-o-magnifying-glass')->color('gray')
                    ->visible(fn (Post $r) => $user()->can('update', $r))
                    ->modalHeading($t('seo'))->modalDescription($t('review_help'))
                    ->fillForm(fn (Post $r) => self::attempt(fn () => Tools::seo($r)))
                    ->schema([
                        TextInput::make('meta_title')->label($t('meta_title'))->maxLength(70)->required(),
                        Textarea::make('meta_description')->label($t('meta_description'))->rows(3)->maxLength(170)->required(),
                    ])
                    ->action(function (Post $r, array $data) use ($t) {
                        $r->update($data);
                        Notification::make()->title($t('saved'))->success()->send();
                    }),
                Action::make('excerpt')->label($t('excerpt'))->icon('heroicon-o-bars-3-bottom-right')->color('gray')
                    ->visible(fn (Post $r) => $user()->can('update', $r))
                    ->modalDescription($t('review_help'))
                    ->fillForm(fn (Post $r) => ['excerpt' => self::attempt(fn () => Tools::excerpt($r))])
                    ->schema([Textarea::make('excerpt')->label($t('excerpt'))->rows(3)->maxLength(300)->required()])
                    ->action(function (Post $r, array $data) use ($t) {
                        $r->update(['excerpt' => $data['excerpt']]);
                        Notification::make()->title($t('saved'))->success()->send();
                    }),
                Action::make('proofread')->label($t('proofread'))->icon('heroicon-o-check-badge')->color('gray')
                    ->visible(fn (Post $r) => $user()->can('update', $r) && filled($r->content_html) && Tools::rewritable($r))
                    ->modalWidth('5xl')->modalDescription($t('proofread_help'))
                    ->fillForm(fn (Post $r) => ['html' => self::attempt(fn () => Tools::proofread($r))])
                    ->schema([RichEditor::make('html')->label($t('corrected'))->required()])
                    ->action(function (Post $r, array $data) use ($t) {
                        $r->update(['content' => Tools::document((string) $data['html'])]);
                        Notification::make()->title($t('saved'))->body($t('revision_note'))->success()->send();
                    }),
                Action::make('translate')->label($t('translate'))->icon('heroicon-o-language')->color('gray')
                    // Translating copies the whole post into a draft the user owns: only for posts they may edit.
                    ->visible(fn (Post $r) => $user()->can('create', Post::class) && $user()->can('update', $r) && count(self::locales()) > 1 && Tools::rewritable($r))
                    ->authorize(fn (Post $r) => $user()->can('create', Post::class) && $user()->can('update', $r) && Tools::rewritable($r))
                    ->schema(fn (Post $r) => [Select::make('locale')->label($t('into'))->options(collect(self::locales())->except($r->locale)->all())->default(collect(self::locales())->except($r->locale)->keys()->first())->required()->native(false)])
                    ->action(function (Post $r, array $data, Action $action) use ($t) {
                        $copy = self::attempt(fn () => Tools::translate($r, $data['locale'], auth()->id()));
                        Notification::make()->title($t('translated'))->success()->send();
                        $action->redirect(self::editUrl($copy));
                    }),
                Action::make('edit')->label($t('edit'))->icon('heroicon-o-pencil-square')->color('gray')->iconButton()->url(fn (Post $r) => self::editUrl($r)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWriting::route('/')];
    }
}
