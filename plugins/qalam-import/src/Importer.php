<?php

namespace QalamImport;

use App\Core\Content\BulkContent;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Plugins\PluginManager;
use App\Themes\ViewData;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use App\Models\Tag;
use App\Models\User;
use QalamImport\Models\MediaTask;
use Spatie\Permission\Models\Role;
use QalamImport\Models\Run;
use Throwable;

final class Importer
{
    /** @var array<string, Post> WordPress post id => imported (or already present) post */
    private array $posts = [];

    private array $counts = ['posts' => 0, 'pages' => 0, 'skipped' => 0, 'failed' => 0, 'categories' => 0, 'tags' => 0, 'images' => 0, 'redirects' => 0, 'comments' => 0, 'authors' => 0, 'links' => 0];

    private array $terms = [];

    /** @var array<string, int|null> WordPress login => Qalam user id */
    private array $users = [];

    /** @var array<string, Post> old address key (path, or "id:" plus the WordPress id) => imported post */
    private array $links = [];

    /** @var list<int> posts created by this run, whose links to the old site are rewritten at the end */
    private array $created = [];

    private ?string $oldHost = null;

    public function __construct(private Run $run, private array $options) {}

    public function run(iterable $items): Run
    {
        @set_time_limit(0);

        try {
            foreach ($items as $item) {
                try {
                    BulkContent::run(fn () => $this->item($item));
                } catch (Throwable $e) {
                    $this->counts['failed']++;
                    $this->run->line('✗ '.mb_substr((string) ($item['title'] ?? '?'), 0, 80).': '.mb_substr($e->getMessage(), 0, 200));
                }
            }

            $this->relink();
            $this->run->status = 'done';
        } catch (Throwable $e) {
            $this->run->status = 'failed';
            $this->run->line($e->getMessage());
        }

        $this->run->counts = $this->counts;
        $this->run->save();

        return $this->run;
    }

    public function item(array $item): ?Post
    {
        $type = $item['type'] === 'page' ? Post::TYPE_PAGE : Post::TYPE_POST;

        if ($type === Post::TYPE_PAGE && empty($this->options['pages'])) {
            return null;
        }

        if ($item['status'] !== 'published' && empty($this->options['drafts'])) {
            $this->counts['skipped']++;

            return null;
        }

        $title = trim((string) $item['title']) ?: __('qalam-import::messages.untitled');
        $slug = trim((string) $item['slug']);

        if ($slug !== '' && ($existing = Post::query()->where('type', $type)->where('slug', Str::limit($slug, 190, ''))->first())) {
            $this->counts['skipped']++;
            $this->posts[(string) ($item['old_id'] ?? '')] = $existing;
            $this->remember($item, $existing);

            return null;
        }

        $html = Html::clean((string) $item['html']);
        $published = null;

        try {
            $published = $item['published_at'] ? Carbon::parse($item['published_at']) : null;
        } catch (Throwable) {
            $published = null;
        }

        $post = Post::query()->create([
            'type' => $type,
            'locale' => $this->options['locale'] ?? config('app.locale'),
            'title' => mb_substr($title, 0, 255),
            'slug' => $slug !== '' ? Str::limit($slug, 190, '') : null,
            'excerpt' => $item['excerpt'] !== '' ? mb_substr((string) $item['excerpt'], 0, 500) : null,
            'content' => $this->document($html),
            'status' => $item['status'] === 'scheduled' ? Post::PUBLISHED : $item['status'],
            'published_at' => $item['status'] === 'draft' ? null : $published,
            'author_id' => $this->author($item['author'] ?? null) ?? ($this->options['author_id'] ?? null),
        ]);

        $this->counts[$type === Post::TYPE_PAGE ? 'pages' : 'posts']++;
        $this->posts[(string) ($item['old_id'] ?? '')] = $post;
        $this->created[] = $post->id;
        $this->remember($item, $post);

        if ($type === Post::TYPE_POST) {
            $post->categories()->sync(array_filter(array_map(fn ($c) => $this->term(Category::class, $c), (array) $item['categories'])));
            $post->tags()->sync(array_filter(array_map(fn ($t) => $this->term(Tag::class, $t), (array) $item['tags'])));
        }

        if (! empty($this->options['images'])) {
            foreach (Html::images($html) as $url) {
                MediaTask::query()->create(['run_id' => $this->run->id, 'post_id' => $post->id, 'url' => mb_substr($url, 0, 1000)]);
                $this->counts['images']++;
            }

            if (! empty($item['image']) && preg_match('~^https?://~i', (string) $item['image'])) {
                MediaTask::query()->create(['run_id' => $this->run->id, 'post_id' => $post->id, 'url' => mb_substr((string) $item['image'], 0, 1000), 'featured' => true]);
                $this->counts['images']++;
            }
        }

        if (! empty($this->options['redirects'])) {
            $this->redirect((string) $item['old_url'], $post);
        }

        if (! empty($this->options['comments']) && $type === Post::TYPE_POST) {
            $this->comments($post, (array) ($item['comments'] ?? []));
        }

        return $post;
    }

