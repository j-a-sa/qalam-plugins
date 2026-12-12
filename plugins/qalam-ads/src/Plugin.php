<?php

namespace QalamAds;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamAds\Adsense\Blocks\AdUnitBlock;
use QalamAds\Adsense\Config as AdsenseConfig;
use QalamAds\Adsense\Filament\AdsensePage;
use QalamAds\Adsense\Integration;
use QalamAds\Blocks\AdBlock;
use QalamAds\Filament\Resources\Ads\AdResource;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        $label = fn () => (bool) $this->setting('label', true);

        Hooks::filter('theme.before_main', fn (string $html) => $html.Renderer::zone('top', $label()), 40);
        Hooks::filter('theme.before_content', fn (string $html) => $html.Renderer::zone('before_content', $label()), 40);
        Hooks::filter('theme.after_content', fn (string $html) => Renderer::zone('after_content', $label()).$html, 10);
        Hooks::filter('theme.footer', fn (string $html) => Renderer::zone('footer', $label()).$html, 5);
        Hooks::filter('theme.body_end', fn (string $html) => $html.Renderer::runtime(), 90);
        Hooks::filter('post.content', fn (string $html, $post = null) => $this->content($html, $post), 30);
        Integration::register();
    }

    /** Takes over the settings of the separate AdSense plugin, so deleting that plugin later loses nothing. */
    public function activate(): void
    {
        AdsenseConfig::get();
    }

    /** AdSense settings are kept under their own key, which goes with this plugin. */
    public function uninstall(): void
    {
        app(Settings::class)->set(AdsenseConfig::KEY, null);
    }

    public function adminPages(): array
    {
        return [AdsensePage::class];
    }

    public function adminResources(): array
    {
        return [AdResource::class];
    }

    public function editorBlocks(): array
    {
        return [AdBlock::class, AdUnitBlock::class];
    }

    public function content(string $html, mixed $post): string
    {
        if (str_contains($html, 'data-qalam-ad-slot')) {
            $html = (string) preg_replace_callback('~<div[^>]*data-qalam-ad-slot="(zone|ad):([a-z_0-9]+)"[^>]*></div>~', fn (array $m) => $m[1] === 'ad'
                ? Renderer::single((int) $m[2], (bool) $this->setting('label', true))
                : Renderer::zone($m[2], (bool) $this->setting('label', true)), $html);
        }

        if ($post instanceof Post && $post->type === Post::TYPE_POST) {
            $html = Renderer::inContent($html, (int) $this->setting('in_content_after', 3));
        }

        return $html;
    }
}
