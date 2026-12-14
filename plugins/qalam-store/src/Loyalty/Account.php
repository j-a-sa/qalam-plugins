<?php

namespace QalamStore\Loyalty;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use QalamMemberships\Models\Member;
use RuntimeException;

class Account extends Model
{
    protected $table = 'qalam_store_loyalty_accounts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'referral_rewarded_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public static function for(int $memberId): self
    {
        return static::query()->firstOrCreate(['member_id' => $memberId], ['referral_code' => self::newCode(), 'points' => 0]);
    }

    public static function newCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (! preg_match('/^[A-Z0-9]{8}$/', $code) || static::query()->where('referral_code', $code)->exists());

        return $code;
    }

    /**
     * Changes a member's points under a row lock and records it. Taking more than the member has throws
     * unless $partial, which takes what is there; returns the entry, or null when nothing moved.
     */
    public static function move(int $memberId, int $points, string $type, ?int $orderId = null, ?string $note = null, ?int $userId = null, bool $partial = false): ?Entry
    {
        self::for($memberId);
        $account = static::query()->where('member_id', $memberId)->lockForUpdate()->firstOrFail();

        if ($account->points + $points < 0) {
            if (! $partial) {
                throw new RuntimeException('points');
            }

            $points = -$account->points;
        }

        if ($points === 0) {
            return null;
        }

        $account->forceFill(['points' => $account->points + $points])->save();

        return Entry::query()->create(['member_id' => $memberId, 'order_id' => $orderId, 'type' => $type, 'points' => $points, 'balance_after' => $account->points, 'note' => $note !== null ? mb_substr($note, 0, 300) : null, 'user_id' => $userId]);
    }
}
