<?php

namespace QalamHelpdesk\Models;

use App\Models\User;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Ticket extends Model
{
    public const STATUSES = ['open', 'answered', 'closed'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $table = 'qalam_tickets';

    protected $guarded = ['id'];

    protected $hidden = ['access_key'];

    protected function casts(): array
    {
        return ['access_key' => 'encrypted', 'last_reply_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->access_key ??= Str::random(40);

            do {
                $reference = 'T-'.strtoupper(Str::random(6));
            } while (static::query()->where('reference', $reference)->exists());

            $ticket->reference ??= $reference;
            $ticket->last_reply_at ??= now();
        });

        static::deleting(function (Ticket $ticket) {
            foreach ($ticket->messages()->whereNotNull('file_path')->pluck('file_path') as $path) {
                Storage::disk(Message::DISK)->delete($path);
            }
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function opensWith(mixed $key): bool
    {
        return is_string($key) && $key !== '' && hash_equals((string) $this->access_key, $key);
    }

    public function link(?string $locale = null): string
    {
        return Locales::url('/support/t/'.$this->reference, $locale ?? $this->locale).'?k='.rawurlencode((string) $this->access_key);
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-helpdesk::messages.status_'.$s)])->all();
    }

    public static function priorities(): array
    {
        return collect(self::PRIORITIES)->mapWithKeys(fn ($p) => [$p => __('qalam-helpdesk::messages.priority_'.$p)])->all();
    }
}
