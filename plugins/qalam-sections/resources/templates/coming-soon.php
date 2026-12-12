<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('countdown', [
        'heading' => $t('countdown.heading'),
        'text' => $t('countdown.text'),
        'target' => now()->addDays(30)->startOfHour()->format('Y-m-d H:i'),
        'expired' => 'message',
        'expired_text' => $t('countdown.expired'),
        'button_label' => $t('countdown.button'),
        'button_url' => 'mailto:info@example.com',
        'heading_size' => 'xl',
        'spacing_top' => 'none',
    ] + Library::DARK),
    Library::section('features', [
        'heading' => $t('features.heading'),
        'columns' => 3,
        'items' => Library::items($t('features.items'), [['icon' => '✨'], ['icon' => '⚡'], ['icon' => '🎁']]),
        'animation' => 'fade',
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => 'mailto:info@example.com',
        'spacing_bottom' => 'none',
    ] + Library::SOFT),
];
