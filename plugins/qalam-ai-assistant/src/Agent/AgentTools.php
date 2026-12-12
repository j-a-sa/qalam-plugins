<?php

namespace QalamAiAssistant\Agent;

use App\Core\Settings\SiteIdentity;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use QalamAiAssistant\Ai;
use QalamAiAssistant\Tools;

/**
 * The tools the agent may call. Read tools run at once; write tools only after the admin approves
 * them, and write() validates the input and checks the acting user's rights again when it runs. Nothing
 * here publishes or deletes content, or touches users, plugins, secrets or anything else outside
 * SettingsTools::ALLOWED, the active theme's declared values and menu items. Each user is offered only
 * the tools their permissions cover, and none of them runs on the public demo.
 */
final class AgentTools
{
    public const READ = ['search_posts', 'get_post', 'list_categories', 'site_info', 'list_settings', 'list_menus'];

    public const WRITE = ['create_draft', 'update_post_seo', 'update_post_excerpt', 'add_categories', 'update_settings', 'update_theme', 'update_menu', 'propose_site_plan'];

    /** Changes only a site build offers (with its build), never the model. */
    public const BUILD_ONLY = ['update_site_parts'];

    private const NEEDS = [
        'list_settings' => ['settings.manage', 'themes.manage'],
        'list_menus' => ['menus.manage'],
        'update_settings' => ['settings.manage'],
        'update_theme' => ['themes.manage'],
        'update_menu' => ['menus.manage'],
        'propose_site_plan' => ['pages.manage'],
    ];

    public function __construct(private readonly User $user) {}

    public static function isWrite(string $name): bool
    {
        return in_array($name, self::WRITE, true) || in_array($name, self::BUILD_ONLY, true);
    }

    /** Off on the public demo, where it would spend the site's API key and change a shared site. */
    public static function guardDemo(): void
    {
        if (config('qalam.demo.enabled')) {
            throw new ToolError('The assistant is switched off on the demo site.');
        }
    }

