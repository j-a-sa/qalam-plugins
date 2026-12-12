<?php

namespace QalamAds\Adsense;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;

/** Google AdSense inside Qalam Ads: script, units, zones and in-article placement (formerly the qalam-adsense plugin). */
final class Integration
{
    public static function register(): void
    {
        Hooks::filter('head.tags', fn (string $tags) => $tags.self::head(), 40);
        Hooks::filter('theme.before_main', fn (string $html) => $html.Render::zone('top'), 45);
        Hooks::filter('theme.before_content', fn (string $html) => $html.Render::zone('before_content'), 45);
        Hooks::filter('theme.after_content', fn (string $html) => Render::zone('after_content').$html, 15);
        Hooks::filter('theme.footer', fn (string $html) => Render::zone('footer').$html, 6);
        Hooks::filter('post.content', fn (string $html, $post = null) => self::content($html, $post), 35);
    }

    public static function head(): string
    {
        $publisher = Config::publisher();

        if (! $publisher || ! Render::active()) {
            return '';
        }

        $config = Config::get();
        $hasUnits = collect((array) $config['units'])->contains(fn ($u) => is_array($u) && preg_match('/^\d{6,15}$/', (string) ($u['slot'] ?? '')));

        if (! $config['auto_ads'] && ! $hasUnits) {
            return '';
        }

        $gated = app(PluginManager::class)->isActive('qalam-cookie-consent');
        $src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-'.$publisher;

        return '<meta name="google-adsense-account" content="ca-'.e($publisher).'">'."\n"
            .'<script nonce="'.e(\App\Core\Security\Csp::nonce()).'"'.($gated ? ' id="qalam-adsense-js" type="text/plain" data-qalam-consent="marketing"' : '').' async src="'.e($src).'" crossorigin="anonymous"></script>'."\n"
            .($gated ? self::consentLoader() : '');
    }

    /**
     * Loads the gated AdSense script itself once marketing consent exists, so ads do not
     * depend on the consent banner's own activation (missing body hook, older consent
     * plugin that only stores offered categories, consent given in another tab).
     */
    public static function consentLoader(?bool $marketingOffered = null): string
    {
        $marketingOffered ??= self::marketingOffered();

        // With the consent plugin's has() the decision is has("marketing") alone. Only an
        // older consent plugin without has() falls back to reading the stored state, and an
        // implicit grant (no "marketing" key) counts only when Marketing is not offered.
        return '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){var mo='.($marketingOffered ? 'true' : 'false').';function go(){var o=document.getElementById("qalam-adsense-js"),c=window.qalamConsent;if(!o||o.type!=="text/plain")return;'
            .'if(c&&typeof c.has==="function"){if(!c.has("marketing"))return}'
            .'else{var s=c&&c.state,off=c&&Array.isArray(c.offered)?c.offered.indexOf("marketing")>=0:mo;if(!s||!(s.all===true||s.marketing===true||(!off&&s.marketing===undefined&&Object.keys(s).some(function(k){return s[k]===true&&k!=="necessary"&&k!=="all"}))))return}'
            .'var n=document.createElement("script");n.async=true;n.src=o.getAttribute("src");n.crossOrigin="anonymous";o.parentNode.replaceChild(n,o)}'
            .'document.addEventListener("qalam:consent",go);if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",go)}else{go()}})();</script>'."\n";
    }

    /** Whether the consent banner offers the Marketing category (its default is yes). */
    public static function marketingOffered(): bool
    {
        try {
            $settings = app(\App\Core\Settings\Settings::class)->get('plugin.qalam-cookie-consent', []);

            return ! is_array($settings) || ! array_key_exists('marketing', $settings) || (bool) $settings['marketing'];
        } catch (\Throwable) {
            return true;
        }
    }

    public static function content(string $html, mixed $post): string
    {
        if (str_contains($html, 'data-qalam-adsense')) {
            $html = (string) preg_replace_callback('~<div[^>]*data-qalam-adsense="([a-z0-9\-]+)"[^>]*></div>~', fn (array $m) => Render::unit($m[1]), $html);
        }

        if ($post instanceof Post && $post->type === Post::TYPE_POST) {
            $unit = Render::zone('in_content');
            $after = max(1, (int) Config::get()['in_content_after']);

            if ($unit !== '') {
                $offset = 0;

                for ($i = 0; $i < $after; $i++) {
                    $found = stripos($html, '</p>', $offset);

                    if ($found === false) {
                        return $html;
                    }

                    $offset = $found + 4;
                }

                $html = substr($html, 0, $offset).$unit.substr($html, $offset);
            }
        }

        return $html;
    }
}
