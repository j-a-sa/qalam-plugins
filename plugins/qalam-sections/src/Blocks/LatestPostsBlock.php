<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use App\Core\Dates\QalamDate;
use App\Models\Category;
use App\Models\Post;
use App\Support\Locales;
use App\Themes\ViewData;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use QalamSections\Section;
use QalamSections\Style;

class LatestPostsBlock extends SectionBlock
{
    public const PLACEHOLDER = 'data-qalam-section-posts';

    public const MAX_POSTS = 12;

    public const LAYOUTS = ['grid', 'list'];

    public const TEXT = ['heading' => 160, 'intro' => 400, 'button_label' => 60, 'button_url' => 500];

    private const KEYS = ['heading', 'intro', 'count', 'category', 'layout', 'columns', 'show_image', 'show_date', 'show_excerpt', 'button_label', 'button_url', 'background', 'tone', 'full_width', 'anchor', 'spacing_top', 'spacing_bottom', 'hide_mobile', 'hide_tablet', 'hide_desktop', 'css_class', ...Style::KEYS];

    public static function name(): string
    {
        return 'latest-posts';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Grid::make(2)->schema([
                TextInput::make('count')->label(static::t('posts_count'))->required()->numeric()->integer()->minValue(1)->maxValue(self::MAX_POSTS)->default(3),
                Select::make('category')->label(static::t('posts_category'))->helperText(static::t('posts_category_help'))
                    ->options(fn () => static::categoryOptions())->placeholder(static::t('posts_all_categories'))->searchable()->rule('nullable')->rule('integer'),
            ]),
            Grid::make(2)->schema([
                Radio::make('layout')->label(static::t('layout'))->options(['grid' => static::t('layout_grid'), 'list' => static::t('layout_list')])->default('grid')->inline()->in(self::LAYOUTS),
                Radio::make('columns')->label(static::t('columns'))->options([2 => '2', 3 => '3', 4 => '4'])->default(3)->inline(),
            ]),
            Grid::make(3)->schema([
                Toggle::make('show_image')->label(static::t('posts_show_image'))->default(true),
                Toggle::make('show_date')->label(static::t('posts_show_date'))->default(true),
                Toggle::make('show_excerpt')->label(static::t('posts_show_excerpt'))->default(true),
            ]),
            Grid::make(2)->schema(static::link('button')),
        ];
    }

    public static function toHtml(array $config, array $data): string
    {
        $settings = array_intersect_key($config, array_flip(self::KEYS));

        return '<div '.self::PLACEHOLDER.'="'.base64_encode((string) json_encode($settings, JSON_UNESCAPED_UNICODE)).'" hidden></div>';
    }

    public static function toPreviewHtml(array $config): string
    {
        return Section::styles().static::posts($config, preview: true);
    }

    public static function expand(string $html): string
    {
        if (! str_contains($html, self::PLACEHOLDER)) {
            return $html;
        }

        return (string) preg_replace_callback('~<div '.self::PLACEHOLDER.'="([A-Za-z0-9+/=]*)"[^>]*></div>~', function (array $m) {
            $config = json_decode((string) base64_decode($m[1], true), true);

            return is_array($config) ? static::posts($config) : '';
        }, $html);
    }

    public static function posts(array $config, bool $preview = false): string
    {
        $config = Section::strings(array_intersect_key($config, array_flip(self::KEYS)), self::TEXT);
        $items = static::items($config);

        if ($items === [] && ! $preview) {
            return '';
        }

        return Section::render(static::name(), $config + ['_items' => $items, '_hint' => $items === [] ? static::t('posts_empty') : null]);
    }

    public static function count(array $config): int
    {
        $count = is_numeric($config['count'] ?? null) ? (int) $config['count'] : 3;

        return max(1, min(self::MAX_POSTS, $count));
    }

    public static function shows(array $config, string $part): bool
    {
        return ! array_key_exists('show_'.$part, $config) || ! empty($config['show_'.$part]);
    }

    public static function items(array $config): array
    {
        $locale = app()->getLocale();
        $category = is_numeric($config['category'] ?? null) ? (int) $config['category'] : 0;
        $large = ($config['layout'] ?? 'grid') !== 'list' && (int) ($config['columns'] ?? 3) === 2;
        $image = static::shows($config, 'image');
        $excerpt = static::shows($config, 'excerpt');
        $count = static::count($config);
        $key = implode('|', [$locale, $category, $count, (int) $large, (int) $image, (int) $excerpt]);
        $memo = (array) request()->attributes->get('qalam-sections.posts', []);

        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $dates = app(QalamDate::class);
        $columns = array_values(array_diff(Post::LISTING_COLUMNS, $excerpt ? [] : ['content_html']));

        $query = Locales::scope(Post::query(), $locale)
            ->where('posts.locale', $locale)
            ->select(array_map(fn (string $column) => 'posts.'.$column, $columns))
            ->published()
            ->where('posts.type', Post::TYPE_POST)
            ->where('posts.noindex', false)
            ->when($category > 0, fn (Builder $q) => $q->whereHas('categories', fn (Builder $c) => $c->whereKey($category)))
            ->when($image, fn (Builder $q) => $q->with('featuredMedia'))
            ->latest('published_at')
            ->orderByDesc('posts.id')
            ->limit($count);

        $memo[$key] = $query->get()->map(function (Post $post) use ($image, $excerpt, $large, $dates) {
            $media = $image ? $post->featuredMedia : null;
            [$url, $width, $height] = $media && $media->isImage() ? ImageCardsBlock::mediaImage($media, $large ? 'large' : 'medium') : [null, null, null];

            return [
                'title' => (string) $post->title,
                'url' => ViewData::postUrl($post),
                'excerpt' => ! $excerpt ? '' : (trim((string) $post->excerpt) !== '' ? trim((string) $post->excerpt) : Str::words(ViewData::summaryText($post), 24)),
                'date' => $dates->format($post->published_at),
                'datetime' => $post->published_at?->toDateString(),
                'image' => $url,
                'width' => $width,
                'height' => $height,
            ];
        })->all();

        request()->attributes->set('qalam-sections.posts', $memo);

        return $memo[$key];
    }

    private static function categoryOptions(): array
    {
        $multiple = count((array) config('qalam.locales')) > 1;

        return Category::query()->orderBy('name')->limit(500)->get(['id', 'name', 'locale'])
            ->mapWithKeys(fn (Category $c) => [$c->id => $c->name.($multiple && $c->locale ? ' ('.$c->locale.')' : '')])->all();
    }
}
