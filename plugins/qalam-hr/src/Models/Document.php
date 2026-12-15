<?php

namespace QalamHr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Document extends Model
{
    public const DISK = 'local';

    public const DIRECTORY = 'qalam-hr';

    public const MAX_KB = 10240;

    public const TYPES = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

    protected $table = 'qalam_hr_documents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Document $document) {
            if ($document->isDirty('expires_on')) {
                $document->reminded_at = null;
            }

            if ($document->isDirty('path') && $document->getOriginal('path')) {
                Storage::disk(self::DISK)->delete((string) $document->getOriginal('path'));
            }
        });

        static::deleted(function (Document $document) {
            if ($document->path) {
                Storage::disk(self::DISK)->delete($document->path);
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function hasFile(): bool
    {
        return $this->path !== null && $this->path !== '' && Storage::disk(self::DISK)->exists($this->path);
    }

    public function expiresSoon(int $days = 30): bool
    {
        return $this->expires_on !== null && $this->expires_on->lte(now()->addDays($days)->endOfDay());
    }

    public function expired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(now()->startOfDay());
    }
}
