<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'layout' => 'center',
        'spacing_top' => 'none',
        'spacing_bottom' => 'sm',
    ] + Library::SOFT),
    Library::section('pricing', [
        'plans' => Library::items($t('plans.items'), [['button_url' => '/', 'featured' => false], ['button_url' => '/', 'featured' => true], ['button_url' => '/', 'featured' => false]]),
        'anchor' => 'plans',
    ]),
    Library::section('comparison', [
        'heading' => $t('compare.heading'),
        'feature_label' => $t('compare.feature'),
        'highlight' => '2',
        'columns' => Library::items($t('compare.columns')),
        'rows' => Library::items($t('compare.rows')),
    ]),
    Library::section('icon-list', [
        'heading' => $t('included.heading'),
        'intro' => $t('included.intro'),
        'columns' => 3,
        'items' => Library::items($t('included.items'), [['icon' => 'shield'], ['icon' => 'chat'], ['icon' => 'zap'], ['icon' => 'lock'], ['icon' => 'gift'], ['icon' => 'globe']]),
        'animation' => 'fade',
    ] + Library::SOFT),
    Library::section('accordion', [
        'heading' => $t('questions.heading'),
        'first_open' => true,
        'single' => true,
        'items' => Library::items($t('questions.items')),
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => '#plans',
        'secondary_label' => $t('cta.secondary'),
        'secondary_url' => '/',
        'spacing_bottom' => 'none',
    ] + Library::DARK),
];
