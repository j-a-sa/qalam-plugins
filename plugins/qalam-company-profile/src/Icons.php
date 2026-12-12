<?php

namespace QalamCompanyProfile;

/**
 * Icons for service and feature cards: a fixed list from the heroicons set that ships with
 * Qalam (through Filament). Only names on this list are ever read from disk.
 */
final class Icons
{
    public const NAMES = [
        'bolt', 'wrench-screwdriver', 'cog-6-tooth', 'light-bulb', 'shield-check', 'check-badge',
        'users', 'user-group', 'briefcase', 'building-office-2', 'home-modern', 'truck',
        'chart-bar', 'currency-dollar', 'scale', 'trophy', 'star', 'sparkles',
        'rocket-launch', 'globe-alt', 'wifi', 'cpu-chip', 'code-bracket', 'device-phone-mobile',
        'paint-brush', 'camera', 'megaphone', 'chat-bubble-left-right', 'document-text', 'academic-cap',
        'beaker', 'fire', 'sun', 'heart', 'hand-raised', 'clock',
        'map-pin', 'shopping-cart', 'puzzle-piece', 'cube',
    ];

    public static function svg(mixed $name): string
    {
        if (! is_string($name) || ! in_array($name, self::NAMES, true)) {
            return '';
        }

        $file = base_path('vendor/blade-ui-kit/blade-heroicons/resources/svg/o-'.$name.'.svg');

        return is_file($file) ? trim((string) file_get_contents($file)) : '';
    }

    /** @return array<string, string> icon name => HTML label with a preview, for the admin select */
    public static function options(): array
    {
        $options = [];

        foreach (self::NAMES as $name) {
            $options[$name] = '<span style="display:inline-flex;align-items:center;gap:.5rem"><span style="width:1.25rem;height:1.25rem;display:inline-block">'
                .self::svg($name).'</span>'.e(__('qalam-company-profile::messages.icons.'.$name)).'</span>';
        }

        return $options;
    }
}
