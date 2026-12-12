<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;

class MapBlock extends SectionBlock
{
    public const HEIGHTS = ['sm', 'md', 'lg'];

    public static function name(): string
    {
        return 'map';
    }

    public static function category(): string
    {
        return BlockCategory::MEDIA;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Grid::make(3)->schema([
                TextInput::make('lat')->label(static::t('map_lat'))->required()->numeric()->minValue(-90)->maxValue(90)->extraInputAttributes(['dir' => 'ltr'])->placeholder('24.7136'),
                TextInput::make('lng')->label(static::t('map_lng'))->required()->numeric()->minValue(-180)->maxValue(180)->extraInputAttributes(['dir' => 'ltr'])->placeholder('46.6753'),
                TextInput::make('zoom')->label(static::t('map_zoom'))->numeric()->integer()->minValue(1)->maxValue(19)->default(15),
            ]),
            TextInput::make('address')->label(static::t('map_address'))->maxLength(200),
            Radio::make('height')->label(static::t('map_height'))->options(['sm' => static::t('small'), 'md' => static::t('medium'), 'lg' => static::t('large')])->default('md')->inline(),
        ];
    }

    /**
     * The embed and full-map links for a point, or null when the coordinates are missing or out of range.
     *
     * @return array{embed: string, link: string}|null
     */
    public static function urls(array $c): ?array
    {
        $lat = $c['lat'] ?? null;
        $lng = $c['lng'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        $lat = (float) $lat;
        $lng = (float) $lng;

        if (! is_finite($lat) || ! is_finite($lng) || abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        $zoom = is_numeric($c['zoom'] ?? null) ? (int) $c['zoom'] : 15;
        $zoom = $zoom >= 1 && $zoom <= 19 ? $zoom : 15;
        $halfLng = 720 / (2 ** $zoom);
        $center = max(-85.0, min(85.0, $lat));
        $halfLat = $halfLng * cos(deg2rad($center)) / 2;
        $f = fn (float $value) => number_format($value, 6, '.', '');
        $bbox = implode(',', [
            $f(max(-180.0, $lng - $halfLng)),
            $f(max(-85.0, $center - $halfLat)),
            $f(min(180.0, $lng + $halfLng)),
            $f(min(85.0, $center + $halfLat)),
        ]);

        return [
            'embed' => 'https://www.openstreetmap.org/export/embed.html?bbox='.$bbox.'&layer=mapnik&marker='.$f($lat).','.$f($lng),
            'link' => 'https://www.openstreetmap.org/?mlat='.$f($lat).'&mlon='.$f($lng).'#map='.$zoom.'/'.$f($lat).'/'.$f($lng),
        ];
    }
}
