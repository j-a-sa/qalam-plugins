<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use App\Models\Media;
use App\Models\Post;
use App\Support\Locales;
use App\Themes\ViewData;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use QalamSections\Section;
use Throwable;

/**
 * Cards with a picture, title, text and link: typed by hand, or taken from the child pages
 * of a parent page. Child pages are read when the page is viewed (not when it is saved),
 * so new pages show up on their own and only pages in the visitor's language are listed.
 */
class ImageCardsBlock extends SectionBlock
{
    /** Saved in place of the block when it lists child pages; expanded on every view. */
    public const PLACEHOLDER = 'data-qalam-section-cards';

    public const MAX_ITEMS = 24;

    /** Settings carried by the placeholder (nothing else from the editor ends up in the HTML). */
    private const KEYS = ['source', 'parent_id', 'limit', 'eyebrow', 'heading', 'intro', 'columns', 'numbered', 'button_label', 'background', 'tone', 'full_width', 'anchor', 'spacing_top', 'spacing_bottom', 'hide_mobile', 'hide_tablet', 'hide_desktop', 'css_class', ...\QalamSections\Style::KEYS];

    public static function name(): string
    {
        return 'image-cards';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    protected static function fields(): array
    {
        $manual = fn (Get $get) => $get('source') !== 'children';

        return [
            TextInput::make('eyebrow')->label(static::t('eyebrow'))->maxLength(80),
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Radio::make('source')->label(static::t('cards_source'))
                ->options(['manual' => static::t('cards_source_manual'), 'children' => static::t('cards_source_children')])
                ->default('manual')->inline()->live(),
            Grid::make(3)->visible(fn (Get $get) => $get('source') === 'children')->schema([
                Select::make('parent_id')->label(static::t('cards_parent'))->helperText(static::t('cards_parent_help'))
                    ->options(fn () => static::pageOptions())->searchable()->columnSpan(2)
                    ->required(fn (Get $get) => $get('source') === 'children'),
                TextInput::make('limit')->label(static::t('cards_limit'))->numeric()->minValue(1)->maxValue(self::MAX_ITEMS)->default(12),
            ]),
            Repeater::make('items')->label(static::t('items'))->visible($manual)->required($manual)
                ->minItems(1)->maxItems(self::MAX_ITEMS)->columns(2)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                ->schema([
                    static::upload('image'),
                    TextInput::make('title')->label(static::t('title'))->required()->maxLength(120),
                    Textarea::make('text')->label(static::t('text'))->rows(2)->maxLength(400)->columnSpanFull(),
                    TextInput::make('url')->label(static::t('card_link'))->helperText(static::t('card_link_help'))->maxLength(500)
                        ->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull()
                        ->rule('nullable')->rule('regex:#^(https?://|/(?!/)|\#)#i'),
                ]),
            Grid::make(3)->schema([
                Radio::make('columns')->label(static::t('columns'))->options([2 => '2', 3 => '3', 4 => '4'])->default(3)->inline(),
                Toggle::make('numbered')->label(static::t('cards_numbered'))->inline(false),
                TextInput::make('button_label')->label(static::t('button'))->helperText(static::t('cards_button_help'))->maxLength(40),
            ]),
        ];
    }

    public static function toHtml(array $config, array $data): string
    {
        if (($config['source'] ?? 'manual') === 'children') {
            $settings = array_intersect_key($config, array_flip(self::KEYS));

            return '<div '.self::PLACEHOLDER.'="'.base64_encode((string) json_encode($settings, JSON_UNESCAPED_UNICODE)).'" hidden></div>';
        }

        return static::cards($config);
    }

    public static function toPreviewHtml(array $config): string
    {
        return Section::styles().static::cards($config, preview: true);
    }

    /** Replaces child-page placeholders with the cards for the current visitor's language. */
    public static function expand(string $html): string
    {
        if (! str_contains($html, self::PLACEHOLDER)) {
            return $html;
        }

        return (string) preg_replace_callback('~<div '.self::PLACEHOLDER.'="([A-Za-z0-9+/=]*)"[^>]*></div>~', function (array $m) {
            $config = json_decode((string) base64_decode($m[1], true), true);

            return is_array($config) ? static::cards($config) : '';
        }, $html);
    }

    public static function cards(array $config, bool $preview = false): string
    {
        $items = ($config['source'] ?? 'manual') === 'children' ? static::childItems($config) : static::manualItems($config);

        if ($items === [] && ! $preview) {
            return '';
        }

        return Section::render(static::name(), $config + [
            '_items' => $items,
            '_hint' => $items === [] ? static::t(($config['source'] ?? 'manual') === 'children' ? 'cards_empty_children' : 'cards_empty') : null,
        ]);
    }

    /** @return list<array{title: string, text: string, url: ?string, image: ?string, width: ?int, height: ?int}> */
    public static function manualItems(array $config): array
    {
        $items = [];

        foreach (array_slice(array_values((array) ($config['items'] ?? [])), 0, self::MAX_ITEMS) as $item) {
            if (! is_array($item) || trim((string) ($item['title'] ?? '')) === '') {
                continue;
            }

            $raw = is_array($item['image'] ?? null) ? reset($item['image']) : ($item['image'] ?? null);
            [$width, $height] = static::uploadSize($raw);

            $items[] = [
                'title' => trim((string) $item['title']),
                'text' => trim((string) ($item['text'] ?? '')),
                'url' => Section::cardUrl($item['url'] ?? null),
                'image' => Section::image($raw),
                'width' => $width,
                'height' => $height,
            ];
        }

        return $items;
    }

    /** Published child pages of the chosen parent, in the current language, by menu order. */
    public static function childItems(array $config): array
    {
        $parent = static::parent((int) ($config['parent_id'] ?? 0));

        if (! $parent) {
            return [];
        }

        $limit = max(1, min(self::MAX_ITEMS, (int) ($config['limit'] ?? 12) ?: 12));
        $query = Post::query()->published()->ofType(Post::TYPE_PAGE)->where('parent_id', $parent->id);
        $query = Locales::scope($query);

        $large = (int) ($config['columns'] ?? 3) === 2;

        return $query->with('featuredMedia')->orderBy('menu_order')->orderBy('id')->limit($limit)->get()
            ->map(function (Post $page) use ($large) {
                $media = $page->featuredMedia;
                [$url, $width, $height] = $media && $media->isImage() ? static::mediaImage($media, $large ? 'large' : 'medium') : [null, null, null];

                return [
                    'title' => (string) $page->title,
                    'text' => trim((string) $page->excerpt) !== '' ? trim((string) $page->excerpt) : Str::words(\App\Themes\ViewData::summaryText($page), 24),
                    'url' => ViewData::postUrl($page),
                    'image' => $url,
                    'width' => $width,
                    'height' => $height,
                ];
            })->all();
    }

    /** The chosen parent, or its translation in the current language when there is one. */
    private static function parent(int $id): ?Post
    {
        $parent = $id > 0 ? Post::query()->ofType(Post::TYPE_PAGE)->find($id) : null;
        $locale = app()->getLocale();

        if ($parent && $parent->locale !== $locale && $parent->translation_group) {
            $parent = Post::query()->ofType(Post::TYPE_PAGE)->where('translation_group', $parent->translation_group)
                ->where('locale', $locale)->first() ?? $parent;
        }

        return $parent;
    }

    public static function mediaImage(Media $media, string $size): array
    {
        $variant = $media->variants[$size] ?? null;

        if (is_array($variant) && isset($variant['path'])) {
            return [$media->url($size), (int) ($variant['width'] ?? 0) ?: null, (int) ($variant['height'] ?? 0) ?: null];
        }

        return [$media->url(), $media->width ? (int) $media->width : null, $media->height ? (int) $media->height : null];
    }

    /** Pixel size of an uploaded file, so the browser can reserve its space before it loads. */
    private static function uploadSize(mixed $path): array
    {
        $path = trim((string) $path);

        if ($path === '' || str_contains($path, '..') || preg_match('#^https?://#i', $path)) {
            return [null, null];
        }

        try {
            $disk = Storage::disk('uploads');
            $file = $disk->path(ltrim($path, '/'));
            $size = is_file($file) ? @getimagesize($file) : false;
        } catch (Throwable) {
            $size = false;
        }

        return $size ? [(int) $size[0], (int) $size[1]] : [null, null];
    }

    private static function pageOptions(): array
    {
        $multiple = count((array) config('qalam.locales')) > 1;

        return Post::query()->ofType(Post::TYPE_PAGE)->orderBy('title')->limit(500)->get(['id', 'title', 'locale'])
            ->mapWithKeys(fn (Post $p) => [$p->id => $p->title.($multiple && $p->locale ? ' ('.$p->locale.')' : '')])->all();
    }
}
