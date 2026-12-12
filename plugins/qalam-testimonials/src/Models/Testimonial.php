<?php

namespace QalamTestimonials\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Testimonial extends Model
{
    protected $table = 'qalam_testimonials';

    protected $fillable = ['name', 'role', 'quote', 'rating', 'photo', 'locale', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function photoUrl(): ?string
    {
        return $this->photo ? Storage::disk('uploads')->url($this->photo) : null;
    }
}
