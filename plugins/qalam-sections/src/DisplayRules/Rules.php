<?php

namespace QalamSections\DisplayRules;

use App\Plugins\PluginManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

final class Rules
{
    public const DEVICES = ['mobile', 'tablet', 'desktop'];

    public const HIDE_CSS = '@media (max-width:640px){.qdr-hide-mobile{display:none!important}}@media (min-width:641px) and (max-width:1024px){.qdr-hide-tablet{display:none!important}}@media (min-width:1025px){.qdr-hide-desktop{display:none!important}}';

    public static function encode(array $config): string
    {
        return encrypt(json_encode([
            'html' => self::sanitize((string) ($config['content'] ?? '')),
            'devices' => array_values(array_intersect((array) ($config['devices'] ?? []), self::DEVICES)),
            'audience' => in_array($config['audience'] ?? null, ['everyone', 'visitors', 'members'], true) ? $config['audience'] : 'everyone',
            'plans' => array_values(array_map('intval', (array) ($config['plans'] ?? []))),
            'locales' => array_values(array_filter((array) ($config['locales'] ?? []))),
            'from' => self::timestamp($config['starts_at'] ?? null),
            'to' => self::timestamp($config['ends_at'] ?? null),
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-rule')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-rule="([^"]+)"[^>]*></div>~', function (array $m) {
            try {
                $rule = json_decode(decrypt(html_entity_decode($m[1], ENT_QUOTES)), true, 8, JSON_THROW_ON_ERROR);
            } catch (Throwable $e) {
                report($e);

                return '';
            }

            return self::render($rule);
        }, $html);
    }

    public static function render(array $rule): string
    {
        $now = now()->getTimestamp();

        if (! empty($rule['to']) && $rule['to'] <= $now) {
            return '';
        }

        if (! empty($rule['from']) && $rule['from'] > $now + 3600) {
            return '';
        }

        if (! empty($rule['locales']) && ! in_array(app()->getLocale(), $rule['locales'], true)) {
            return '';
        }

        if (! self::audience((string) ($rule['audience'] ?? 'everyone'), (array) ($rule['plans'] ?? []))) {
            return '';
        }

        $devices = (array) ($rule['devices'] ?? []);
        $classes = ['qalam-rule'];

        if ($devices !== [] && count($devices) < 3) {
            foreach (array_diff(self::DEVICES, $devices) as $hidden) {
                $classes[] = 'qdr-hide-'.$hidden;
            }
        }

        $attrs = ' class="'.implode(' ', $classes).'"';

        if (! empty($rule['from']) || ! empty($rule['to'])) {
            $attrs .= ' data-qdr-from="'.(int) ($rule['from'] ?? 0).'" data-qdr-to="'.(int) ($rule['to'] ?? 0).'"';
        }

        return '<div'.$attrs.'>'.self::sanitize((string) ($rule['html'] ?? '')).'</div>';
    }

    /**
     * Custom block output is spliced in after Filament sanitizes the editor HTML,
     * so the rule body must be cleaned here (the Livewire payload is editable).
     */
    public static function sanitize(string $html): string
    {
        if ($html === '') {
            return '';
        }

        if (Str::hasMacro('sanitizeHtml')) {
            $html = Str::sanitizeHtml($html);
        } else {
            $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><a><h2><h3><h4><ul><ol><li><blockquote><span><div>');
        }

        // Defence in depth, inside every tag whatever the sanitizer did: drop event handlers,
        // inline styles and script-like URLs. Attribute names count after whitespace, a quote
        // or "/" (e.g. <img/onerror=..>, <a href="x"onclick=..>).
        return (string) preg_replace_callback('~<[a-z][^\s>/]*(?:"[^"]*"|\'[^\']*\'|[^\'">])*>~i', fn (array $tag) => self::cleanTag($tag[0]), $html);
    }

    private static function cleanTag(string $tag): string
    {
        $boundary = '(?:\s+|(?<=["\'/]))';
        $value = '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)';

        $tag = (string) preg_replace('~'.$boundary.'(?:on[a-z]+|style)'.$value.'~i', ' ', $tag);
        // Bare attributes left without a value (e.g. a lone "style") are harmless.

        return (string) preg_replace_callback('~'.$boundary.'(href|src|action|formaction|xlink:href)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', function (array $m) {
            $value = html_entity_decode(($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? '').($m[5] ?? ''), ENT_QUOTES | ENT_HTML5);
            $plain = strtolower((string) preg_replace('~[\x00-\x20]+~', '', $value));

            return preg_match('~^(javascript|vbscript|data):~', $plain) ? ' ' : $m[0];
        }, $tag);
    }

    public static function audience(string $audience, array $plans): bool
    {
        if ($audience === 'everyone') {
            return true;
        }

        $member = null;

        if (app(PluginManager::class)->isActive('qalam-memberships') && class_exists(\QalamMemberships\Access::class)) {
            $member = \QalamMemberships\Access::member();
        }

        if ($member) {
            request()->attributes->set('qalam.no_cache', true);
        }

        if ($audience === 'visitors') {
            return $member === null;
        }

        if (! $member || ! $member->isActive()) {
            return false;
        }

        $plans = array_values(array_filter(array_map('intval', $plans)));

        return $plans === [] || in_array((int) $member->plan_id, $plans, true);
    }

    public static function assets(): string
    {
        return '<style>'.self::HIDE_CSS.'</style>'
            .'<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){var n=Date.now()/1000;document.querySelectorAll("[data-qdr-from]").forEach(function(e){var f=+e.getAttribute("data-qdr-from"),t=+e.getAttribute("data-qdr-to");if((f&&f>n)||(t&&t<=n))e.remove();});})();</script>';
    }

    private static function timestamp(mixed $value): ?int
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value, (string) qalam_setting('datetime.timezone', 'Asia/Riyadh'))->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }
}
