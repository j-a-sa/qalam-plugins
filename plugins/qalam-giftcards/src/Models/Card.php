<?php

namespace QalamGiftcards\Models;

use App\Core\Arabic\ArabicText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class Card extends Model
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    protected $table = 'qalam_giftcards_cards';

    protected $guarded = ['id'];

    protected $hidden = ['code'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'is_active' => 'boolean', 'expires_at' => 'datetime', 'delivered_at' => 'datetime', 'initial' => 'integer', 'balance' => 'integer'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class)->latest('id');
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', ArabicText::toLatinDigits($code)));
    }

    public static function hashOf(string $code): string
    {
        return hash_hmac('sha256', self::normalize($code), (string) config('app.key'));
    }

    public static function newCode(): string
    {
        do {
            $raw = '';

            for ($i = 0; $i < 16; $i++) {
                $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            $code = implode('-', str_split($raw, 4));
        } while (static::query()->where('code_hash', self::hashOf($code))->exists());

        return $code;
    }

    /** A new card with a fresh code; its balance is added through the ledger. */
    public static function issue(array $attributes): self
    {
        $code = self::newCode();

        return static::query()->create($attributes + ['code' => $code, 'code_hash' => self::hashOf($code), 'last4' => substr(self::normalize($code), -4), 'balance' => 0]);
    }

    public static function lookup(string $code): ?self
    {
        $code = self::normalize($code);

        return strlen($code) >= 8 && strlen($code) <= 32 ? static::query()->where('code_hash', self::hashOf($code))->first() : null;
    }

    public static function creditFor(?string $email): ?self
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : static::query()->where('kind', 'credit')->where('email', $email)->first();
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('balance', '>', 0)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Why the card cannot pay now, or null when it can. */
    public function problem(): ?string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
            $this->balance <= 0 => 'empty',
            default => null,
        };
    }

    public function masked(): string
    {
        return '•••• '.$this->last4;
    }

    /**
     * Changes the balance by $amount (negative to spend) under a row lock and records it. Spending more
     * than the balance, or taking it below zero by hand, throws.
     */
    public static function move(int $cardId, int $amount, string $type, ?int $orderId = null, ?string $note = null, ?int $userId = null): Entry
    {
        $card = static::query()->whereKey($cardId)->lockForUpdate()->firstOrFail();
        $balance = $card->balance + $amount;

        if ($balance < 0) {
            throw new RuntimeException('balance');
        }

        $card->forceFill(['balance' => $balance])->save();

        return $card->entries()->create(['order_id' => $orderId, 'type' => $type, 'amount' => $amount, 'balance_after' => $balance, 'note' => $note !== null ? mb_substr($note, 0, 300) : null, 'user_id' => $userId]);
    }
}
