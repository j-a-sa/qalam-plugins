<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'primary_label' => $t('hero.primary'),
        'primary_url' => '#register',
        'secondary_label' => $t('hero.secondary'),
        'secondary_url' => '#schedule',
        'layout' => 'center',
        'heading_size' => 'lg',
        'spacing_top' => 'none',
    ] + Library::DARK),
    Library::section('countdown', [
        'heading' => $t('countdown.heading'),
        'target' => now()->addDays(45)->startOfHour()->format('Y-m-d H:i'),
        'expired' => 'message',
        'expired_text' => $t('countdown.expired'),
        'spacing_bottom' => 'sm',
    ]),
    Library::section('icon-list', [
        'columns' => 3,
        'items' => Library::items($t('details.items'), [['icon' => 'calendar'], ['icon' => 'location'], ['icon' => 'users']]),
        'padding' => 'md',
        'border' => 'thin',
        'radius' => 'lg',
    ]),
    Library::section('tabs', [
        'heading' => $t('schedule.heading'),
        'orientation' => 'horizontal',
        'tabs' => Library::items($t('schedule.items')),
        'anchor' => 'schedule',
    ] + Library::SOFT),
    Library::section('features', [
        'heading' => $t('speakers.heading'),
        'intro' => $t('speakers.intro'),
        'columns' => 4,
        'items' => Library::items($t('speakers.items'), [['icon' => '🎤'], ['icon' => '🎤'], ['icon' => '🎤'], ['icon' => '🎤']]),
        'animation' => 'up',
    ]),
    Library::section('pricing', [
        'heading' => $t('tickets.heading'),
        'intro' => $t('tickets.intro'),
        'plans' => Library::items($t('tickets.plans'), [['button_url' => '/', 'featured' => false], ['button_url' => '/', 'featured' => true], ['button_url' => '/', 'featured' => false]]),
        'anchor' => 'register',
    ]),
    Library::section('map', [
        'heading' => $t('venue.heading'),
        'lat' => '24.7136',
        'lng' => '46.6753',
        'zoom' => 14,
        'address' => $t('venue.address'),
        'height' => 'md',
        'spacing_bottom' => 'none',
    ]),
];
