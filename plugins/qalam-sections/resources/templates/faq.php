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
    Library::section('accordion', [
        'first_open' => true,
        'single' => true,
        'items' => Library::items($t('questions.items')),
    ]),
    Library::section('icon-list', [
        'heading' => $t('help.heading'),
        'intro' => $t('help.intro'),
        'columns' => 3,
        'items' => Library::items($t('help.items'), [
            ['icon' => 'chat', 'url' => '/'],
            ['icon' => 'mail', 'url' => 'mailto:info@example.com'],
            ['icon' => 'phone', 'url' => 'tel:+966500000000'],
        ]),
        'spacing_bottom' => 'none',
    ] + Library::SOFT),
];
