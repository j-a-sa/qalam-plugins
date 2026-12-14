<?php

namespace QalamPolls\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Poll extends Model
{
    public const KINDS = ['poll', 'survey', 'quiz'];

    public const TYPES = ['single', 'multiple', 'rating', 'text'];

    public const CHOICE_TYPES = ['single', 'multiple'];

    public const RESULTS = ['after', 'always', 'closed', 'never'];

    public const LIMITS = ['browser', 'network', 'none'];

    public const TEXT_MAX = 2000;

    protected $table = 'qalam_polls';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['questions' => 'array', 'closes_at' => 'datetime', 'is_active' => 'boolean', 'responses_count' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Poll $poll) {
            $base = ArabicText::slug((string) ($poll->slug ?: $poll->title)) ?: 'poll';
            $slug = $base;
            $i = 2;

            while (static::query()->where('slug', $slug)->whereKeyNot($poll->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $poll->slug = $slug;
            $poll->kind = in_array($poll->kind, self::KINDS, true) ? $poll->kind : 'poll';
            $poll->results = in_array($poll->results, self::RESULTS, true) ? $poll->results : ($poll->kind === 'poll' ? 'after' : 'never');
            $poll->limit = in_array($poll->limit, self::LIMITS, true) ? $poll->limit : 'browser';
            $poll->questions = self::normalize((array) $poll->questions);
        });

        static::saved(function (Poll $poll) {
            $poll->forgetTally();
            app(PageCache::class)->flush();
        });

        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    /**
     * Gives every question and option a stable id, so answers keep pointing at the right
     * option when the admin reorders or renames options later.
     */
    public static function normalize(array $questions): array
    {
        $clean = [];
        $seen = [];

        foreach (array_values($questions) as $question) {
            if (! is_array($question) || trim((string) ($question['label'] ?? '')) === '') {
                continue;
            }

            $type = in_array($question['type'] ?? null, self::TYPES, true) ? $question['type'] : 'single';
            $id = self::makeId($question['id'] ?? null, 'q', $seen);
            $options = [];

            if (in_array($type, self::CHOICE_TYPES, true)) {
                foreach (array_values((array) ($question['options'] ?? [])) as $option) {
                    if (! is_array($option) || trim((string) ($option['label'] ?? '')) === '') {
                        continue;
                    }

                    $options[] = ['id' => self::makeId($option['id'] ?? null, 'o', $seen), 'label' => trim((string) $option['label']), 'correct' => (bool) ($option['correct'] ?? false)];
                }
            }

            $clean[] = ['id' => $id, 'label' => trim((string) $question['label']), 'type' => $type, 'required' => (bool) ($question['required'] ?? true), 'options' => $options];
        }

        return $clean;
    }

    public static function makeId(mixed $id, string $prefix, array &$seen): string
    {
        $id = is_string($id) && preg_match('/^[a-z][a-z0-9]{3,15}$/', $id) && ! isset($seen[$id]) ? $id : $prefix.Str::lower(Str::random(7));

        while (isset($seen[$id])) {
            $id = $prefix.Str::lower(Str::random(7));
        }

        $seen[$id] = true;

        return $id;
    }

    public function isOpen(): bool
    {
        return $this->is_active && ($this->closes_at === null || $this->closes_at->isFuture());
    }

    /** Whether a visitor may see the totals: $answered is true once they have answered. */
    public function showsResults(bool $answered): bool
    {
        return match ($this->results) {
            'always' => true,
            'after' => $answered || ! $this->isOpen(),
            'closed' => ! $this->isOpen(),
            default => false,
        };
    }

    /** Quiz questions that have at least one right option. */
    public function graded(): array
    {
        if ($this->kind !== 'quiz') {
            return [];
        }

        return array_values(array_filter((array) $this->questions, fn (array $q) => in_array($q['type'], self::CHOICE_TYPES, true) && collect($q['options'])->contains('correct', true)));
    }

    /**
     * Reads a visitor's answers. Returns [answers, errors]: answers hold option ids, a rating
     * from 1 to 5, or trimmed text, keyed by question id.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public function read(array $input): array
    {
        $answers = [];
        $errors = [];

        foreach ((array) $this->questions as $question) {
            $value = $input[$question['id']] ?? null;
            $ids = array_column($question['options'], 'id');
            $answer = match ($question['type']) {
                'single' => is_string($value) && in_array($value, $ids, true) ? $value : null,
                'multiple' => is_array($value) ? array_values(array_unique(array_filter($value, fn ($v) => is_string($v) && in_array($v, $ids, true)))) : [],
                'rating' => is_numeric($value) && (int) $value >= 1 && (int) $value <= 5 ? (int) $value : null,
                default => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, self::TEXT_MAX) : null,
            };

            $invalid = ($question['type'] === 'single' && $value !== null && $value !== '' && $answer === null)
                || ($question['type'] === 'multiple' && (($value !== null && ! is_array($value)) || (is_array($value) && count($answer) !== count(array_unique(array_filter($value, fn ($v) => $v !== '' && $v !== null), SORT_REGULAR)))))
                || ($question['type'] === 'rating' && $value !== null && $value !== '' && $answer === null);

            if ($invalid) {
                $errors[] = __('qalam-polls::messages.invalid', ['question' => $question['label']]);

                continue;
            }

            if ($answer === null || $answer === []) {
                if ($question['required']) {
                    $errors[] = __('qalam-polls::messages.required', ['question' => $question['label']]);
                }

                continue;
            }

            $answers[$question['id']] = $answer;
        }

        if ($answers === [] && $errors === []) {
            $errors[] = __('qalam-polls::messages.empty');
        }

        return [$answers, $errors];
    }

    /**
     * A quiz result: the score and, per graded question, whether it was right and which options were.
     *
     * @return array{score: int, total: int, questions: array<string, array{right: bool, correct: list<string>}>}
     */
    public function mark(array $answers): array
    {
        $score = 0;
        $marked = [];

        foreach ($this->graded() as $question) {
            $correct = array_values(array_column(array_filter($question['options'], fn ($o) => $o['correct']), 'id'));
            $given = (array) ($answers[$question['id']] ?? []);
            sort($correct);
            sort($given);
            $right = $given === $correct;
            $score += $right ? 1 : 0;
            $marked[$question['id']] = ['right' => $right, 'correct' => $correct];
        }

        return ['score' => $score, 'total' => count($marked), 'questions' => $marked];
    }

    public function forgetTally(): void
    {
        Cache::forget('qalam-polls:tally:'.$this->id);
    }

    /**
     * Totals per question: votes per option for choices, the average and spread for ratings,
     * and how many wrote something for text. Cached until the next answer or edit.
     */
    public function tally(): array
    {
        return Cache::remember('qalam-polls:tally:'.$this->id, 3600, function () {
            $counts = [];
            $people = 0;

            foreach ((array) $this->questions as $question) {
                $counts[$question['id']] = ['answered' => 0, 'options' => array_fill_keys(array_column($question['options'], 'id'), 0), 'ratings' => array_fill(1, 5, 0)];
            }

            $this->responses()->select(['id', 'answers'])->chunkById(500, function ($responses) use (&$counts, &$people) {
                foreach ($responses as $response) {
                    $people++;

                    foreach ((array) $response->answers as $id => $answer) {
                        if (! isset($counts[$id])) {
                            continue;
                        }

                        $counts[$id]['answered']++;

                        foreach (is_array($answer) ? $answer : [$answer] as $value) {
                            if (is_string($value) && isset($counts[$id]['options'][$value])) {
                                $counts[$id]['options'][$value]++;
                            } elseif (is_int($value) && isset($counts[$id]['ratings'][$value])) {
                                $counts[$id]['ratings'][$value]++;
                            }
                        }
                    }
                }
            });

            $questions = [];

            foreach ((array) $this->questions as $question) {
                $count = $counts[$question['id']];
                $row = ['id' => $question['id'], 'label' => $question['label'], 'type' => $question['type'], 'answered' => $count['answered']];

                if (in_array($question['type'], self::CHOICE_TYPES, true)) {
                    $total = max(1, $question['type'] === 'multiple' ? $count['answered'] : array_sum($count['options']));
                    $row['options'] = array_map(fn (array $o) => ['id' => $o['id'], 'label' => $o['label'], 'votes' => $count['options'][$o['id']], 'percent' => (int) round($count['options'][$o['id']] * 100 / $total)], $question['options']);
                } elseif ($question['type'] === 'rating') {
                    $sum = 0;

                    foreach ($count['ratings'] as $stars => $n) {
                        $sum += $stars * $n;
                    }

                    $row['average'] = $count['answered'] > 0 ? round($sum / $count['answered'], 1) : null;
                    $row['ratings'] = $count['ratings'];
                }

                $questions[] = $row;
            }

            return ['people' => $people, 'questions' => $questions];
        });
    }

    /** What the public results show: choices and ratings only, never what people wrote. */
    public function publicTally(): array
    {
        $tally = $this->tally();
        $tally['questions'] = array_values(array_filter($tally['questions'], fn (array $q) => $q['type'] !== 'text'));

        return $tally;
    }
}