    /** The tools offered to this user: the content tools, plus each settings, theme, menu and site tool their permissions cover. */
    public function definitions(): array
    {
        $id = ['type' => 'integer', 'description' => 'Post or page ID from search_posts.'];
        $categories = ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Category IDs from list_categories.'];
        $locales = array_keys((array) config('qalam.locales'));
        $object = fn (string $description) => ['type' => 'object', 'description' => $description, 'additionalProperties' => true];

        $tools = [
            ['name' => 'search_posts', 'description' => 'Search the posts and pages the admin may edit, newest first. Returns id, title, type, status, locale, url and last update.', 'input_schema' => ['type' => 'object', 'properties' => [
                'query' => ['type' => 'string', 'description' => 'Words to find in the title or text. Leave empty to list recent items.'],
                'type' => ['type' => 'string', 'enum' => [Post::TYPE_POST, Post::TYPE_PAGE]],
                'status' => ['type' => 'string', 'enum' => Post::STATUSES],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
            ]]],
            ['name' => 'get_post', 'description' => 'Read one post or page: title, excerpt, plain-text content (first 8000 characters), search title and description, and categories.', 'input_schema' => ['type' => 'object', 'properties' => ['id' => $id], 'required' => ['id']]],
            ['name' => 'list_categories', 'description' => 'List the site categories with their IDs.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass]],
            ['name' => 'site_info', 'description' => 'Site name, languages, the content types the admin may work on, the active plugins and what a site build can make.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass]],
            ['name' => 'list_settings', 'description' => 'List the site settings the assistant may see, with their current values and the values each one accepts; the active theme\'s colours, fonts and options; and the saved sections that can be a header or footer. Call this before update_settings, update_theme or propose_site_plan.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass]],
            ['name' => 'list_menus', 'description' => 'List the menus at the site\'s menu locations with their top-level items and item IDs.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass]],
            ['name' => 'create_draft', 'description' => 'Create a new draft post or page (never published). Needs the admin\'s approval before it runs.', 'input_schema' => ['type' => 'object', 'properties' => [
                'type' => ['type' => 'string', 'enum' => [Post::TYPE_POST, Post::TYPE_PAGE]],
                'title' => ['type' => 'string'],
                'content' => ['type' => 'string', 'description' => 'The body as Markdown or simple HTML (headings, paragraphs, lists, links, bold, italic, quotes, tables).'],
                'excerpt' => ['type' => 'string', 'description' => 'One or two sentences, max 300 characters.'],
                'locale' => ['type' => 'string', 'enum' => $locales, 'description' => 'Language of the content. Defaults to the site language.'],
                'category_ids' => $categories,
            ], 'required' => ['type', 'title', 'content']]],
            ['name' => 'update_post_seo', 'description' => 'Change the search title (max 60 characters recommended) and/or search description (120-155 characters) of a post or page. Needs the admin\'s approval.', 'input_schema' => ['type' => 'object', 'properties' => [
                'id' => $id,
                'seo_title' => ['type' => 'string'],
                'seo_description' => ['type' => 'string'],
            ], 'required' => ['id']]],
            ['name' => 'update_post_excerpt', 'description' => 'Replace the excerpt of a post or page (max 300 characters). Needs the admin\'s approval.', 'input_schema' => ['type' => 'object', 'properties' => [
                'id' => $id,
                'excerpt' => ['type' => 'string'],
            ], 'required' => ['id', 'excerpt']]],
            ['name' => 'add_categories', 'description' => 'Add categories to a post; existing categories stay. Needs the admin\'s approval.', 'input_schema' => ['type' => 'object', 'properties' => [
                'id' => $id,
                'category_ids' => $categories,
            ], 'required' => ['id', 'category_ids']]],
            ['name' => 'update_settings', 'description' => 'Propose new values for site settings. Only these keys exist for you: '.implode(', ', SettingsTools::ALLOWED).'. Any other key is refused. The admin sees before and after and must approve.', 'input_schema' => ['type' => 'object', 'properties' => [
                'changes' => $object('Setting key => new value, with keys and accepted values from list_settings.'),
            ], 'required' => ['changes']]],
            ['name' => 'update_theme', 'description' => 'Propose new colours, fonts or options for the active theme, using only the names list_settings shows for it. The admin sees before and after and must approve.', 'input_schema' => ['type' => 'object', 'properties' => [
                'colors' => $object('Colour name => hex value such as #0f766e.'),
                'fonts' => $object('Font name => one of the allowed fonts.'),
                'options' => $object('Option name => true, false or one of its choices.'),
            ]]],
            ['name' => 'update_menu', 'description' => 'Propose changes to the top-level items of the menu at one menu location: add, rename, move or remove. The admin sees the menu before and after and must approve.', 'input_schema' => ['type' => 'object', 'properties' => [
                'location' => ['type' => 'string', 'enum' => \App\Models\Menu::LOCATIONS],
                'locale' => ['type' => 'string', 'enum' => $locales, 'description' => 'Language of the menu. Defaults to the site language.'],
                'operations' => ['type' => 'array', 'maxItems' => MenuTools::MAX_OPERATIONS, 'items' => ['type' => 'object', 'properties' => [
                    'action' => ['type' => 'string', 'enum' => ['add', 'rename', 'move', 'remove']],
                    'item_id' => ['type' => 'integer', 'description' => 'For rename, move and remove: the item ID from list_menus.'],
                    'type' => ['type' => 'string', 'enum' => \App\Models\MenuItem::TYPES, 'description' => 'For add. custom needs label and url; the others need target_id.'],
                    'target_id' => ['type' => 'integer', 'description' => 'For add: the post, page, category or tag ID.'],
                    'label' => ['type' => 'string', 'description' => 'For add and rename. Optional for add when the item points at content.'],
                    'url' => ['type' => 'string', 'description' => 'For a custom link: starts with https://, http://, /, #, mailto: or tel:.'],
                    'position' => ['type' => 'integer', 'minimum' => 1, 'description' => 'For add and move: 1 is first. Left out: last.'],
                    'open_new_tab' => ['type' => 'boolean'],
                ], 'required' => ['action']]],
            ], 'required' => ['location', 'operations']]],
            ['name' => 'propose_site_plan', 'description' => 'Propose the plan for building a whole site for the administrator\'s business: at most '.SiteBuilder::MAX_PAGES.' pages. Nothing is created by this call. If the admin approves, the dashboard writes each page as a draft and then offers the title, menu, home page and colours as separate changes to approve. Use only what the administrator told you about the business.', 'input_schema' => ['type' => 'object', 'properties' => [
                'business' => ['type' => 'string', 'description' => 'What the administrator said about the business: what it does, city, services, tone, and any real contact details they gave. No invented facts. The page writer sees only this.'],
                'site_title' => ['type' => 'string', 'description' => 'Max 120 characters. Leave out to keep the current one.'],
                'tagline' => ['type' => 'string', 'description' => 'Max 255 characters.'],
                'pages' => ['type' => 'array', 'maxItems' => SiteBuilder::MAX_PAGES, 'items' => ['type' => 'object', 'properties' => [
                    'key' => ['type' => 'string', 'description' => 'Short Latin name used for the page address, such as home, about, services, contact.'],
                    'title' => $object('Language code => page title. The site\'s default language is required.'),
                    'purpose' => ['type' => 'string', 'description' => 'What this page should say, in one or two sentences.'],
                    'sections' => ['type' => 'array', 'maxItems' => Sections::MAX, 'items' => ['type' => 'string', 'enum' => Sections::TYPES]],
                ], 'required' => ['key', 'title', 'sections']]],
                'menu' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Page keys for the main menu, in order. Left out: every page.'],
                'home' => ['type' => 'string', 'description' => 'Key of the page to propose as the home page. Left out: the home page keeps showing the latest posts.'],
                'colors' => $object('Optional theme colour name => hex value, with names from list_settings.'),
                'header' => ['type' => 'integer', 'description' => 'Optional: id of a saved section from list_settings to use as the site header. Left out: the theme\'s own header.'],
                'footer' => ['type' => 'integer', 'description' => 'Optional: id of a saved section to use as the site footer. Left out: the theme\'s own footer.'],
            ], 'required' => ['business', 'pages']]],
        ];

        return array_values(array_filter($tools, fn (array $tool) => $this->offers($tool['name'])));
    }

    public function offers(string $name): bool
    {
        $needs = self::NEEDS[$name] ?? null;

        return $needs === null || collect($needs)->contains(fn (string $permission) => $this->user->can($permission));
    }

    public function read(string $name, array $input): array
    {
        self::guardDemo();

        return match ($name) {
            'search_posts' => $this->search($input),
            'get_post' => $this->post($input),
            'list_categories' => ['categories' => Category::query()->orderBy('name')->limit(300)->get(['id', 'name', 'slug', 'locale', 'parent_id'])->toArray()],
            'site_info' => $this->site(),
            'list_settings' => (new SettingsTools($this->user))->list(),
            'list_menus' => (new MenuTools($this->user))->list(),
            default => throw new ToolError("Unknown tool: {$name}."),
        };
    }

    /** What the write would change, for the approval card: ['target' => ?string, 'changes' => [[field, before, after]]]. */
    public function preview(string $name, array $input, ?SiteBuild $build = null): array
    {
        self::guardDemo();

        return $this->plan($name, $input, $build, null)['preview'];
    }

    /**
     * Runs an approved write and records it in the activity log. $proposal names the model's tool call,
     * so that a site plan approved twice starts one build.
     *
     * @return array{result: array, undo?: array, subject?: string, build?: int}
     */
    public function write(string $name, array $input, ?SiteBuild $build = null, ?string $proposal = null): array
    {
        self::guardDemo();

        $plan = $this->plan($name, $input, $build, $proposal);
        $done = ($plan['run'])();
        $subject = $done['subject'] ?? $plan['subject'] ?? (isset($done['result']['id']) ? 'post:'.$done['result']['id'] : null);

        ActivityLog::record('ai_agent.'.$name, $subject, array_filter(['tool' => $name, 'changes' => $plan['preview']['changes'], 'build' => $build?->id ?? $done['build'] ?? null]), $this->user);

        return $done;
    }

    private function plan(string $name, array $input, ?SiteBuild $build, ?string $proposal): array
    {
        return match (true) {
            $name === 'create_draft' => self::wrap($this->planDraft($input)),
            $name === 'update_post_seo' => self::wrap($this->planSeo($input)),
            $name === 'update_post_excerpt' => self::wrap($this->planExcerpt($input)),
            $name === 'add_categories' => self::wrap($this->planCategories($input)),
            $name === 'update_settings' => (new SettingsTools($this->user))->planSettings($input, $build?->postIds() ?? []),
            $name === 'update_theme' => (new SettingsTools($this->user))->planTheme($input),
            $name === 'update_menu' => (new MenuTools($this->user))->plan($input),
            $name === 'propose_site_plan' => (new SiteBuilder($this->user))->planStart($input, $proposal),
            $name === 'update_site_parts' && $build !== null => (new SettingsTools($this->user))->planSiteParts($input),
            default => throw new ToolError("Unknown tool: {$name}."),
        };
    }

    /** The content tools return the changed post; every plan's run() answers ['result' => …]. */
    private static function wrap(array $plan): array
    {
        $run = $plan['run'];
        $plan['run'] = fn () => ['result' => $run()];

        return $plan;
    }

    private function planDraft(array $input): array
    {
        $type = ($input['type'] ?? Post::TYPE_POST) === Post::TYPE_PAGE ? Post::TYPE_PAGE : Post::TYPE_POST;

        if (! $this->user->can($type === Post::TYPE_PAGE ? 'pages.manage' : 'posts.create')) {
            throw new ToolError("You may not create content of type {$type}.");
        }

        $title = Str::limit(trim($this->string($input, 'title')), 250, '');
        $html = self::html($this->string($input, 'content'));

        if ($title === '' || $html === '') {
            throw new ToolError('A title and content are required.');
        }

        $locale = $this->string($input, 'locale');
        $locale = array_key_exists($locale, (array) config('qalam.locales')) ? $locale : (string) config('app.locale');
        $excerpt = Str::limit(trim($this->string($input, 'excerpt')), 300, '') ?: null;
        $categories = $this->categories($input['category_ids'] ?? []);
        $text = qalam_plain_text($html);
        preg_match_all('/<a href="([^"]*)">(.*?)<\/a>/su', $html, $anchors, PREG_SET_ORDER);
        $links = implode("\n", array_map(fn (array $a) => qalam_plain_text($a[2]).' → '.html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), array_slice($anchors, 0, 50)));

        return [
            'preview' => ['target' => null, 'changes' => [
                ['field' => 'type', 'before' => null, 'after' => $type],
                ['field' => 'locale', 'before' => null, 'after' => $locale],
                ['field' => 'status', 'before' => null, 'after' => Post::DRAFT],
                ['field' => 'title', 'before' => null, 'after' => $title],
                ['field' => 'excerpt', 'before' => null, 'after' => $excerpt],
                ['field' => 'categories', 'before' => null, 'after' => $categories->pluck('name')->implode('، ') ?: null],
                ['field' => 'content', 'before' => null, 'after' => $text],
                ['field' => 'links', 'before' => null, 'after' => $links !== '' ? $links : null],
            ]],
            'run' => function () use ($type, $locale, $title, $excerpt, $html, $categories) {
                $post = Post::query()->create([
                    'type' => $type,
                    'locale' => $locale,
                    'title' => $title,
                    'excerpt' => $excerpt,
                    'content' => Tools::document($html),
                    'status' => Post::DRAFT,
                    'author_id' => $this->user->getKey(),
                ]);

                if ($categories->isNotEmpty()) {
                    $post->categories()->sync($categories->modelKeys());
                }

                return $this->summary($post->refresh());
            },
        ];
    }

    private function planSeo(array $input): array
    {
        $post = $this->editable($input['id'] ?? null);
        $changes = [];

        foreach (['seo_title' => ['meta_title', 70], 'seo_description' => ['meta_description', 170]] as $key => [$column, $limit]) {
            if (array_key_exists($key, $input)) {
                $changes[$column] = ['field' => $key, 'before' => $post->{$column}, 'after' => Str::limit(trim($this->string($input, $key)), $limit, '') ?: null];
            }
        }

        if ($changes === []) {
            throw new ToolError('Give seo_title, seo_description or both.');
        }

        return [
            'preview' => ['target' => $post->title, 'changes' => array_values($changes)],
            'run' => function () use ($post, $changes) {
                $post->update(array_map(fn (array $change) => $change['after'], $changes));

                return $this->summary($post);
            },
        ];
    }

    private function planExcerpt(array $input): array
    {
        $post = $this->editable($input['id'] ?? null);
        $excerpt = Str::limit(trim($this->string($input, 'excerpt')), 300, '');

        if ($excerpt === '') {
            throw new ToolError('The excerpt is empty.');
        }

        return [
            'preview' => ['target' => $post->title, 'changes' => [['field' => 'excerpt', 'before' => $post->excerpt, 'after' => $excerpt]]],
            'run' => function () use ($post, $excerpt) {
                $post->update(['excerpt' => $excerpt]);

                return $this->summary($post);
            },
        ];
    }

    private function planCategories(array $input): array
    {
        $post = $this->editable($input['id'] ?? null);
        $categories = $this->categories($input['category_ids'] ?? []);

        if ($categories->isEmpty()) {
            throw new ToolError('Give at least one category ID.');
        }

        $current = $post->categories()->orderBy('name')->get(['categories.id', 'categories.name']);

        return [
            'preview' => ['target' => $post->title, 'changes' => [[
                'field' => 'categories',
                'before' => $current->pluck('name')->implode('، ') ?: null,
                'after' => $current->concat($categories)->unique('id')->pluck('name')->implode('، '),
            ]]],
            'run' => function () use ($post, $categories) {
                $post->categories()->syncWithoutDetaching($categories->modelKeys());

                return $this->summary($post) + ['categories' => $post->categories()->pluck('categories.name')->all()];
            },
        ];
    }

    private function search(array $input): array
    {
        $query = $this->scope();
        $type = $input['type'] ?? null;
        $status = $input['status'] ?? null;
        $words = trim($this->string($input, 'query'));

        if (in_array($type, [Post::TYPE_POST, Post::TYPE_PAGE], true)) {
            $query->where('type', $type);
        }

        if (in_array($status, Post::STATUSES, true)) {
            $query->where('status', $status);
        }

        if ($words !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words).'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('search_text', 'like', $like));
        }

        $limit = max(1, min(10, (int) ($input['limit'] ?? 10)));
        $posts = $query->latest('updated_at')->limit($limit)->get(Post::LISTING_COLUMNS)->filter(fn (Post $post) => $this->user->can('update', $post));

        return ['posts' => $posts->map(fn (Post $post) => $this->summary($post))->values()->all()];
    }

    private function post(array $input): array
    {
        $post = $this->editable($input['id'] ?? null);
        $text = qalam_plain_text($post->content_html);

        return $this->summary($post) + [
            'excerpt' => $post->excerpt,
            'content' => mb_substr($text, 0, 8000),
            'content_truncated' => mb_strlen($text) > 8000,
            'seo_title' => $post->meta_title,
            'seo_description' => $post->meta_description,
            'categories' => $post->categories()->get(['categories.id', 'categories.name'])->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name])->all(),
        ];
    }

