<?php

namespace QalamSections\Templates;

use App\Filament\Concerns\InAdminHub;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Post;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Cache;
use QalamSections\Visual\VisualEditor;
use UnitEnum;

class Gallery extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-sections/templates';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?int $navigationSort = 33;

    protected string $view = 'qalam-sections::templates.gallery';

    protected Width|string|null $maxContentWidth = Width::Full;

    public const REPEAT_SECONDS = 10;

    public string $locale = '';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-sections::templates.title');
    }

    public function getTitle(): string
    {
        return __('qalam-sections::templates.title');
    }

    public function getSubheading(): ?string
    {
        return __('qalam-sections::templates.intro');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->locale = Library::contentLocale();
    }

    public function updatedLocale(): void
    {
        $this->locale = Library::contentLocale($this->locale);
    }

    public function createPage(string $key): void
    {
        $user = auth()->user();

        abort_unless(static::canAccess() && PageResource::canCreate() && ($user?->can('create', Post::class) ?? false), 403);
        abort_unless(Library::has($key), 404);

        $locale = Library::contentLocale($this->locale);
        $guard = 'qalam-sections.templates.created.'.hash('sha256', $user->getAuthIdentifier().'|'.$key.'|'.$locale);
        $recent = Post::query()->whereKey((int) Cache::get($guard))->where('type', Post::TYPE_PAGE)->where('status', Post::DRAFT)->where('author_id', $user->getAuthIdentifier())->first();

        if ($recent !== null) {
            $this->redirect($this->openUrl($recent));

            return;
        }

        $post = Post::query()->create([
            'type' => Post::TYPE_PAGE,
            'locale' => $locale,
            'title' => Library::name($key, $locale),
            'content' => Library::content($key, $locale),
            'status' => Post::DRAFT,
            'author_id' => $user->getAuthIdentifier(),
        ]);

        Cache::put($guard, $post->getKey(), now()->addSeconds(self::REPEAT_SECONDS));

        Notification::make()->title(__('qalam-sections::templates.created'))->success()->send();

        $this->redirect($this->openUrl($post));
    }

    private function openUrl(Post $post): string
    {
        return VisualEditor::canAccess() && auth()->user()->can('update', $post) ? VisualEditor::urlFor($post) : PageResource::getUrl('edit', ['record' => $post]);
    }

    protected function getViewData(): array
    {
        $ui = app()->getLocale();
        $locale = Library::contentLocale($this->locale);
        $cards = [];

        foreach (Library::TEMPLATES as $key => $category) {
            $cards[] = [
                'key' => $key,
                'category' => $category,
                'categoryLabel' => Library::categoryLabel($category, $ui),
                'name' => Library::name($key, $ui),
                'description' => Library::description($key, $ui),
                'preview' => route('qalam-sections.templates.preview', ['key' => $key, 'locale' => $locale], false),
            ];
        }

        return [
            'cards' => $cards,
            'categories' => collect(Library::CATEGORIES)->mapWithKeys(fn (string $category) => [$category => Library::categoryLabel($category, $ui)])->all(),
            'locales' => collect((array) config('qalam.locales'))->map(fn (array $language, string $code) => $language['name'] ?? $code)->all(),
            'current' => $locale,
            'note' => Library::fallbackNote($locale),
            'canCreate' => PageResource::canCreate(),
        ];
    }
}
