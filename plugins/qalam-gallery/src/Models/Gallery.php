<?php

namespace QalamGallery\Models;

use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Gallery extends Model
{
    protected $table = 'qalam_galleries';

    protected $fillable = ['name', 'images', 'captions'];

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'captions' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function items(): array
    {
        $disk = Storage::disk('uploads');
        $captions = (array) $this->captions;

        return collect((array) $this->images)
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->map(fn (string $path) => ['url' => $disk->url($path), 'caption' => (string) ($captions[$path] ?? '')])
            ->values()
            ->all();
    }
}
