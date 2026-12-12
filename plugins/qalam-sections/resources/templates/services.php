<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'primary_label' => $t('hero.primary'),
        'primary_url' => '#request',
        'layout' => 'center',
        'spacing_top' => 'none',
    ] + Library::SOFT),
    Library::section('features', [
        'heading' => $t('services.heading'),
        'intro' => $t('services.intro'),
        'columns' => 3,
        'items' => Library::items($t('services.items'), [['icon' => '🧩'], ['icon' => '🎨'], ['icon' => '💻'], ['icon' => '📣'], ['icon' => '🛠️'], ['icon' => '🎓']]),
        'animation' => 'up',
    ]),
    Library::section('steps', [
        'heading' => $t('process.heading'),
        'intro' => $t('process.intro'),
        'items' => Library::items($t('process.items')),
    ] + Library::SOFT),
    Library::section('icon-list', [
        'heading' => $t('why.heading'),
        'columns' => 2,
        'items' => Library::items($t('why.items'), [['icon' => 'award'], ['icon' => 'clock'], ['icon' => 'tag'], ['icon' => 'chat']]),
        'content_width' => 'wide',
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => '/',
        'secondary_label' => $t('cta.secondary'),
        'secondary_url' => 'tel:+966500000000',
        'anchor' => 'request',
        'spacing_bottom' => 'none',
    ] + Library::DARK),
];
