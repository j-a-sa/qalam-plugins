<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'layout' => 'center',
        'spacing_top' => 'none',
    ] + Library::SOFT),
    Library::section('icon-list', [
        'columns' => 2,
        'items' => Library::items($t('ways.items'), [
            ['icon' => 'phone', 'url' => 'tel:+966500000000'],
            ['icon' => 'mail', 'url' => 'mailto:info@example.com'],
            ['icon' => 'location'],
            ['icon' => 'clock'],
        ]),
        'padding' => 'lg',
        'border' => 'thin',
        'radius' => 'lg',
        'shadow' => 'sm',
    ]),
    Library::section('map', [
        'heading' => $t('map.heading'),
        'lat' => '24.7136',
        'lng' => '46.6753',
        'zoom' => 14,
        'address' => $t('map.address'),
        'height' => 'md',
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => 'tel:+966500000000',
        'secondary_label' => $t('cta.secondary'),
        'secondary_url' => 'mailto:info@example.com',
        'spacing_bottom' => 'none',
    ] + Library::DARK),
];
