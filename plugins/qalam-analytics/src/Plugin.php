<?php

namespace QalamAnalytics;

use App\Core\Settings\Settings;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use QalamAnalytics\Insights\Config as InsightsConfig;
use QalamAnalytics\Insights\Filament\InsightsPage;

class Plugin extends BasePlugin
{
    public const PATTERNS = [
        'ga4' => '/^G-[A-Z0-9]{4,20}$/',
        'gtm' => '/^GTM-[A-Z0-9]{4,12}$/',
        'meta' => '/^\d{6,20}$/',
        'tiktok' => '/^[A-Z0-9]{10,30}$/',
        'snap' => '/^[a-f0-9\-]{20,40}$/i',
    ];

    public function register(): void
    {
        Hooks::filter('head.tags', fn (string $tags) => $tags.$this->tags(), 20);
    }

    public function adminPages(): array
    {
        return [InsightsPage::class];
    }

    /** Takes over the settings of the separate Insights plugin, so deleting that plugin later loses nothing. */
    public function activate(): void
    {
        InsightsConfig::get();
    }

    /** The Google service account key is a secret: the dashboard settings go with this plugin. */
    public function uninstall(): void
    {
        app(Settings::class)->set(InsightsConfig::KEY, null);
    }

    public function id(string $key): ?string
    {
        $value = strtoupper(trim((string) $this->setting($key)));
        $value = $key === 'snap' ? strtolower($value) : $value;

        return preg_match(self::PATTERNS[$key], $value) ? $value : null;
    }

    public function tags(): string
    {
        // Pages whose URL is a secret link (order, booking, newsletter confirm/unsubscribe,
        // password reset) set this attribute; trackers would record the full URL.
        if (request()->attributes->get('qalam.sensitive')) {
            return '';
        }

        $gated = app(PluginManager::class)->isActive('qalam-cookie-consent');
        $out = [];

        if ($id = $this->id('ga4')) {
            $config = $this->setting('anonymize', true) ? ",{allow_google_signals:false,allow_ad_personalization_signals:false}" : '';
            $out[] = $this->script('analytics', $gated, null, '(function(){var s=document.createElement("script");s.async=true;s.src="https://www.googletagmanager.com/gtag/js?id='.$id.'";document.head.appendChild(s);window.dataLayer=window.dataLayer||[];window.gtag=function(){dataLayer.push(arguments)};gtag("js",new Date());gtag("config","'.$id.'"'.$config.');})();');
        }

        if ($id = $this->id('gtm')) {
            $category = $this->setting('gtm_category') === 'marketing' ? 'marketing' : 'analytics';
            $out[] = $this->script($category, $gated, null, '(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer","'.$id.'");');
        }

        if ($id = $this->id('meta')) {
            $out[] = $this->script('marketing', $gated, null, '!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,"script","https://connect.facebook.net/en_US/fbevents.js");fbq("init","'.$id.'");fbq("track","PageView");');
        }

        if ($id = $this->id('tiktok')) {
            $out[] = $this->script('marketing', $gated, null, '!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;ttq._o=ttq._o||{};ttq._o[e]=n||{};var o=d.createElement("script");o.type="text/javascript";o.async=!0;o.src=i+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load("'.$id.'");ttq.page();}(window,document,"ttq");');
        }

        if ($id = $this->id('snap')) {
            $out[] = $this->script('marketing', $gated, null, '(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s="script",r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,"https://sc-static.net/scevent.min.js");snaptr("init","'.$id.'",{});snaptr("track","PAGE_VIEW");');
        }

        return $out === [] ? '' : implode("\n", $out)."\n";
    }

    private function script(string $category, bool $gated, ?string $src, string $code): string
    {
        $type = $gated ? ' type="text/plain" data-qalam-consent="'.$category.'"' : '';

        return '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'"'.$type.'>'.$code.'</script>';
    }
}
