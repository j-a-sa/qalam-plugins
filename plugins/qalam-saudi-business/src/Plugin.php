<?php

namespace QalamSaudiBusiness;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use QalamSaudiBusiness\Blocks\BusinessBlock;
use QalamSaudiBusiness\Filament\BusinessPage;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('business.currency', fn (string $code) => Config::currency() ?? $code);
        Hooks::filter('business.vat', fn (array $vat) => Config::vat() ?? $vat);
        Hooks::filter('qalam-seo.organization', fn (array $org) => Config::get()['schema'] ? Business::current()->schema($org) : $org);
        Hooks::filter('head.tags', fn (string $tags, array $seo = []) => $tags.$this->standaloneSchema(), 35);
        Hooks::filter('theme.footer', fn (string $html) => $html.$this->footer(), 60);
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html));
    }

    public function adminPages(): array
    {
        return [BusinessPage::class];
    }

    public function editorBlocks(): array
    {
        return [BusinessBlock::class];
    }

    public function standaloneSchema(): string
    {
        if (! Config::get()['schema'] || app(PluginManager::class)->isActive('qalam-seo') || request()->path() !== '/') {
            return '';
        }

        $title = qalam_setting('general.site_title', config('app.name'));
        $org = Business::current()->schema([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => url('/').'#organization',
            'name' => is_array($title) ? (string) reset($title) : (string) $title,
            'url' => url('/'),
        ]);

        return count($org) > 5 ? '<script type="application/ld+json">'.json_encode($org, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).'</script>' : '';
    }

    public function footer(): string
    {
        $config = Config::get();
        $business = Business::current();
        $items = array_intersect_key($business->items(), array_flip((array) $config['footer_items']));
        $badges = $config['badges'] ? array_values(array_filter($business->badges(), fn (array $badge) => ! isset($items[$badge['key']]))) : [];

        if (! $config['footer'] || ($items === [] && $badges === [])) {
            return '';
        }

        return view('qalam-saudi-business::footer', ['items' => $items, 'badges' => $badges])->render();
    }

    public function card(string $variant = 'full'): string
    {
        $business = Business::current();
        $keys = match ($variant) {
            'address' => ['address', 'short_address'],
            'legal' => ['legal_name', 'cr', 'freelance', 'vat'],
            'badges' => [],
            default => array_keys($business->items()),
        };
        $items = array_intersect_key($business->items(), array_flip($keys));
        $badges = in_array($variant, ['full', 'badges'], true) ? $business->badges() : [];

        if ($items === [] && $badges === []) {
            return '';
        }

        return view('qalam-saudi-business::card', ['items' => $items, 'badges' => $badges, 'map' => $variant !== 'legal' ? $business->mapUrl() : null])->render();
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-business')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-business="([a-z]*)"[^>]*></div>~', fn (array $m) => $this->card($m[1] ?: 'full'), $html);
    }
}
