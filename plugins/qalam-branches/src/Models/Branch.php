<?php

namespace QalamBranches\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Core\Dates\QalamDate;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Branch extends Model
{
    public const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public const SCHEMA_DAYS = ['sun' => 'Sunday', 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday'];

    protected $table = 'qalam_branches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hours' => 'array', 'is_active' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'sort' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Branch $branch) {
            $base = ArabicText::slug((string) ($branch->slug ?: trim($branch->name.' '.$branch->city))) ?: 'branch';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($branch->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $branch->slug = $slug;
            $branch->hours = self::cleanHours($branch->hours);

            foreach (['phone', 'whatsapp'] as $field) {
                $branch->{$field} = $branch->{$field} ? (preg_replace('/[^\d+]/', '', ArabicText::toLatinDigits((string) $branch->{$field})) ?: null) : null;
            }
        });

        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public static function cleanHours(mixed $hours): array
    {
        $hours = is_array($hours) ? $hours : [];
        $clean = [];

        foreach (self::DAYS as $day) {
            $row = is_array($hours[$day] ?? null) ? $hours[$day] : [];
            $time = fn ($value) => is_string($value) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)/', $value, $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : null;
            $clean[$day] = [
                'open' => (bool) ($row['open'] ?? false),
                'from' => $time($row['from'] ?? null),
                'to' => $time($row['to'] ?? null),
                'from2' => $time($row['from2'] ?? null),
                'to2' => $time($row['to2'] ?? null),
            ];
        }

