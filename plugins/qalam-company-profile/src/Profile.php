<?php

namespace QalamCompanyProfile;

use App\Core\Arabic\ArabicText;
use App\Core\Dates\DateSettings;
use App\Core\Dates\QalamDate;
use App\Models\Post;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use App\Themes\ThemeRenderer;
use App\Themes\ViewData;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds the company profile book from the plugin settings and the site's own content.
 * Sections with nothing to show are left out, so a half-filled profile still looks finished.
 */
class Profile
{
    /** Designs whose cover sits the logo on a dark colour or photo. */
    public const DARK_COVERS = ['modern', 'curves', 'side', 'heritage', 'bold', 'luxury', 'tech'];

    /** Designs with a dark back cover. */
    public const DARK_BACKS = ['modern', 'curves', 'side', 'heritage', 'bold', 'luxury', 'tech'];

    /** Room for content on one page, in millimetres, for the automatic page sharing. */
    private const PAGE_ROOM = ['portrait' => 245, 'landscape' => 160];

    private ?array $built = null;

    private ?string $numerals = null;

    public function __construct(private readonly array $config) {}

    public static function current(): self
    {
        return new self(Config::get());
    }

    public function config(string $key): mixed
    {
        return $this->config[$key] ?? null;
    }

    public function locale(): string
    {
        $locale = (string) $this->config['language'];

        return array_key_exists($locale, (array) config('qalam.locales'))
            ? $locale
            : (string) qalam_setting('general.default_locale', config('app.locale'));
    }

    public function dir(): string
    {
        return qalam_dir($this->locale());
    }

    public function orientation(): string
    {
        return in_array($this->config['orientation'], Config::ORIENTATIONS, true) ? $this->config['orientation'] : 'portrait';
    }

    public function design(): string
    {
        return in_array($this->config['design'], Config::DESIGNS, true) ? $this->config['design'] : 'modern';
    }

    /**
     * The site's numerals setting (Settings → Date & time), as used by qalam_date and the themes'
     * |digits filter. Arabic-Indic digits only apply to an Arabic profile; other languages keep 0-9.
     */
    public function numerals(): string
    {
        return $this->numerals ??= app(QalamDate::class)->settings()->numerals === 'arabic' && $this->locale() === 'ar'
            ? 'arabic'
            : 'western';
    }

    /** Writes the digits in a value the way the site wants them, whichever way they were typed. */
    public function digits(string|int|null $value): string
    {
        $value = ArabicText::toLatinDigits((string) $value);

        return $this->numerals() === 'arabic' ? ArabicText::toArabicDigits($value) : $value;
    }

    /** The site's own address (APP_URL), never the host the profile happens to be opened from. */
    public function siteUrl(): string
    {
        $url = rtrim(trim((string) config('app.url')), '/');

        return $url !== '' && preg_match('#^https?://[^/\s]+#i', $url) ? $url : rtrim(url('/'), '/');
    }

    /** @return array{primary: string, accent: string} */
    public function colors(): array
    {
        $hex = fn ($value, string $fallback) => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;

        if ($this->config['use_theme_colors']) {
            $tokens = app(ThemeRenderer::class)->tokens()['colors'] ?? [];

            return ['primary' => $hex($tokens['primary'] ?? null, '#0f3d3e'), 'accent' => $hex($tokens['accent'] ?? null, '#F3A73A')];
        }

        return ['primary' => $hex($this->config['primary'], '#0f3d3e'), 'accent' => $hex($this->config['accent'], '#F3A73A')];
    }

    /** The active theme's body font, with its @font-face rules when the theme ships the files. */
    public function font(): array
    {
        $renderer = app(ThemeRenderer::class);
        $theme = $renderer->theme();
        $family = (string) ($renderer->tokens()['fonts']['body'] ?? '');
        $faces = '';

        if (isset(ThemeManager::FONTS[$family])) {
            foreach ([400 => 'regular', 500 => 'medium', 700 => 'bold'] as $weight => $name) {
                foreach ($theme->chain() as $item) {
                    $relative = 'fonts/'.ThemeManager::FONTS[$family].'/'.$name.'.woff2';

                    if (is_file($item->path.'/assets/'.$relative)) {
                        $faces .= '@font-face{font-family:"'.$family.'";font-weight:'.$weight.';font-display:swap;src:url("'.e(app(ThemeManager::class)->assetUrl($theme, $relative)).'") format("woff2")}';
                        break;
                    }
                }
            }
        }

        $stack = '"Segoe UI",Tahoma,"Noto Sans Arabic","Geeza Pro",system-ui,sans-serif';

        return ['faces' => $faces, 'family' => $faces !== '' ? '"'.$family.'",'.$stack : $stack];
    }

