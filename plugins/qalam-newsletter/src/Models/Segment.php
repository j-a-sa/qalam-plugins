<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Throwable;

class Segment extends Model
{
    public const ALL = 'all';

    public const ANY = 'any';

    public const RULES = ['has_tag', 'not_tag', 'before', 'after', 'locale', 'status', 'source'];

    protected $table = 'qalam_newsletter_segments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    public static function matchOptions(): array
    {
        return [
            self::ALL => __('qalam-newsletter::messages.match_all'),
            self::ANY => __('qalam-newsletter::messages.match_any'),
        ];
    }

    public static function ruleOptions(): array
    {
        return collect(self::RULES)->mapWithKeys(fn (string $rule) => [$rule => __('qalam-newsletter::messages.rule_'.$rule)])->all();
    }

    public function subscribers(): Builder
    {
        return self::matching((string) $this->match, (array) $this->rules);
    }

    public function constrain(Builder $query): Builder
    {
        return self::apply($query, (string) $this->match, (array) $this->rules);
    }

    public static function matching(?string $match, ?array $rules): Builder
    {
        return self::apply(Subscriber::query(), (string) $match, (array) $rules);
    }

    public static function apply(Builder $query, string $match, array $rules): Builder
    {
        $any = $match === self::ANY;
        $rules = array_values(array_filter(array_map(self::normalize(...), $rules)));

        if ($rules === []) {
            return $query;
        }

        return $query->where(function (Builder $group) use ($rules, $any) {
            foreach ($rules as $rule) {
                $any ? $group->orWhere(fn (Builder $q) => self::rule($q, $rule)) : $group->where(fn (Builder $q) => self::rule($q, $rule));
            }
        });
    }

    private static function normalize(mixed $rule): ?array
    {
        if (! is_array($rule) || ! in_array($rule['type'] ?? null, self::RULES, true)) {
            return null;
        }

        $value = match ($rule['type']) {
            'has_tag', 'not_tag' => is_numeric($rule['tag'] ?? null) ? (int) $rule['tag'] : null,
            'before', 'after' => self::date($rule['date'] ?? null),
            'locale' => is_string($rule['locale'] ?? null) && $rule['locale'] !== '' ? $rule['locale'] : null,
            'status' => in_array($rule['status'] ?? null, [Subscriber::ACTIVE, Subscriber::PENDING, Subscriber::UNSUBSCRIBED], true) ? $rule['status'] : null,
            'source' => is_string($rule['source'] ?? null) && trim($rule['source']) !== '' ? trim($rule['source']) : null,
        };

        return $value === null ? null : ['type' => $rule['type'], 'value' => $value];
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private static function rule(Builder $q, array $rule): void
    {
        $tag = fn (Builder $t) => $t->whereKey($rule['value']);

        match ($rule['type']) {
            'has_tag' => $q->whereHas('tags', $tag),
            'not_tag' => $q->whereDoesntHave('tags', $tag),
            'before' => $q->whereDate('created_at', '<', $rule['value']),
            'after' => $q->whereDate('created_at', '>', $rule['value']),
            'locale' => $q->where('locale', $rule['value']),
            'status' => $q->where('status', $rule['value']),
            'source' => $q->where('source', $rule['value']),
        };
    }
}