    public function document(string $html): array|string
    {
        if (trim($html) === '') {
            return ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
        }

        try {
            return RichContentRenderer::make($html)->toArray();
        } catch (Throwable) {
            return $html;
        }
    }

    /**
     * Rebuilds WordPress menus as Qalam menus (not placed: staff choose their location). Items that
     * pointed to an imported post or page, category or tag link to it; the rest keep their address.
     */
    public function menus(array $menus): int
    {
        $created = 0;

        foreach ($menus as $data) {
            $items = (array) ($data['items'] ?? []);

            if ($items === []) {
                continue;
            }

            $name = mb_substr((string) ($data['name'] ?: $data['slug']), 0, 120);
            $locale = $this->options['locale'] ?? config('app.locale');

            if (Menu::query()->where('name', $name)->where('locale', $locale)->exists()) {
                continue;
            }

            $menu = Menu::query()->create(['name' => $name, 'locale' => $locale]);
            $ids = [];
            $parents = [];

            foreach ($items as $sort => $item) {
                $target = null;
                $type = 'custom';

                if ($item['kind'] === 'post_type' && ($item['object_id'] ?? '') !== '' && isset($this->posts[$item['object_id']])) {
                    $target = $this->posts[$item['object_id']];
                    $type = $target->type === Post::TYPE_PAGE ? 'page' : 'post';
                } elseif ($item['kind'] === 'taxonomy' && is_array($item['term'] ?? null)) {
                    $model = $item['object'] === 'post_tag' ? Tag::class : Category::class;
                    $target = $model::query()->where('slug', $item['term']['slug'])->first();
                    $type = $target ? ($model === Tag::class ? 'tag' : 'category') : 'custom';
                }

                $url = trim((string) $item['url']);

                if ($target === null && ! preg_match('~^(https?://|/(?![/\\\\])|#)~i', $url)) {
                    continue;
                }

                $label = trim((string) $item['title']) ?: (string) ($target->title ?? $target->name ?? $item['term']['name'] ?? $url);
                $row = MenuItem::query()->create([
                    'menu_id' => $menu->id,
                    'parent_id' => null,
                    'sort' => $sort,
                    'type' => $type,
                    'target_id' => $target?->getKey(),
                    'label' => mb_substr($label, 0, 255),
                    'url' => $target ? null : mb_substr($url, 0, 500),
                ]);
                $ids[$item['id']] = $row->id;
                $parents[$row->id] = (string) $item['parent'];
            }

            foreach ($parents as $rowId => $parent) {
                if ($parent !== '0' && isset($ids[$parent])) {
                    MenuItem::query()->whereKey($rowId)->update(['parent_id' => $ids[$parent]]);
                }
            }

            $this->run->line('☰ '.$menu->name.': '.count($ids));
            $created++;
        }

        $this->counts['menus'] = $created;
        $this->run->counts = $this->counts;
        $this->run->save();

        return $created;
    }

