<?php

namespace QalamPodcast\Models;

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Episode extends Model
{
    public const TYPES = ['full', 'trailer', 'bonus'];

    public const AUDIO_TYPES = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/x-m4a', 'mp4' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'opus' => 'audio/ogg'];

    protected $table = 'qalam_podcast_episodes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'is_published' => 'boolean', 'explicit' => 'boolean', 'duration' => 'integer', 'season' => 'integer', 'number' => 'integer', 'audio_bytes' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Episode $episode) {
            $base = ArabicText::slug((string) ($episode->slug ?: $episode->title)) ?: 'episode';
            $slug = $base;
            $i = 2;

            while ($slug === 'feed.xml' || static::query()->where('slug', $slug)->whereKeyNot($episode->id)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $episode->slug = $slug;
            $episode->guid = $episode->guid ?: (string) Str::uuid();
            $episode->episode_type = in_array($episode->episode_type, self::TYPES, true) ? $episode->episode_type : 'full';
            $episode->published_at ??= now();
            $source = (string) ($episode->audio_path ?: parse_url((string) $episode->audio_url, PHP_URL_PATH));
            $episode->audio_type = self::AUDIO_TYPES[strtolower(pathinfo($source, PATHINFO_EXTENSION))] ?? 'audio/mpeg';

            if ($episode->audio_path && ($episode->isDirty('audio_path') || ! $episode->audio_bytes)) {
                $episode->audio_bytes = (int) rescue(fn () => Storage::disk('uploads')->size($episode->audio_path), 0, false);
            }
        });

        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public static function remoteSize(?string $url): int
    {
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('~^https?://~i', (string) $url)) {
            return 0;
        }

        return (int) rescue(function () use ($url) {
            $response = \Illuminate\Support\Facades\Http::timeout(8)->connectTimeout(4)->head($url);

            return $response->successful() ? (int) $response->header('Content-Length') : 0;
        }, 0, false);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->where('published_at', '<=', now());
    }

    public static function ordered(Builder $query): Builder
    {
        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    public function isLive(): bool
    {
        return $this->is_published && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(?string $locale = null): string
    {
        return Locales::url('/podcast/'.rawurlencode($this->slug), $locale);
    }

    public function audioUrl(): ?string
    {
        if ($this->audio_path) {
            return Storage::disk('uploads')->url($this->audio_path);
        }

        return filter_var($this->audio_url, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', (string) $this->audio_url) ? $this->audio_url : null;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('uploads')->url($this->image) : null;
    }

    public function notesHtml(): string
    {
        return (string) Str::markdown((string) $this->notes, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public static function clock(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }

    public static function seconds(mixed $value): int
    {
        $value = trim(ArabicText::toLatinDigits((string) $value));

        if (preg_match('/^\d+$/', $value)) {
            return (int) $value;
        }

        if (! preg_match('/^(\d+)(?::(\d{1,2}))(?::(\d{1,2}))?$/', $value, $m)) {
            return 0;
        }

        return isset($m[3]) ? (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] : (int) $m[1] * 60 + (int) $m[2];
    }

    public function label(): string
    {
        return implode(' · ', array_filter([
            $this->season ? __('qalam-podcast::messages.season_n', ['n' => $this->season]) : null,
            $this->number ? __('qalam-podcast::messages.episode_n', ['n' => $this->number]) : null,
            $this->episode_type !== 'full' ? __('qalam-podcast::messages.type_'.$this->episode_type) : null,
        ]));
    }

    public function toCard(): array
    {
        return [
            'title' => $this->title,
            'url' => $this->url(),
            'summary' => $this->summary ?: Str::limit(qalam_plain_text($this->notesHtml()), 200),
            'label' => $this->label(),
            'date' => $this->published_at ? qalam_date($this->published_at) : null,
            'iso' => $this->published_at?->toIso8601String(),
            'duration' => $this->duration > 0 ? self::clock($this->duration) : null,
            'audio' => $this->audioUrl(),
            'type' => $this->audio_type,
            'image' => $this->imageUrl(),
        ];
    }

    public function schema(array $show): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'PodcastEpisode',
            'name' => $this->title,
            'url' => $this->url(),
            'datePublished' => $this->published_at?->toDateString(),
            'description' => $this->summary ?: Str::limit(qalam_plain_text($this->notesHtml()), 300),
            'episodeNumber' => $this->number,
            'timeRequired' => $this->duration > 0 ? 'PT'.intdiv($this->duration, 60).'M'.($this->duration % 60).'S' : null,
            'image' => $this->imageUrl() ?: ($show['cover'] ?: null),
            'associatedMedia' => $this->audioUrl() ? ['@type' => 'MediaObject', 'contentUrl' => $this->audioUrl(), 'encodingFormat' => $this->audio_type] : null,
            'partOfSeries' => ['@type' => 'PodcastSeries', 'name' => $show['title'], 'url' => Locales::url('/podcast'), 'webFeed' => route('qalam-podcast.feed')],
        ], fn ($v) => $v !== null && $v !== '');
    }
}
