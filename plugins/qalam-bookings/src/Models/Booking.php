<?php

namespace QalamBookings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use QalamBookings\Config;

class Booking extends Model
{
    public const STATUSES = ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'];

    public const HOLDING = ['pending', 'confirmed'];

    protected $table = 'qalam_bookings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'reminded_at' => 'datetime', 'seats' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Booking $b) => $b->token ??= Str::random(40));
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public static function statusLabels(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-bookings::messages.status_'.$s)])->all();
    }

    public function url(): string
    {
        return url('/'.Config::base().'/booking/'.$this->token);
    }

    public function local(string $field = 'starts_at'): \Carbon\CarbonImmutable
    {
        return $this->{$field}->toImmutable()->setTimezone(Config::timezone());
    }

    public function whenText(?string $locale = null): string
    {
        return qalam_date($this->starts_at, true, $locale);
    }

    public function whatsappUrl(): ?string
    {
        $phone = preg_replace('/\D/', '', (string) $this->phone);
        $phone = str_starts_with($phone, '05') ? '966'.substr($phone, 1) : $phone;

        if (strlen($phone) < 9) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(__('qalam-bookings::messages.whatsapp_reminder', ['name' => $this->name, 'title' => $this->title, 'when' => $this->whenText($this->locale)], $this->locale));
    }

    public function ics(): string
    {
        $esc = fn (string $v) => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $v);
        $site = parse_url(url('/'), PHP_URL_HOST) ?: 'qalam';

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Qalam//Bookings//AR',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:booking-'.$this->id.'@'.$site,
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$this->starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$this->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc($this->title),
            'LOCATION:'.$esc((string) ($this->service?->location ?? $this->event?->location ?? '')),
            'URL:'.$this->url(),
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
    }
}
