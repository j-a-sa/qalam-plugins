<?php

namespace QalamStore\Models;

use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A customer's subscription to a product, made when its first order is paid. Each billing period
 * after that gets its own renewal order (renewal_period 1, 2, ...), linked here by subscription_id.
 */
class Subscription extends Model
{
    public const STATUSES = ['active', 'past_due', 'on_hold', 'cancelled', 'expired'];

    protected $table = 'qalam_store_subscriptions';

    protected $guarded = ['id'];

    protected $hidden = ['card_token', 'token'];

    protected function casts(): array
    {
        return [
            'address' => 'array', 'notices' => 'array', 'cancel_at_period_end' => 'boolean', 'next_payment_at' => 'datetime',
            'last_charge_at' => 'datetime', 'ended_at' => 'datetime', 'price' => 'integer', 'quantity' => 'integer',
            'renewals_count' => 'integer', 'renewals_limit' => 'integer', 'charge_tries' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (Subscription $s) => $s->token ??= Str::random(40));
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'subscription_id')->orderByDesc('renewal_period');
    }

    public function originalOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'original_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** SUB-00012, for staff and the customer page. */
    public function number(): string
    {
        return 'SUB-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function url(): string
    {
        $plugin = app(PluginManager::class)->instance('qalam-store');

        return Locales::url('/'.($plugin ? $plugin->base() : 'store').'/subscription/'.$this->id, $this->locale ?: Locales::default()).'?t='.$this->token;
    }

    public function ended(): bool
    {
        return in_array($this->status, ['cancelled', 'expired'], true);
    }

    public function hasCard(): bool
    {
        return filled($this->card_gateway) && filled($this->card_token);
    }

    /** The renewal order of the current period while it is still unpaid. */
    public function openRenewal(): ?Order
    {
        return Order::query()->where('subscription_id', $this->id)->where('renewal_period', '>', 0)
            ->where('payment_status', 'unpaid')->where('status', '!=', 'cancelled')->latest('renewal_period')->first();
    }

    public static function statusLabels(?string $locale = null): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-store::subscriptions.status_'.$s, [], $locale)])->all();
    }
}
