<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use QalamNewsletter\Tracking;

class Campaign extends Model
{
    public const DRAFT = 'draft';

    public const SCHEDULED = 'scheduled';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const TO_ALL = 'all';

    public const TO_TAGS = 'tags';

    public const TO_SEGMENT = 'segment';

    protected $table = 'qalam_newsletter_campaigns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'sent_at' => 'datetime', 'tag_ids' => 'array'];
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    public static function audiences(): array
    {
        return [
            self::TO_ALL => __('qalam-newsletter::messages.audience_all'),
            self::TO_TAGS => __('qalam-newsletter::messages.audience_tags'),
            self::TO_SEGMENT => __('qalam-newsletter::messages.audience_segment'),
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public static function statuses(): array
    {
        return [
            self::DRAFT => __('qalam-newsletter::messages.status_draft'),
            self::SCHEDULED => __('qalam-newsletter::messages.status_scheduled'),
            self::SENDING => __('qalam-newsletter::messages.status_sending'),
            self::SENT => __('qalam-newsletter::messages.status_sent'),
        ];
    }

    public function audience(): Builder
    {
        $query = Subscriber::query()->active()
            ->when($this->locale, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('locale', $this->locale)->orWhereNull('locale')));

        return match ($this->audience_type ?: self::TO_ALL) {
            self::TO_TAGS => $this->tagIds() === [] ? $query->whereRaw('1 = 0') : $query->whereHas('tags', fn (Builder $t) => $t->whereKey($this->tagIds())),
            self::TO_SEGMENT => ($segment = $this->segment_id ? Segment::query()->find($this->segment_id) : null) ? $segment->constrain($query) : $query->whereRaw('1 = 0'),
            default => $query,
        };
    }

    /** @return array<int, int> */
    public function tagIds(): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $this->tag_ids, 'is_numeric'))));
    }

    public function audienceLabel(): string
    {
        return match ($this->audience_type ?: self::TO_ALL) {
            self::TO_TAGS => Tag::query()->whereKey($this->tagIds())->orderBy('name')->pluck('name')->implode(', '),
            self::TO_SEGMENT => (string) Segment::query()->whereKey($this->segment_id)->value('name'),
            default => __('qalam-newsletter::messages.audience_all'),
        };
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::SCHEDULED], true);
    }

    public function progress(): string
    {
        return $this->recipients > 0 ? $this->sent_count.' / '.$this->recipients : '—';
    }

    /** @return array{opens: int, clicks: int, open_rate: ?float, click_rate: ?float} */
    public function stats(): array
    {
        return Tracking::stats(Tracking::CAMPAIGN, (int) $this->id, (int) $this->sent_count);
    }
}