    public function meta(): array
    {
        $title = qalam_setting('general.site_title', config('app.name'));
        $title = is_array($title) ? (string) reset($title) : (string) $title;
        $logo = $this->upload($this->config['logo']) ?? $this->upload(qalam_setting('general.logo'));
        $light = $this->upload($this->config['cover_logo'] ?? null);
        $site = $this->siteUrl();
        $design = $this->design();

        // On a dark cover the light logo stands on its own; any other logo gets a white plate.
        $logoOn = fn (bool $dark) => match (true) {
            $dark && $light !== null => ['src' => $light, 'plate' => false],
            $logo !== null => ['src' => $logo, 'plate' => $dark],
            default => null,
        };

        return [
            'name' => trim((string) $this->config['company_name']) ?: $title,
            'slogan' => trim((string) $this->config['slogan']) ?: (string) qalam_setting('general.tagline', ''),
            'edition' => $this->digits(trim((string) $this->config['edition']) ?: $this->t('edition_default', ['year' => now()->year])),
            'logo' => $logo,
            'cover_logo' => $logoOn(in_array($design, self::DARK_COVERS, true)),
            'back_logo' => $logoOn(in_array($design, self::DARK_BACKS, true)),
            'cover' => $this->upload($this->config['cover_image']),
            'url' => $site,
            'host' => (string) parse_url($site, PHP_URL_HOST),
            'qr' => $this->config['qr'] ? $this->qr($site) : '',
            'back_cover' => (bool) $this->config['back_cover'],
            'page_numbers' => (bool) $this->config['page_numbers'],
            'viewer' => in_array($this->config['viewer'], Config::VIEWERS, true) ? $this->config['viewer'] : 'book',
            'numerals' => $this->numerals(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function sections(): array
    {
        if ($this->built !== null) {
            return $this->built;
        }

        $sections = [];

        foreach ((array) $this->config['sections'] as $raw) {
            $type = (string) ($raw['type'] ?? '');
            $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];

            if (! in_array($type, Config::SECTIONS, true) || ($data['hidden'] ?? false)) {
                continue;
            }

            $section = $type === 'toc' ? ['type' => 'toc'] : $this->build($type, $data);

            if ($section !== null) {
                // Own title first, then the chosen page's title, then the section's default title.
                $section['title'] = trim((string) ($data['title'] ?? '')) ?: ($section['title'] ?? $this->t('sections.'.$type));
                $section['break'] = Config::pageBreak($data['new_page'] ?? null);
                $section['new_page'] = $section['break'] !== 'continue';
                $section['image_layout'] = ($data['image_layout'] ?? 'side') === 'banner' ? 'banner' : 'side';
                $sections[] = $section + ['type' => $type];
            }
        }

        $number = 0;

        foreach ($sections as $i => $section) {
            if ($section['type'] !== 'toc') {
                $sections[$i]['number'] = $this->digits(str_pad((string) ++$number, 2, '0', STR_PAD_LEFT));
            }
        }

        foreach ($sections as $i => $section) {
            if ($section['type'] === 'toc') {
                $entries = array_values(array_filter($sections, fn (array $s) => $s['type'] !== 'toc'));
                $sections[$i]['entries'] = array_map(fn (array $s) => ['number' => $s['number'], 'title' => $s['title']], $entries);

                if ($entries === []) {
                    unset($sections[$i]);
                }
            }
        }

        return $this->built = array_values($sections);
    }

    /**
     * Sections grouped into pages. "continue" always shares the previous page and "always" always
     * starts a new one; "auto" (the default) lets a short section share the previous page when an
     * estimate says both fit, so a few lines of business details do not take a whole sheet.
     *
     * @return list<list<array<string, mixed>>>
     */
    public function pages(): array
    {
        $room = self::PAGE_ROOM[$this->orientation()];
        $pages = [];
        $fill = 0.0;

        foreach ($this->sections() as $section) {
            $height = $this->estimate($section);
            $last = array_key_last($pages);
            $share = $last !== null && match ($section['break']) {
                'continue' => true,
                'always' => false,
                // The contents page stays on its own, and so does anything long.
                default => $section['type'] !== 'toc' && $pages[$last][0]['type'] !== 'toc'
                    && $height <= $room * 0.5 && $fill + 12 + $height <= $room * 0.92,
            };

            if ($share) {
                $section['keep'] = $section['break'] === 'auto';
                $pages[$last][] = $section;
                $fill += 12 + $height;
            } else {
                $pages[] = [$section];
                $fill = $height;
            }
        }

        return $pages;
    }

    /** A rough height for a section in millimetres; generous, so shared pages do not spill over. */
    private function estimate(array $section): float
    {
        $portrait = $this->orientation() === 'portrait';
        $height = $portrait ? 38.0 : 32.0;
        $count = fn (string $key) => count((array) ($section[$key] ?? []));
        $rows = fn (int $n, int $cols, float $row) => ceil($n / max(1, $cols)) * $row;
        $lines = fn (string $text, int $perLine) => max(1, (int) ceil(mb_strlen($text) / $perLine));

        if (! empty($section['image']) && ($section['image_layout'] ?? 'side') === 'banner') {
            $height += $portrait ? 76 : 58;
        }

        $side = ! empty($section['image']) && ($section['image_layout'] ?? 'side') === 'side';

        $height += match ($section['type']) {
            'toc' => $rows($count('entries'), (! $portrait && $count('entries') > 5) || $count('entries') > 12 ? 2 : 1, 13),
            'about', 'text', 'page' => (function () use ($section, $portrait, $side, $lines) {
                if (($section['layout'] ?? 'text') === 'html') {
                    $html = (string) ($section['html'] ?? '');
                    $text = trim(qalam_plain_text((string) preg_replace('~<style\b[^>]*>.*?</style>~is', '', $html)));
                    $media = substr_count(strtolower($html), '<img') * 80 + substr_count(strtolower($html), '<table') * 60
                        + substr_count($html, 'data-qalam-section=') * 30 + preg_match_all('~<(h[1-4]|li)\b~i', $html) * 5;
                    $body = $lines($text, $portrait ? 90 : 120) * 7.2 + $media;
                } else {
                    $body = 0;
                    foreach ((array) ($section['paragraphs'] ?? []) as $i => $paragraph) {
                        $body += $lines((string) $paragraph, ($portrait || ! $side ? 90 : 75) - ($i === 0 ? 12 : 0)) * ($i === 0 ? 8.4 : 7.2) + 4;
                    }
                }

                return $side ? ($portrait ? $body + 88 : max($body, 112)) : $body;
            })(),
            'vision' => ($section['cards'] !== [] ? 24 + max(array_map(fn ($c) => $lines((string) $c['text'], 38) * 8.5, $section['cards'])) + 9 : 0)
                + ($section['values'] !== [] ? 12 + $rows(count($section['values']), 4, 10) : 0),
            'services', 'portfolio' => (function () use ($section, $portrait, $rows) {
                $images = collect($section['items'])->contains(fn ($i) => ! empty($i['image']) || ! empty($i['cover']));
                $cols = $images ? ($portrait ? 3 : 4) : ($portrait ? 2 : 3);

                return $rows(count($section['items']), $cols, $images ? ($portrait ? 78 : 62) : 52);
            })(),
            'stats' => ($section['intro'] !== '' ? 14 : 0) + $rows($count('items'), $portrait ? 2 : 4, 38),
            'testimonials' => $rows($count('items'), 2, 62),
            'clients' => $rows($count('items'), $portrait ? 4 : 6, $portrait ? 32 : 30),
            'team' => $rows($count('items'), $portrait ? 3 : 4, 72),
            'posts' => $count('items') * 36,
            'legal' => $count('items') * 13 + 4,
            'contact' => (function () use ($section, $portrait, $count) {
                $list = $count('items') * 16;
                $qr = ($section['qr'] ?? '') !== '' ? 62 : 0;

                return ($portrait ? $list + $qr : max($list, $qr)) + (($section['note'] ?? '') !== '' ? 22 : 0);
            })(),
            default => 120,
        };

        return (float) $height;
    }

    private function build(string $type, array $data): ?array
    {
        return match ($type) {
            'about' => $this->about($data),
            'vision' => $this->vision($data),
            'services' => $this->services($data),
            'stats' => $this->stats($data),
            'page' => $this->page($data),
            'text' => $this->text($data),
            'portfolio' => $this->portfolio($data),
            'testimonials' => $this->testimonials($data),
            'clients' => $this->clients(),
            'team' => $this->team($data),
            'posts' => $this->posts($data),
            'legal' => $this->legal(),
            'contact' => $this->contact($data),
            default => null,
        };
    }

    private function about(array $data): ?array
    {
        if (($data['source'] ?? 'text') === 'page') {
            return $this->page($data);
        }

        return $this->text($data);
    }

    private function text(array $data): ?array
    {
        $paragraphs = $this->paragraphs($data['body'] ?? '');
        $image = $this->upload($data['image'] ?? null);

        return $paragraphs === [] ? null : ['layout' => 'text', 'paragraphs' => $paragraphs, 'image' => $image];
    }

    /**
     * A site page, cleaned for print: web blocks lose their buttons, forms and embeds. When nothing
     * printable is left (a page made only of calls to action), its excerpt and first picture stand in.
     */
    private function page(array $data): ?array
    {
        $post = Post::query()->published()->ofType(Post::TYPE_PAGE)->with('featuredMedia')->find((int) ($data['page_id'] ?? 0));

        if (! $post) {
            return null;
        }

        // Through ViewData so content filters apply (members-only rules, blocks, shortcodes).
        $view = ViewData::post($post);
        $featured = $view['featured_image']['large'] ?? $view['featured_image']['url'] ?? null;
        $image = $this->upload($data['image'] ?? null) ?? $featured;
        $html = Printable::html((string) $view['content']);

        if (Printable::hasContent($html)) {
            return ['layout' => 'html', 'title' => $post->title, 'html' => $html, 'image' => $image];
        }

        $paragraphs = $this->paragraphs(trim((string) $post->excerpt));

        if ($paragraphs === [] && preg_match_all('~<p\b[^>]*>(.*?)</p>~is', (string) $view['content'], $m)) {
            $paragraphs = array_slice(array_values(array_filter(array_map(fn ($p) => trim(qalam_plain_text($p)), $m[1]), fn ($p) => $p !== '')), 0, 4);
        }

        $image ??= Printable::firstImage((string) $view['content']);

        if ($paragraphs === [] && $image === null) {
            return null;
        }

        return ['layout' => 'text', 'title' => $post->title, 'paragraphs' => $paragraphs, 'image' => $image];
    }

    private function vision(array $data): ?array
    {
        $cards = array_values(array_filter([
            ($v = trim((string) ($data['vision'] ?? ''))) !== '' ? ['label' => $this->t('vision'), 'text' => $v] : null,
            ($m = trim((string) ($data['mission'] ?? ''))) !== '' ? ['label' => $this->t('mission'), 'text' => $m] : null,
        ]));
        $values = $this->lines($data['values'] ?? '');

        return $cards === [] && $values === [] ? null : ['cards' => $cards, 'values' => $values, 'values_label' => $this->t('values')];
    }

    /**
     * Services from a list typed in the admin, the posts of a category or the child pages of a page.
     * When a category or parent page yields nothing, the typed list (if any) is used instead.
     */
    private function services(array $data): ?array
    {
        $limit = $this->limit($data['limit'] ?? 9, 24);

        $items = match ($data['source'] ?? 'manual') {
            'category' => ($ids = $this->ids($data, 'category_id')) === [] ? [] : $this->postCards(
                Post::query()->published()->ofType(Post::TYPE_POST)
                    ->whereHas('categories', fn ($q) => $q->whereKey($ids))
                    ->latest('published_at'),
                $limit,
            ),
            'children' => ($ids = $this->ids($data, 'parent_id')) === [] ? [] : $this->postCards(
                Post::query()->published()->ofType(Post::TYPE_PAGE)->whereIn('parent_id', $ids)->orderBy('menu_order')->orderBy('id'),
                $limit,
            ),
            default => [],
        };

        if ($items === []) {
            $items = collect((array) ($data['items'] ?? []))
                ->filter(fn ($i) => is_array($i) && trim((string) ($i['title'] ?? '')) !== '')
                ->take($limit)
                ->map(fn (array $i) => ['title' => trim((string) $i['title']), 'text' => trim((string) ($i['description'] ?? '')), 'image' => $this->upload($i['image'] ?? null), 'icon' => Icons::svg($i['icon'] ?? null), 'url' => null])
                ->values()->all();
        }

        return $items === [] ? null : ['items' => $items];
    }

    /** @return list<int> the positive ids stored under the key (one id or a list) */
    private function ids(array $data, string $key): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($id) => is_numeric($id) ? (int) $id : 0, is_array($data[$key] ?? null) ? $data[$key] : [$data[$key] ?? null]),
            fn (int $id) => $id > 0,
        )));
    }

    private function stats(array $data): ?array
    {
        $items = collect((array) ($data['items'] ?? []))
            ->filter(fn ($i) => is_array($i) && trim((string) ($i['value'] ?? '')) !== '' && trim((string) ($i['label'] ?? '')) !== '')
            ->take(8)
            ->map(fn (array $i) => ['value' => trim((string) $i['value']), 'label' => trim((string) $i['label'])])
            ->values()->all();

        return $items === [] ? null : ['items' => $items, 'intro' => trim((string) ($data['intro'] ?? ''))];
    }

    private function portfolio(array $data): ?array
    {
        if (! $this->active('qalam-portfolio') || ! class_exists(\QalamPortfolio\Models\Project::class)) {
            return null;
        }

        $base = app(PluginManager::class)->instance('qalam-portfolio')?->base() ?? 'portfolio';
        $items = \QalamPortfolio\Models\Project::query()->visible()
            ->orderByDesc('is_featured')->orderBy('sort')->latest('id')
            ->limit($this->limit($data['limit'] ?? 6, 12))->get()
            ->map(fn ($p) => $p->toCard($base))->all();

        return $items === [] ? null : ['items' => $items];
    }

    private function testimonials(array $data): ?array
    {
        if (! $this->active('qalam-testimonials') || ! class_exists(\QalamTestimonials\Models\Testimonial::class)) {
            return null;
        }

        $items = \QalamTestimonials\Models\Testimonial::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('locale')->orWhere('locale', $this->locale()))
            ->orderBy('sort')->latest('id')
            ->limit($this->limit($data['limit'] ?? 4, 8))->get()
            ->map(fn ($t) => ['name' => $t->name, 'role' => (string) $t->role, 'quote' => (string) $t->quote, 'rating' => (int) $t->rating, 'photo' => $t->photoUrl()])
            ->all();

        return $items === [] ? null : ['items' => $items];
    }

    private function clients(): ?array
    {
        if (! $this->active('qalam-testimonials') || ! class_exists(\QalamTestimonials\Models\Logo::class)) {
            return null;
        }

        $items = \QalamTestimonials\Models\Logo::query()->where('is_active', true)->orderBy('sort')->limit(24)->get()
            // testimonials 1.0.2+ stores the client name per language: use the profile's language.
            ->map(fn ($l) => ['name' => $l->displayName($this->locale()), 'image' => $l->imageUrl()])->all();

        return $items === [] ? null : ['items' => $items];
    }

    private function team(array $data): ?array
    {
        $items = collect((array) ($data['members'] ?? []))
            ->filter(fn ($m) => is_array($m) && trim((string) ($m['name'] ?? '')) !== '')
            ->take(16)
            ->map(fn (array $m) => [
                'name' => trim((string) $m['name']),
                'role' => trim((string) ($m['role'] ?? '')),
                'bio' => trim((string) ($m['bio'] ?? '')),
                'photo' => $this->upload($m['photo'] ?? null),
                'initials' => Str::upper(mb_substr(trim((string) $m['name']), 0, 1)),
            ])->values()->all();

        return $items === [] ? null : ['items' => $items];
    }

    private function posts(array $data): ?array
    {
        $query = Post::query()->published()->ofType(Post::TYPE_POST)->latest('published_at');

        if ((int) ($data['category_id'] ?? 0) > 0) {
            $query->whereHas('categories', fn ($q) => $q->whereKey((int) $data['category_id']));
        }

        $items = $this->postCards($query, $this->limit($data['limit'] ?? 4, 12), withDate: true);

        return $items === [] ? null : ['items' => $items];
    }

    private function legal(): ?array
    {
        if (! $this->active('qalam-saudi-business') || ! class_exists(\QalamSaudiBusiness\Business::class)) {
            return null;
        }

        $items = array_values(array_filter(
            \QalamSaudiBusiness\Business::current()->items(),
            fn (array $item, string $key) => in_array($key, ['legal_name', 'cr', 'freelance', 'vat', 'address', 'short_address'], true),
            ARRAY_FILTER_USE_BOTH,
        ));

        return $items === [] ? null : ['items' => $items];
    }

    private function contact(array $data): ?array
    {
        $business = $this->active('qalam-saudi-business') && class_exists(\QalamSaudiBusiness\Business::class)
            ? \QalamSaudiBusiness\Business::current()
            : null;

        $phone = trim((string) ($data['phone'] ?? '')) ?: (string) $business?->phone();
        $email = trim((string) ($data['email'] ?? '')) ?: (string) $business?->email();
        $address = trim((string) ($data['address'] ?? '')) ?: (string) $business?->addressLine();
        $website = trim((string) ($data['website'] ?? '')) ?: $this->siteUrl();
        $whatsapp = preg_replace('/[^0-9]/', '', (string) ($data['whatsapp'] ?? ''));

        $items = array_values(array_filter([
            $phone !== '' ? ['icon' => 'phone', 'label' => $this->t('phone'), 'value' => $phone, 'url' => 'tel:'.preg_replace('/[^0-9+]/', '', $phone), 'ltr' => true] : null,
            $whatsapp !== '' ? ['icon' => 'whatsapp', 'label' => $this->t('whatsapp'), 'value' => '+'.$whatsapp, 'url' => 'https://wa.me/'.$whatsapp, 'ltr' => true] : null,
            filter_var($email, FILTER_VALIDATE_EMAIL) ? ['icon' => 'mail', 'label' => $this->t('email'), 'value' => $email, 'url' => 'mailto:'.$email, 'ltr' => true] : null,
            // FILTER_VALIDATE_URL alone accepts javascript://x%0aalert(1): require http(s).
            preg_match('~^https?://~i', $website) && filter_var($website, FILTER_VALIDATE_URL) ? ['icon' => 'globe', 'label' => $this->t('website'), 'value' => preg_replace('~^https?://~', '', rtrim($website, '/')), 'url' => $website, 'ltr' => true] : null,
            $address !== '' ? ['icon' => 'pin', 'label' => $this->t('address'), 'value' => $address, 'url' => $business?->mapUrl(), 'ltr' => false] : null,
            ($hours = trim((string) ($data['hours'] ?? ''))) !== '' ? ['icon' => 'clock', 'label' => $this->t('hours'), 'value' => $hours, 'url' => null, 'ltr' => false] : null,
        ]));

        return $items === [] ? null : ['items' => $items, 'note' => trim((string) ($data['note'] ?? '')), 'qr' => $this->config['qr'] ? $this->qr($website) : ''];
    }

    /** @return list<array<string, mixed>> */
    private function postCards($query, int $limit, bool $withDate = false): array
    {
        $localized = (clone $query)->where('locale', $this->locale());

        return ($localized->exists() ? $localized : $query)
            ->with(['author', 'featuredMedia'])->limit($limit)->get()
            ->map(function (Post $post) use ($withDate) {
                $view = ViewData::post($post, false);

                return [
                    'title' => $post->title,
                    'text' => Str::limit((string) $view['excerpt'], 220),
                    'image' => $view['featured_image']['medium'] ?? $view['featured_image']['url'] ?? null,
                    'icon' => '',
                    'date' => $withDate ? $this->date($post->published_at) : null,
                    'url' => $view['url'],
                ];
            })->all();
    }

    /** A date in the site's calendar and format, with the profile's numerals. */
    private function date(mixed $date): string
    {
        $dates = app(QalamDate::class);
        $s = $dates->settings();

        return $dates->format($date, false, $this->locale(), new DateSettings($s->calendar, $s->preset, $s->customFormat, $s->timeFormat, $this->numerals(), $s->timezone, $s->firstDayOfWeek));
    }

    private function active(string $slug): bool
    {
        return app(PluginManager::class)->isActive($slug);
    }

    private function upload(mixed $path): ?string
    {
        if (is_array($path)) {
            $path = reset($path);
        }

        return is_string($path) && $path !== '' && ! str_contains($path, '..') ? Storage::disk('uploads')->url($path) : null;
    }

    /** @return list<string> */
    private function paragraphs(mixed $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/u', trim((string) $text)) ?: []), fn ($p) => $p !== ''));
    }

    /** @return list<string> */
    private function lines(mixed $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $text) ?: []), fn ($l) => $l !== ''));
    }

    private function limit(mixed $value, int $max): int
    {
        return max(1, min($max, (int) $value ?: 1));
    }

    public function qr(string $text): string
    {
        if (! class_exists(\chillerlan\QRCode\QRCode::class)) {
            return '';
        }

        try {
            $options = new \chillerlan\QRCode\QROptions([
                'outputType' => 'svg',
                'outputBase64' => false,
                'svgAddXmlHeader' => false,
                'drawLightModules' => false,
                'connectPaths' => true,
                'addQuietzone' => false,
            ]);

            return (string) (new \chillerlan\QRCode\QRCode($options))->render($text);
        } catch (\Throwable) {
            return '';
        }
    }

    public function t(string $key, array $replace = []): string
    {
        return (string) __('qalam-company-profile::messages.'.$key, $replace, $this->locale());
    }
}
