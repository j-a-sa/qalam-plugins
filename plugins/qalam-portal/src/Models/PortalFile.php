<?php

namespace QalamPortal\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PortalFile extends Model
{
    public const DISK = 'local';

    public const DIRECTORY = 'qalam-portal';

    public const MAX_KB = 20480;

    public const TYPES = [
        'application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'application/zip',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    protected $table = 'qalam_portal_files';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['downloaded_at' => 'datetime', 'size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (PortalFile $file) {
            $file->email = mb_strtolower(trim((string) $file->email));
        });

        static::updating(function (PortalFile $file) {
            if ($file->isDirty('path') && self::safe((string) $file->getOriginal('path'))) {
                Storage::disk(self::DISK)->delete((string) $file->getOriginal('path'));
            }
        });

        static::deleted(function (PortalFile $file) {
            if (self::safe((string) $file->path)) {
                Storage::disk(self::DISK)->delete((string) $file->path);
            }
        });
    }

    public static function safe(string $path): bool
    {
        return str_starts_with($path, self::DIRECTORY.'/') && ! str_contains($path, '..') && ! str_contains($path, '\\');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function humanSize(): string
    {
        $size = (int) $this->size;

        return $size >= 1048576 ? number_format($size / 1048576, 1).' MB' : max(1, (int) ceil($size / 1024)).' KB';
    }
}
