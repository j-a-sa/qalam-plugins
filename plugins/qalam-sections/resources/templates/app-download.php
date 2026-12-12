<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'primary_label' => $t('hero.primary'),
        'primary_url' => '#download',
        'secondary_label' => $t('hero.secondary'),
        'secondary_url' => '#download',
        'layout' => 'center',
        'heading_size' => 'lg',
        'spacing_top' => 'none',
    ] + Library::SOFT),
    Library::section('features', [
        'heading' => $t('features.heading'),
        'columns' => 3,
        'items' => Library::items($t('features.items'), [['icon' => '📱'], ['icon' => '🔔'], ['icon' => '☁️']]),
        'animation' => 'up',
    ]),
    Library::section('steps', [
        'heading' => $t('steps.heading'),
        'items' => Library::items($t('steps.items')),
    ] + Library::SOFT),
    Library::section('icon-list', [
        'heading' => $t('trust.heading'),
        'columns' => 2,
        'items' => Library::items($t('trust.items'), [['icon' => 'lock'], ['icon' => 'wifi'], ['icon' => 'zap'], ['icon' => 'smile']]),
        'content_width' => 'wide',
    ]),
    Library::section('stats', [
        'items' => Library::items($t('stats.items')),
        'padding' => 'md',
        'border' => 'thin',
        'radius' => 'lg',
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => '/',
        'secondary_label' => $t('cta.secondary'),
        'secondary_url' => '/',
        'anchor' => 'download',
        'spacing_bottom' => 'none',
    ] + Library::DARK),
];
