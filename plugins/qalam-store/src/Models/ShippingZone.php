<?php

namespace QalamStore\Models;

use App\Core\Arabic\ArabicText;
use Illuminate\Database\Eloquent\Model;

/**
 * Shipping prices by city: an order to one of a zone's cities pays its fee (free from its own amount, if
 * set). Cities are compared loosely, so "الرياض", "رياض" and "Riyadh " match the same entry.
 */
class ShippingZone extends Model
{
    protected $table = 'qalam_store_shipping_zones';

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['cities' => 'array', 'fee' => 'integer', 'free_over' => 'integer', 'is_active' => 'boolean'];
    }

    public static function forCity(?string $city): ?self
    {
        $wanted = self::key((string) $city);

        if ($wanted === '') {
            return null;
        }

        foreach (static::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get() as $zone) {
            foreach ((array) $zone->cities as $name) {
                if (self::key((string) $name) === $wanted) {
                    return $zone;
                }
            }
        }

        return null;
    }

    /** The zone's own spelling of the customer's city, e.g. "الرياض" for "رياض ", or null when it is not one of its cities. */
    public function cityName(?string $city): ?string
    {
        $wanted = self::key((string) $city);

        foreach ((array) $this->cities as $name) {
            if ($wanted !== '' && self::key((string) $name) === $wanted) {
                return trim((string) $name);
            }
        }

        return null;
    }

    public static function key(string $city): string
    {
        return implode(' ', array_map(fn (string $word) => preg_replace('/^ال(?=\p{L}{2})/u', '', $word), explode(' ', ArabicText::normalize($city))));
    }
}
