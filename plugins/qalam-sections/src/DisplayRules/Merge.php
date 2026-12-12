<?php

namespace QalamSections\DisplayRules;

use App\Plugins\Hooks;

/** Display rules inside Qalam Sections. */
final class Merge
{
    public static function register(): void
    {
        Hooks::filter('post.content', fn (string $html) => Rules::expand($html), 8);
        Hooks::filter('theme.body_end', fn (string $html) => $html.Rules::assets(), 80);
    }
}
