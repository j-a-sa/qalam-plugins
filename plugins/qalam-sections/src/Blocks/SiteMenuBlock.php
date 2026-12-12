<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Themes\ViewData;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Storage;
use QalamSections\Section;
use QalamSections\Style;
use Throwable;

/**
 * The site's own menu (a theme menu location) with the site name or logo and a mobile toggle,
 * so a saved section used as the site header can carry the navigation. Saved as a placeholder
 * and built when the page is viewed, in the visitor's language.
 */
class SiteMenuBlock extends SectionBlock
{
    public const PLACEHOLDER = 'data-qalam-section-menu';

    public const MAX_DEPTH = 2;

    private const KEYS = ['location', 'brand', 'align', 'background', 'tone', 'full_width', 'anchor', 'spacing_top', 'spacing_bottom', 'hide_mobile', 'hide_tablet', 'hide_desktop', 'css_class', ...Style::KEYS];

    private static int $count = 0;

    public static function name(): string
    {
        return 'site-menu';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    public static function getLabel(): string
    {
        return __('qalam-sections::site.menu_block');
    }

    protected static function fields(): array
    {
        $s = fn (string $key) => __('qalam-sections::site.'.$key);

        return [
            Grid::make(3)->schema([
                Radio::make('location')->label($s('menu_location'))
                    ->options(collect(Menu::LOCATIONS)->mapWithKeys(fn (string $l) => [$l => $s('locations.'.$l)])->all())
                    ->default('primary')->in(Menu::LOCATIONS),
                Toggle::make('brand')->label($s('menu_brand'))->helperText($s('menu_brand_help'))->default(true)->inline(false),
                Radio::make('align')->label(static::t('align'))
                    ->options(['start' => static::t('start'), 'center' => static::t('center'), 'end' => static::t('end')])
                    ->default('end')->in(['start', 'center', 'end']),
            ]),
        ];
    }

    public static function toHtml(array $config, array $data): string
    {
        $settings = array_intersect_key($config, array_flip(self::KEYS));

        return '<div '.self::PLACEHOLDER.'="'.base64_encode((string) json_encode($settings, JSON_UNESCAPED_UNICODE)).'" hidden></div>';
    }

    public static function toPreviewHtml(array $config): string
    {
        return Section::styles().static::menu($config);
    }

    /** Replaces menu placeholders with the menu as it stands now, in the current language. */
    public static function expand(string $html): string
    {
        if (! str_contains($html, self::PLACEHOLDER)) {
            return $html;
        }

        return (string) preg_replace_callback('~<div '.self::PLACEHOLDER.'="([A-Za-z0-9+/=]*)"[^>]*></div>~', function (array $m) {
            $config = json_decode((string) base64_decode($m[1], true), true);

            return is_array($config) ? static::menu($config) : '';
        }, $html);
    }

    public static function menu(array $config): string
    {
        $location = in_array($config['location'] ?? null, Menu::LOCATIONS, true) ? $config['location'] : 'primary';
        $align = in_array($config['align'] ?? null, ['start', 'center', 'end'], true) ? $config['align'] : 'end';
        $identity = SiteIdentity::get();

        return Section::render(static::name(), [
            '_items' => static::items($location),
            '_align' => $align,
            '_brand' => ($config['brand'] ?? true) ? ['title' => $identity['title'], 'logo' => static::logo(), 'url' => ViewData::link('/')] : null,
            '_menu' => 'qs-menu-'.(++self::$count),
            '_label' => __('qalam-sections::site.menu_label'),
        ] + $config);
    }

    /**
     * Items of the menu at a location, in the current language (or the default language when it has
     * none), without items whose page or post is not published.
     *
     * @return list<array{label: string, url: string, target: ?string, active: bool, children: list<array>}>
     */
    public static function items(string $location): array
    {
        try {
            $menu = Menu::query()->where('location', $location)->where('locale', app()->getLocale())->first()
                ?? Menu::query()->where('location', $location)->where('locale', app(Settings::class)->get('general.default_locale', config('app.locale')))->first();
        } catch (Throwable $e) {
            report($e);
            $menu = null;
        }

        if (! $menu) {
            return [];
        }

        $current = rtrim(url()->current(), '/');
        $map = function (MenuItem $item, int $depth) use (&$map, $current): array {
            $url = $item->href();

            return [
                'label' => $item->displayLabel(),
                'url' => $url,
                'target' => $item->open_new_tab ? '_blank' : null,
                'active' => rtrim($url, '/') === $current,
                'children' => $depth < self::MAX_DEPTH
                    ? $item->children->filter(fn (MenuItem $child) => $child->hasTarget())->map(fn (MenuItem $child) => $map($child, $depth + 1))->values()->all()
                    : [],
            ];
        };

        return $menu->tree(publishedOnly: true)->filter(fn (MenuItem $item) => $item->hasTarget())->map(fn (MenuItem $item) => $map($item, 1))->values()->all();
    }

    private static function logo(): ?string
    {
        $path = app(Settings::class)->get('general.logo');

        return is_string($path) && $path !== '' ? Storage::disk('uploads')->url($path) : null;
    }
}
