<?php

namespace QalamDownloads\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

class File extends Model
{
    public const DISK = 'local';

    protected $table = 'qalam_downloads';

    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['plan_ids' => 'array', 'expires_at' => 'datetime', 'last_downloaded_at' => 'datetime', 'is_active' => 'boolean', 'password' => 'hashed'];
    }

    protected static function booted(): void
    {
        static::saving(function (File $file) {
            $base = ArabicText::slug((string) ($file->slug ?: $file->title)) ?: 'file';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($file->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $file->slug = $slug;

            if ($file->isDirty('path') && $file->path && Storage::disk(self::DISK)->exists($file->path)) {
                $file->size = Storage::disk(self::DISK)->size($file->path);
            }
        });

        static::updated(function (File $file) {
            $old = (string) $file->getOriginal('path');

            if ($file->wasChanged('path') && $old !== '' && $old !== (string) $file->path) {
                Storage::disk(self::DISK)->delete($old);
            }
        });

        static::saved(function (File $file) {
            if ($file->wasChanged(array_diff(array_keys($file->getAttributes()), ['downloads', 'last_downloaded_at', 'updated_at'])) || $file->wasRecentlyCreated) {
                app(PageCache::class)->flush();
            }
        });

        static::deleted(function (File $file) {
            if ($file->path) {
                Storage::disk(self::DISK)->delete($file->path);
            }

            app(PageCache::class)->flush();
        });
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('access', '!=', 'store')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public static function categories(): array
    {
        return static::query()->available()->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category')->all();
    }

    public function extension(): string
    {
        if ($this->external_url && ! $this->path) {
            return 'link';
        }

        return strtolower(pathinfo((string) ($this->original_name ?: $this->path), PATHINFO_EXTENSION)) ?: 'file';
    }

    public function toCard(): array
    {
        return [
            'title' => $this->title,
            'description' => (string) $this->description,
            'category' => (string) $this->category,
            'version' => (string) $this->version,
            'url' => Locales::url('/download/'.rawurlencode($this->slug)),
            'type' => strtoupper($this->extension()),
            'size' => $this->size > 0 ? Number::fileSize($this->size, 1) : null,
            'downloads' => $this->downloads,
            'locked' => $this->access !== 'public',
            'access' => $this->access,
        ];
    }
}
