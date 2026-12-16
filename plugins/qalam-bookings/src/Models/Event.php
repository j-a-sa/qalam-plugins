<?php

namespace QalamBookings\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $table = 'qalam_booking_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'capacity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::deleted(fn () => app(\App\Core\Cache\PageCache::class)->flush());
        static::saving(fn (Event $e) => $e->slug = Slug::unique(static::class, $e->slug ?: $e->title, $e->id));
        // Registrations copy the event's time: moving the event moves them, and their reminder is sent again.
        static::updated(function (Event $e) {
            if ($e->wasChanged(['starts_at', 'ends_at'])) {
                $e->bookings()->whereIn('status', Booking::HOLDING)->update(['starts_at' => $e->starts_at, 'ends_at' => $e->ends_at, 'reminded_at' => null]);
            }
        });
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('starts_at', '>', now());
    }

    public function seatsTaken(): int
    {
        return (int) $this->bookings()->whereIn('status', Booking::HOLDING)->sum('seats');
    }

    public function seatsLeft(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->seatsTaken());
    }
}