        return $clean;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function ordered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('city')->orderBy('name');
    }

    public static function cities(): array
    {
        return static::query()->active()->distinct()->orderBy('city')->pluck('city')->filter()->values()->all();
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }

    /** @return list<array{0:int,1:int}> */
    public function periods(string $day): array
    {
        $row = ($this->hours ?? [])[$day] ?? null;

        if (! is_array($row) || ! ($row['open'] ?? false) || ! ($row['from'] ?? null) || ! ($row['to'] ?? null)) {
            return [];
        }

        $periods = [[self::minutes($row['from']), self::minutes($row['to'])]];

        if (($row['from2'] ?? null) && ($row['to2'] ?? null)) {
            $periods[] = [self::minutes($row['from2']), self::minutes($row['to2'])];
        }

        return array_map(fn (array $p) => $p[0] === $p[1] ? [0, 1440] : $p, $periods);
    }

    public function hasHours(): bool
    {
        return collect(self::DAYS)->contains(fn (string $day) => $this->periods($day) !== []);
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(app(QalamDate::class)->settings()->timezone);
    }

    /** @return array{open:bool,until:?int,opens:?array{day:string,at:int,offset:int}}|null */
    public function statusAt(?CarbonInterface $now = null): ?array
    {
        if (! $this->hasHours()) {
            return null;
        }

        $now ??= self::now();
        $minute = $now->hour * 60 + $now->minute;
        $index = $now->dayOfWeek;
        $today = self::DAYS[$index];
        $yesterday = self::DAYS[($index + 6) % 7];

        foreach ($this->periods($yesterday) as [$from, $to]) {
            if ($to < $from && $minute < $to) {
                return ['open' => true, 'until' => $to, 'opens' => null];
            }
        }

        foreach ($this->periods($today) as [$from, $to]) {
            if ($to > $from ? $minute >= $from && $minute < $to : $minute >= $from) {
                return ['open' => true, 'until' => $to, 'opens' => null];
            }
        }

        $later = collect($this->periods($today))->map(fn (array $p) => $p[0])->filter(fn (int $from) => $from > $minute)->sort()->first();

        if ($later !== null) {
            return ['open' => false, 'until' => null, 'opens' => ['day' => $today, 'at' => $later, 'offset' => 0]];
        }

        for ($offset = 1; $offset <= 7; $offset++) {
            $day = self::DAYS[($index + $offset) % 7];
            $periods = $this->periods($day);

            if ($periods !== []) {
                return ['open' => false, 'until' => null, 'opens' => ['day' => $day, 'at' => min(array_column($periods, 0)), 'offset' => $offset]];
            }
        }

        return ['open' => false, 'until' => null, 'opens' => null];
    }

    public static function clock(int $minutes): string
    {
        return CarbonImmutable::createFromTime(intdiv($minutes % 1440, 60), $minutes % 60)->locale(app()->getLocale())->isoFormat('h:mm A');
    }

    public function statusText(?CarbonInterface $now = null): ?string
    {
        $status = $this->statusAt($now);
        $t = fn (string $key, array $r = []) => __('qalam-branches::messages.'.$key, $r);

        if ($status === null) {
            return null;
        }

        if ($status['open']) {
            return $status['until'] >= 1440 ? $t('open_24') : $t('open_until', ['time' => self::clock((int) $status['until'])]);
        }

        if (! $status['opens']) {
            return $t('closed');
        }

        $time = self::clock($status['opens']['at']);

        return match ($status['opens']['offset']) {
            0 => $t('opens_today', ['time' => $time]),
            1 => $t('opens_tomorrow', ['time' => $time]),
            default => $t('opens_on', ['day' => $t('day_'.$status['opens']['day']), 'time' => $time]),
        };
    }

    public function week(): array
    {
        $start = app(QalamDate::class)->settings()->firstDayIndex() % 7;
        $today = self::now()->dayOfWeek;
        $rows = [];

        for ($i = 0; $i < 7; $i++) {
            $index = ($start + $i) % 7;
            $day = self::DAYS[$index];
            $periods = $this->periods($day);
            $rows[] = [
                'day' => __('qalam-branches::messages.day_'.$day),
                'today' => $index === $today,
                'text' => $periods === [] ? __('qalam-branches::messages.closed_day')
                    : ($periods === [[0, 1440]] ? __('qalam-branches::messages.all_day') : implode('، ', array_map(fn (array $p) => self::clock($p[0]).' – '.self::clock($p[1]), $periods))),
            ];
        }

        return $rows;
    }

    public function url(?string $locale = null): string
    {
        return Locales::url('/branches/'.rawurlencode($this->slug), $locale);
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('uploads')->url($this->image) : null;
    }

    public function directionsUrl(): ?string
    {
        if ($this->lat !== null && $this->lng !== null) {
            return 'https://www.google.com/maps/dir/?api=1&destination='.$this->lat.','.$this->lng;
        }

        if (filter_var($this->map_url, FILTER_VALIDATE_URL) && preg_match('~^https://~i', (string) $this->map_url)) {
            return $this->map_url;
        }

        return $this->address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(implode(', ', array_filter([$this->address, $this->district, $this->city]))) : null;
    }

    public function embedUrl(): ?string
    {
        return $this->lat !== null && $this->lng !== null ? 'https://maps.google.com/maps?q='.$this->lat.','.$this->lng.'&z=15&output=embed&hl='.app()->getLocale() : null;
    }

    public function whatsappUrl(): ?string
    {
        if (! $this->whatsapp) {
            return null;
        }

        $digits = ltrim($this->whatsapp, '+');
        $digits = preg_match('/^05\d{8}$/', $digits) ? '966'.substr($digits, 1) : (str_starts_with($digits, '00') ? substr($digits, 2) : $digits);

        return 'https://wa.me/'.$digits;
    }

    public function toCard(): array
    {
        $status = $this->statusAt();

        return [
            'name' => $this->name,
            'url' => $this->url(),
            'city' => $this->city,
            'place' => implode('، ', array_filter([$this->district, $this->city])),
            'address' => $this->address,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsappUrl(),
            'email' => $this->email,
            'directions' => $this->directionsUrl(),
            'image' => $this->imageUrl(),
            'open' => $status['open'] ?? null,
            'status' => $this->statusText(),
        ];
    }

    public function schema(string $type, string $country, string $business): array
    {
        $hours = [];

        foreach (self::DAYS as $day) {
            foreach ($this->periods($day) as [$from, $to]) {
                $hours[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/'.self::SCHEMA_DAYS[$day], 'opens' => sprintf('%02d:%02d', intdiv($from, 60), $from % 60), 'closes' => $to === 1440 ? '23:59' : sprintf('%02d:%02d', intdiv($to, 60), $to % 60)];
            }
        }

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => $type,
            '@id' => $this->url().'#branch',
            'name' => trim($business.' — '.$this->name, ' —'),
            'url' => $this->url(),
            'image' => $this->imageUrl(),
            'telephone' => $this->phone,
            'email' => $this->email,
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $this->address, 'addressLocality' => $this->city, 'addressRegion' => $this->district, 'postalCode' => $this->postal_code, 'addressCountry' => $country]),
            'geo' => $this->lat !== null && $this->lng !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $this->lat, 'longitude' => $this->lng] : null,
            'hasMap' => $this->directionsUrl(),
            'openingHoursSpecification' => $hours ?: null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