    private function term(string $model, array $term): ?int
    {
        $name = trim((string) ($term['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $key = $model.'|'.mb_strtolower($name);

        if (isset($this->terms[$key])) {
            return $this->terms[$key];
        }

        $slug = trim((string) ($term['slug'] ?? ''));
        $existing = $model::query()->where('name', $name)->when($slug !== '', fn ($q) => $q->orWhere('slug', $slug))->first();

        if (! $existing) {
            $parent = $model === Category::class && is_array($term['parent'] ?? null) ? $this->term($model, $term['parent']) : null;
            $existing = $model::query()->create(array_filter(['name' => mb_substr($name, 0, 190), 'slug' => $slug !== '' ? Str::limit($slug, 190, '') : null, 'locale' => $this->options['locale'] ?? null, 'parent_id' => $parent]));
            $this->counts[$model === Category::class ? 'categories' : 'tags']++;
        }

        return $this->terms[$key] = $existing->id;
    }

    /**
     * The Qalam user for a WordPress author when "authors" is on: the user with the same email, or a new
     * one with the Author role and an unusable password (they set their own with "Forgot password").
     */
    private function author(mixed $author): ?int
    {
        if (empty($this->options['authors']) || ! is_array($author)) {
            return null;
        }

        $login = (string) ($author['login'] ?? '');

        if (array_key_exists($login, $this->users)) {
            return $this->users[$login];
        }

        $email = mb_strtolower(trim((string) ($author['email'] ?? '')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->users[$login] = null;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if (! $user) {
            $user = User::query()->create(['name' => mb_substr(trim((string) ($author['name'] ?? '')) ?: $login, 0, 255), 'email' => $email, 'password' => Str::random(64)]);

            if (Role::query()->where('name', 'author')->where('guard_name', 'web')->exists()) {
                $user->assignRole('author');
            }

            $this->counts['authors']++;
            $this->run->line('👤 '.$user->name);
        }

        return $this->users[$login] = $user->id;
    }

    private function remember(array $item, Post $post): void
    {
        $oldUrl = (string) ($item['old_url'] ?? '');

        if ($oldUrl !== '') {
            $this->oldHost ??= strtolower((string) parse_url($oldUrl, PHP_URL_HOST)) ?: null;

            if ($key = $this->linkKey($oldUrl)) {
                $this->links[$key] = $post;
            }
        }

        if (($item['old_id'] ?? '') !== '') {
            $this->links['id:'.$item['old_id']] = $post;
        }
    }

    /** "2024/01/first-post" for a link to the old site, "id:12" for ?p=12 or ?page_id=12, or null for any other link. */
    private function linkKey(string $url): ?string
    {
        $parts = parse_url(html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host !== '' && ($this->oldHost === null || preg_replace('/^www\./', '', $host) !== preg_replace('/^www\./', '', $this->oldHost))) {
            return null;
        }

        if ($host === '' && ! str_starts_with((string) ($parts['path'] ?? ''), '/')) {
            return null;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);

        foreach (['p', 'page_id'] as $param) {
            if (isset($query[$param]) && ctype_digit((string) $query[$param])) {
                return 'id:'.$query[$param];
            }
        }

        $path = trim(rawurldecode((string) ($parts['path'] ?? '')), '/');

        return $path === '' ? null : mb_strtolower($path);
    }

    /** The Qalam address for a link to the old WordPress site, or null when it points elsewhere. */
    private function newLink(string $url): ?string
    {
        $key = $this->linkKey($url);

        if ($key === null) {
            return null;
        }

        if (isset($this->links[$key])) {
            return ViewData::postUrl($this->links[$key]);
        }

        if (preg_match('#^(category|tag)/(?:.+/)?([^/]+)$#u', $key, $m)) {
            $model = $m[1] === 'tag' ? Tag::class : Category::class;
            $term = $model::query()->whereIn('id', array_values($this->terms))->where('slug', $m[2])->first();

            if ($term) {
                return ViewData::link('/'.\App\Content\Permalinks::base($m[1]).'/'.rawurlencode($term->slug), $term->locale);
            }
        }

        return null;
    }

    /** Rewrites links between the imported posts (and to imported categories and tags) to their new addresses. */
    private function relink(): void
    {
        if ($this->links === [] || $this->created === []) {
            return;
        }

        foreach (Post::query()->whereKey($this->created)->get() as $post) {
            $changed = 0;
            $content = $post->content;

            if (is_array($content)) {
                $content = $this->relinkNode($content, $changed);
            } elseif (is_string($content)) {
                $content = (string) preg_replace_callback('/\bhref=(["\'])(.*?)\1/i', function (array $m) use (&$changed) {
                    $new = $this->newLink($m[2]);

                    if ($new === null) {
                        return $m[0];
                    }

                    $changed++;

                    return 'href='.$m[1].e($new).$m[1];
                }, $content);
            }

            if ($changed > 0) {
                $post->content = $content;
                $post->content_html = app(\App\Core\Content\ContentRenderer::class)->tryRender($content);
                $post->saveQuietly();
                $this->counts['links'] += $changed;
            }
        }
    }

    private function relinkNode(array $node, int &$changed): array
    {
        if (isset($node['attrs']['href']) && is_string($node['attrs']['href']) && ($new = $this->newLink($node['attrs']['href']))) {
            $node['attrs']['href'] = $new;
            $changed++;
        }

        foreach (['marks', 'content'] as $key) {
            if (isset($node[$key]) && is_array($node[$key])) {
                foreach ($node[$key] as $i => $child) {
                    if (is_array($child)) {
                        $node[$key][$i] = $this->relinkNode($child, $changed);
                    }
                }
            }
        }

        return $node;
    }

    private function redirect(string $oldUrl, Post $post): void
    {
        if ($oldUrl === '' || ! app(PluginManager::class)->isActive('qalam-seo') || ! class_exists(\QalamSeo\Models\Redirect::class)) {
            return;
        }

        $path = rawurldecode((string) parse_url($oldUrl, PHP_URL_PATH));
        $target = ViewData::postUrl($post);

        if (trim($path, '/') === '' || rtrim($path, '/') === rtrim(rawurldecode((string) parse_url($target, PHP_URL_PATH)), '/')) {
            return;
        }

        $from = \QalamSeo\Models\Redirect::normalize($path);

        if (! \QalamSeo\Models\Redirect::query()->where('from_path', $from)->exists()) {
            \QalamSeo\Models\Redirect::query()->create(['from_path' => $from, 'to_url' => (string) parse_url($target, PHP_URL_PATH), 'status' => 301, 'is_active' => true]);
            $this->counts['redirects']++;
        }
    }

    private function comments(Post $post, array $comments): void
    {
        if ($comments === [] || ! app(PluginManager::class)->isActive('qalam-comments') || ! class_exists(\QalamComments\Models\Comment::class)) {
            return;
        }

        $map = [];
        usort($comments, fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));

        foreach ($comments as $comment) {
            $body = trim(strip_tags((string) $comment['body']));

            if ($body === '') {
                continue;
            }

            $parent = $map[$comment['parent'] ?? ''] ?? null;
            $parentModel = $parent ? \QalamComments\Models\Comment::query()->find($parent) : null;
            $created = \QalamComments\Models\Comment::query()->create([
                'post_id' => $post->id,
                'parent_id' => $parentModel ? ($parentModel->parent_id ?: $parentModel->id) : null,
                'name' => mb_substr(trim((string) $comment['name']) ?: '—', 0, 80),
                'email' => filter_var($comment['email'] ?? '', FILTER_VALIDATE_EMAIL) ? mb_strtolower((string) $comment['email']) : null,
                'body' => mb_substr($body, 0, 5000),
                'status' => 'approved',
            ]);

            try {
                $created->forceFill(['created_at' => Carbon::parse((string) $comment['date']), 'approved_at' => Carbon::parse((string) $comment['date'])])->saveQuietly();
            } catch (Throwable) {
            }

            $map[(string) $comment['id']] = $created->id;
            $this->counts['comments']++;
        }
    }
}