    private function site(): array
    {
        $plugins = app(PluginManager::class);

        return [
            'name' => SiteIdentity::title(),
            'tagline' => SiteIdentity::get()['tagline'],
            'default_locale' => (string) config('app.locale'),
            'locales' => collect((array) config('qalam.locales'))->map(fn ($locale) => $locale['name'] ?? '')->all(),
            'content_types' => array_values(array_filter([
                $this->user->can('posts.create') || $this->user->can('posts.edit_own') || $this->user->can('posts.edit_any') ? Post::TYPE_POST : null,
                $this->user->can('pages.manage') ? Post::TYPE_PAGE : null,
            ])),
            'active_plugins' => collect($plugins->activeSlugs())->map(fn (string $slug) => $plugins->manifest($slug)?->name('en') ?? $slug)->values()->all(),
            'site_build' => $this->user->can('pages.manage') ? [
                'max_pages' => SiteBuilder::MAX_PAGES,
                'languages' => SiteBuilder::locales(),
                'section_types' => Sections::TYPES,
                'pages_are_made_of' => Sections::blockIds() !== [] ? 'page sections (Qalam Page Sections is active)' : 'plain rich text (Qalam Page Sections is not active)',
            ] : null,
        ];
    }

    /** The same reach as the AI writing screen and the core Posts and Pages lists. */
    private function scope(): Builder
    {
        $query = Post::query()->whereIn('type', $this->user->can('pages.manage') ? [Post::TYPE_POST, Post::TYPE_PAGE] : [Post::TYPE_POST]);

        if (! $this->user->can('posts.edit_any')) {
            $query->where(fn (Builder $q) => $q->where('type', '!=', Post::TYPE_POST)->orWhere('author_id', $this->user->getKey()));
        }

        return $query;
    }

