<?php

namespace QalamAds;

use QalamAds\Models\Ad;

final class Renderer
{
    private static function ads(): array
    {
        $request = request();
        $cached = $request->attributes->get('qalam-ads.cache');

        if (! is_array($cached)) {
            $locale = app()->getLocale();
            $cached = Ad::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()->addHour()))
                ->where(fn ($q) => $q->whereNull('locale')->orWhere('locale', $locale))
                ->get()
                ->all();
            $request->attributes->set('qalam-ads.cache', $cached);
        }

        return $cached;
    }

    public static function zone(string $zone, bool $label = true): string
    {
        $ads = array_values(array_filter(self::ads(), fn (Ad $ad) => $ad->zone === $zone));

        return self::slot($ads, $zone, $label);
    }

    public static function single(int $id, bool $label = true): string
    {
        return self::slot(array_values(array_filter(self::ads(), fn (Ad $ad) => $ad->id === $id)), 'single', $label);
    }

    private static function slot(array $ads, string $zone, bool $label): string
    {
        if ($ads === []) {
            return '';
        }

        $json = json_encode(array_map(fn (Ad $ad) => $ad->payload(), $ads), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

        return '<div class="qalam-ad qalam-ad--'.e($zone).'" data-qalam-ad="'.e($json).'"'.($label ? ' data-label="'.e(__('qalam-ads::messages.ad')).'"' : '').'></div>';
    }

    public static function inContent(string $html, int $after): string
    {
        $slot = self::zone('in_content', (bool) app(\App\Plugins\PluginManager::class)->instance('qalam-ads')->setting('label', true));

        if ($slot === '' || $after < 1) {
            return $html;
        }

        $count = 0;
        $position = null;
        $offset = 0;

        while (($found = stripos($html, '</p>', $offset)) !== false) {
            $count++;
            $offset = $found + 4;

            if ($count === $after) {
                $position = $offset;
                break;
            }
        }

        return $position === null ? $html : substr($html, 0, $position).$slot.substr($html, $position);
    }

    public static function runtime(): string
    {
        $plugin = app(\App\Plugins\PluginManager::class)->instance('qalam-ads');

        return view('qalam-ads::runtime', [
            'beacon' => $plugin->setting('count_impressions', true) ? url('/qalam-ads/i') : null,
        ])->render();
    }
}
