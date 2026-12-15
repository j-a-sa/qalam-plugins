<?php

namespace QalamCrm\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    public const STAGES = ['lead', 'prospect', 'customer', 'inactive'];

    public const SOURCES = ['manual', 'forms', 'chat', 'helpdesk', 'import'];

    protected $table = 'qalam_crm_contacts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact) {
            $contact->email = filled($contact->email) ? mb_strtolower(trim((string) $contact->email)) : null;
            $contact->phone = filled($contact->phone) ? self::normalizePhone((string) $contact->phone) : null;
        });
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9+]/', '', strtr($phone, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])) ?? '';

        return mb_substr($digits, 0, 30);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class)->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderByRaw('done_at is not null')->orderBy('due_at');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('created_at')->latest('id');
    }

    public function scopeMatching(Builder $query, ?string $email, ?string $phone): Builder
    {
        $email = filled($email) ? mb_strtolower(trim((string) $email)) : null;
        $phone = filled($phone) ? self::normalizePhone((string) $phone) : null;

        return $query->where(function (Builder $q) use ($email, $phone) {
            $q->whereRaw('1 = 0');

            if ($email) {
                $q->orWhere('email', $email);
            }

            if ($phone) {
                $q->orWhere('phone', $phone);
            }
        });
    }

    public static function stages(): array
    {
        return collect(self::STAGES)->mapWithKeys(fn ($s) => [$s => __('qalam-crm::messages.stage_'.$s)])->all();
    }

    public static function sources(): array
    {
        return collect(self::SOURCES)->mapWithKeys(fn ($s) => [$s => __('qalam-crm::messages.source_'.$s)])->all();
    }
}
