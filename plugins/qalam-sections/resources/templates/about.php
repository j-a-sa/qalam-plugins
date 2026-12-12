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
    Library::section('features', [
        'columns' => 3,
        'items' => Library::items($t('pillars.items'), [['icon' => '🧭'], ['icon' => '🌱'], ['icon' => '💎']]),
    ]),
    Library::section('stats', [
        'heading' => $t('stats.heading'),
        'items' => Library::items($t('stats.items')),
    ] + Library::DARK),
    Library::section('timeline', [
        'heading' => $t('story.heading'),
        'intro' => $t('story.intro'),
        'items' => Library::items($t('story.items')),
        'animation' => 'up',
    ]),
    Library::section('team', [
        'heading' => $t('team.heading'),
        'intro' => $t('team.intro'),
        'columns' => 4,
        'members' => Library::items($t('team.members')),
    ]),
    Library::section('icon-list', [
        'heading' => $t('values.heading'),
        'columns' => 2,
        'items' => Library::items($t('values.items'), [['icon' => 'heart'], ['icon' => 'award'], ['icon' => 'users'], ['icon' => 'shield']]),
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
