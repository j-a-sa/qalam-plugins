<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'layout' => 'center',
        'heading_size' => 'lg',
        'spacing_top' => 'none',
    ] + Library::SOFT),
    Library::section('steps', [
        'heading' => $t('next.heading'),
        'items' => Library::items($t('next.items')),
        'animation' => 'up',
    ]),
    Library::section('icon-list', [
        'heading' => $t('meanwhile.heading'),
        'columns' => 3,
        'items' => Library::items($t('meanwhile.items'), [['icon' => 'book', 'url' => '/'], ['icon' => 'info', 'url' => '/'], ['icon' => 'chat', 'url' => '/']]),
        'padding' => 'md',
        'border' => 'thin',
        'radius' => 'lg',
    ]),
    Library::section('buttons', [
        'align' => 'center',
        'buttons' => [
            ['label' => $t('buttons.home'), 'url' => '/', 'style' => 'primary', 'new_tab' => false],
            ['label' => $t('buttons.contact'), 'url' => 'mailto:info@example.com', 'style' => 'outline', 'new_tab' => false],
        ],
    ]),
];
