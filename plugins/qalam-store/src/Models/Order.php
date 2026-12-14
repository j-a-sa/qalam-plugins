<?php

namespace QalamStore\Models;

use App\Plugins\Hooks;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    public const STATUSES = ['pending', 'processing', 'shipped', 'completed', 'cancelled'];

    public const PAYMENT_STATUSES = ['unpaid', 'paid', 'refunded'];

    protected $table = 'qalam_store_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['address' => 'array', 'paid_at' => 'datetime', 'prices_include_vat' => 'boolean', 'vat_rate' => 'float', 'subscription_terms' => 'array', 'adjustments' => 'array'];
    }

    /** What is left to pay through the payment method once store credit and the like paid their part. */
    public function due(): int
    {
        return max(0, (int) $this->total - (int) $this->prepaid);
    }

    /** The order's discount and "paid by" lines that plugins added at checkout. */
    public function adjustmentRows(string $kind): array
    {
        return array_values(array_filter((array) $this->adjustments, fn ($row) => is_array($row) && ($row['kind'] ?? null) === $kind));
    }

    public function subscription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * A subscription's first order, or a renewal of one that still has a saved card: card gateways that can keep
     * a card save it for the renewals. A customer who removed the card is not asked to save it again.
     */
    public function savesCard(): bool
    {
        if (is_array($this->subscription_terms)) {
            return true;
        }

        return $this->subscription_id !== null && (int) $this->renewal_period > 0 && Subscription::query()->whereKey($this->subscription_id)
            ->whereNotIn('status', ['cancelled', 'expired'])->whereNotNull('card_gateway')->whereNotNull('card_token')->exists();
    }

    /** Paid and not cancelled; a subscription's free trial order gives its downloads only once a renewal is paid. */
    public function downloadsOpen(): bool
    {
        if ($this->payment_status !== 'paid' || $this->status === 'cancelled') {
            return false;
        }

        if (! is_array($this->subscription_terms) || (int) ($this->subscription_terms['trial_days'] ?? 0) <= 0) {
            return true;
        }

        return $this->subscription_id !== null && static::query()->where('subscription_id', $this->subscription_id)
            ->where('renewal_period', '>', 0)->where('payment_status', 'paid')->exists();
    }

    protected static function booted(): void
    {
        static::creating(fn (Order $o) => $o->token ??= Str::random(40));
        static::created(function (Order $o) {
            $o->number = 'QS-'.$o->created_at->format('Y').'-'.str_pad((string) $o->id, 5, '0', STR_PAD_LEFT);
            $o->saveQuietly();
        });
        // For other plugins (Qalam Notify sends WhatsApp/SMS/email on these).
        static::updated(function (Order $o) {
            if ($o->wasChanged('status')) {
                if ($o->status === 'cancelled' && filled($o->coupon_code) && $o->coupon_returned_at === null) {
                    Coupon::query()->where('code', $o->coupon_code)->where('used', '>', 0)->decrement('used');
                    $o->forceFill(['coupon_returned_at' => now()])->saveQuietly();
                } elseif ($o->getOriginal('status') === 'cancelled' && $o->status !== 'cancelled' && $o->coupon_returned_at !== null) {
                    // Reinstated by staff: the order uses its coupon again.
                    Coupon::query()->where('code', $o->coupon_code)->increment('used');
                    $o->forceFill(['coupon_returned_at' => null])->saveQuietly();
                }

                Hooks::doAction('qalam-store.order_status', $o, (string) $o->status);
            }

            if ($o->wasChanged('payment_status') && $o->payment_status === 'paid') {
                \QalamStore\Subscriptions\Billing::paid($o);
                Hooks::doAction('qalam-store.order_paid', $o);
            }
        });
    }

    /** The tracking link staff entered, when it is a plain https address. */
    public function trackingUrl(): ?string
    {
        $url = trim((string) $this->tracking_url);

        return $url !== '' && str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    /** "SMSA 1234567" for messages and the order page, or ''. */
    public function trackingText(): string
    {
        return trim(trim((string) $this->tracking_carrier).' '.trim((string) $this->tracking_number));
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function url(): string
    {
        return Locales::url('/'.app(\App\Plugins\PluginManager::class)->instance('qalam-store')->base().'/order/'.$this->number, $this->locale ?: Locales::default()).'?t='.$this->token;
    }

    public static function statusLabels(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-store::messages.status_'.$s)])->all();
    }

    public static function paymentLabels(): array
    {
        return collect(self::PAYMENT_STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-store::messages.payment_'.$s)])->all();
    }

    public function reserve(): bool
    {
        return \Illuminate\Support\Facades\DB::transaction(function () {
            foreach ($this->items as $item) {
                $stocked = $item->variant_id ? Variant::query()->whereKey($item->variant_id)->lockForUpdate()->first() : Product::query()->whereKey($item->product_id)->lockForUpdate()->first();

                if ($stocked && $stocked->stock !== null && (int) $stocked->stock < (int) $item->quantity) {
                    return false;
                }
            }

            foreach ($this->items as $item) {
                Product::moveStock((int) $item->product_id, $item->variant_id ? (int) $item->variant_id : null, -(int) $item->quantity);
            }

            return true;
        });
    }

    public function restock(): void
    {
        foreach ($this->items as $item) {
            Product::moveStock((int) $item->product_id, $item->variant_id ? (int) $item->variant_id : null, (int) $item->quantity);
        }
    }
}
