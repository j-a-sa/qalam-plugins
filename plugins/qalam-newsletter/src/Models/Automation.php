<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    public const ON_CONFIRMED = 'confirmed';

    public const ON_TAG = 'tag_added';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    protected $table = 'qalam_newsletter_automations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tag_ids' => 'array'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AutomationStep::class)->orderBy('position')->orderBy('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    public static function triggers(): array
    {
        return [
            self::ON_CONFIRMED => __('qalam-newsletter::messages.trigger_confirmed'),
            self::ON_TAG => __('qalam-newsletter::messages.trigger_tag_added'),
        ];
    }

    public static function statuses(): array
    {
        return [
            self::ACTIVE => __('qalam-newsletter::messages.automation_active'),
            self::PAUSED => __('qalam-newsletter::messages.automation_paused'),
        ];
    }

    /** @return array<int, int> */
    public function tagIds(): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $this->tag_ids, 'is_numeric'))));
    }

    /**
     * Confirmed subscribers who meet the trigger since the automation was created and have not
     * entered it yet. Imported addresses never start a "confirmed" automation.
     */
    public function newcomers(): Builder
    {
        $since = $this->created_at ?? now();
        $tags = $this->tagIds();

        $query = Subscriber::query()->active()
            ->whereDoesntHave('runs', fn (Builder $r) => $r->where('automation_id', $this->id))
            ->when($this->locale, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('locale', $this->locale)->orWhereNull('locale')));

        if ($this->trigger === self::ON_TAG) {
            return $tags === []
                ? $query->whereRaw('1 = 0')
                : $query->whereExists(fn ($e) => $e->selectRaw('1')->from('qalam_newsletter_subscriber_tag')
                    ->whereColumn('qalam_newsletter_subscriber_tag.subscriber_id', 'qalam_newsletter_subscribers.id')
                    ->whereIn('qalam_newsletter_subscriber_tag.tag_id', $tags)
                    ->where('qalam_newsletter_subscriber_tag.created_at', '>=', $since));
        }

        return $query->where('confirmed_at', '>=', $since)
            ->where(fn (Builder $w) => $w->whereNull('source')->orWhere('source', '!=', 'import'))
            ->when($tags !== [], fn (Builder $q) => $q->whereHas('tags', fn (Builder $t) => $t->whereKey($tags)));
    }

    public function summary(): string
    {
        $tags = $this->tagIds() === [] ? '' : Tag::query()->whereKey($this->tagIds())->orderBy('name')->pluck('name')->implode(', ');

        return trim((self::triggers()[$this->trigger] ?? $this->trigger).($tags !== '' ? ': '.$tags : ''));
    }
}