    private function editable(mixed $id): Post
    {
        $post = is_numeric($id) ? Post::query()->find((int) $id) : null;

        if (! $post || ! $this->user->can('update', $post)) {
            throw new ToolError('Post '.(is_scalar($id) ? $id : '?').' was not found or you may not edit it.');
        }

        return $post;
    }

    private function categories(mixed $ids): Collection
    {
        $ids = collect(is_array($ids) ? $ids : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->take(20)->values();
        $found = Category::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
        $missing = $ids->diff($found->modelKeys());

        if ($missing->isNotEmpty()) {
            throw new ToolError('Unknown category IDs: '.$missing->implode(', ').'. Use list_categories.');
        }

        return $found;
    }

    private function summary(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'type' => $post->type,
            'status' => $post->status,
            'locale' => $post->locale,
            'url' => ViewData::postUrl($post),
            'updated' => $post->updated_at?->toIso8601String(),
        ];
    }

    private function string(array $input, string $key): string
    {
        return is_scalar($input[$key] ?? null) ? (string) $input[$key] : '';
    }

    /** Markdown or HTML from the model to the safe HTML subset the post editor document is built from. */
    public static function html(string $content): string
    {
        $content = trim($content);

        if (! preg_match('/<\/?(p|h[1-6]|ul|ol|li|strong|em|b|i|a|blockquote|br|table)\b/i', $content)) {
            $content = Str::markdown($content, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        }

        return Ai::html($content);
    }
}
