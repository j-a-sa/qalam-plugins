<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'primary_label' => $t('hero.primary'),
        'primary_url' => '#start',
        'secondary_label' => $t('hero.secondary'),
        'secondary_url' => '#features',
        'layout' => 'center',
        'heading_size' => 'lg',
        'spacing_top' => 'none',
    ] + Library::SOFT),
    Library::section('stats', [
        'items' => Library::items($t('stats.items')),
        'spacing_bottom' => 'sm',
    ]),
    Library::section('features', [
        'heading' => $t('features.heading'),
        'intro' => $t('features.intro'),
        'columns' => 3,
        'items' => Library::items($t('features.items'), [['icon' => '⚡'], ['icon' => '🎯'], ['icon' => '🔒'], ['icon' => '📈'], ['icon' => '🤝'], ['icon' => '💬']]),
        'anchor' => 'features',
        'animation' => 'up',
    ]),
    Library::section('steps', [
        'heading' => $t('steps.heading'),
        'intro' => $t('steps.intro'),
        'items' => Library::items($t('steps.items')),
    ] + Library::SOFT),
    Library::section('icon-list', [
        'heading' => $t('reasons.heading'),
        'columns' => 2,
        'items' => Library::items($t('reasons.items'), [['icon' => 'check-circle'], ['icon' => 'clock'], ['icon' => 'shield'], ['icon' => 'thumbs-up']]),
        'content_width' => 'wide',
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => '/',
        'secondary_label' => $t('cta.secondary'),
        'secondary_url' => '/',
        'anchor' => 'start',
        'spacing_bottom' => 'none',
    ] + Library::DARK),
];
