<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'primary_label' => $t('hero.primary'),
        'primary_url' => '#work',
        'layout' => 'center',
        'heading_size' => 'lg',
        'heading_font' => 'serif',
        'spacing_top' => 'none',
    ] + Library::SOFT),
    Library::section('features', [
        'heading' => $t('work.heading'),
        'intro' => $t('work.intro'),
        'columns' => 3,
        'items' => Library::items($t('work.items'), [['icon' => '🏛️'], ['icon' => '🛍️'], ['icon' => '📰'], ['icon' => '🍽️'], ['icon' => '🏥'], ['icon' => '✈️']]),
        'anchor' => 'work',
        'text_align' => 'start',
        'animation' => 'up',
    ]),
    Library::section('stats', [
        'items' => Library::items($t('stats.items')),
    ] + Library::DARK),
    Library::section('icon-list', [
        'heading' => $t('voices.heading'),
        'columns' => 2,
        'items' => Library::items($t('voices.items'), [['icon' => 'chat'], ['icon' => 'chat'], ['icon' => 'chat'], ['icon' => 'chat']]),
        'content_width' => 'wide',
    ]),
    Library::section('steps', [
        'heading' => $t('process.heading'),
        'items' => Library::items($t('process.items')),
    ] + Library::SOFT),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => '/',
        'padding' => 'lg',
        'border' => 'accent',
        'radius' => 'lg',
    ]),
];
