<?php

use QalamSections\Templates\Library;

return fn (Closure $t): array => [
    Library::section('hero', [
        'eyebrow' => $t('hero.eyebrow'),
        'heading' => $t('hero.heading'),
        'text' => $t('hero.text'),
        'primary_label' => $t('hero.primary'),
        'primary_url' => '#order',
        'secondary_label' => $t('hero.secondary'),
        'secondary_url' => '#details',
        'layout' => 'center',
        'heading_size' => 'xl',
        'spacing_top' => 'none',
    ] + Library::DARK),
    Library::section('features', [
        'heading' => $t('features.heading'),
        'intro' => $t('features.intro'),
        'columns' => 4,
        'items' => Library::items($t('features.items'), [['icon' => '🚀'], ['icon' => '✨'], ['icon' => '🔋'], ['icon' => '🛡️']]),
        'anchor' => 'details',
        'animation' => 'up',
    ]),
    Library::section('tabs', [
        'heading' => $t('tabs.heading'),
        'orientation' => 'horizontal',
        'tabs' => Library::items($t('tabs.items')),
        'content_width' => 'narrow',
    ] + Library::SOFT),
    Library::section('stats', [
        'heading' => $t('stats.heading'),
        'items' => Library::items($t('stats.items')),
    ]),
    Library::section('countdown', [
        'heading' => $t('offer.heading'),
        'text' => $t('offer.text'),
        'target' => now()->addDays(14)->startOfHour()->format('Y-m-d H:i'),
        'expired' => 'message',
        'expired_text' => $t('offer.expired'),
        'padding' => 'lg',
        'border' => 'accent',
        'radius' => 'lg',
    ]),
    Library::section('pricing', [
        'heading' => $t('pricing.heading'),
        'intro' => $t('pricing.intro'),
        'plans' => Library::items($t('pricing.plans'), [['button_url' => '/', 'featured' => false], ['button_url' => '/', 'featured' => true]]),
        'anchor' => 'order',
    ]),
    Library::section('cta', [
        'heading' => $t('cta.heading'),
        'text' => $t('cta.text'),
        'primary_label' => $t('cta.primary'),
        'primary_url' => '#order',
        'spacing_bottom' => 'none',
    ] + Library::SOFT),
];
