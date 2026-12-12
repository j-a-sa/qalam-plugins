<?php

namespace QalamBookings\Models;

use App\Core\Arabic\ArabicText;

final class Slug
{
    public static function unique(string $model, string $source, ?int $ignore): string
    {
        $base = ArabicText::slug($source) ?: 'item';
        $slug = $base;
        $i = 2;

        while ($model::query()->where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
