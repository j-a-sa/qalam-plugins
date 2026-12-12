<?php

namespace QalamCaptcha;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class Spam
{
    public const HASHES = 'qalam_captcha_spam_hashes';

    public const LOG = 'qalam_captcha_spam_log';

    public const WEIGHTS = [
        'links' => 5,
        'name_link' => 5,
        'bbcode' => 5,
        'blocked_word' => 5,
        'blocked_domain' => 5,
        'disposable' => 5,
        'duplicate' => 5,
        'rate' => 5,
        'script' => 5,
        'shortener' => 3,
    ];

    public const THRESHOLDS = ['normal' => 5, 'strict' => 3];

    public const DUPLICATE_MIN_LENGTH = 20;

    public const RATE_WINDOW = 600;

    public function __construct(private readonly Plugin $plugin) {}

    public function enabled(): bool
    {
        return (bool) $this->plugin->setting('spam_filter', true);
    }

    /**
     * @param  array{context?: string, text?: string|array<string, mixed>, name?: ?string, email?: ?string, url?: ?string, ip?: ?string, user_agent?: ?string, hold?: bool}  $submission
     */
    public function check(array $submission): Verdict
    {
        try {
            return $this->evaluate($submission);
        } catch (Throwable $e) {
            report($e);

            return Verdict::ham();
        }
    }

    private function evaluate(array $submission): Verdict
    {
        $context = mb_substr(trim((string) ($submission['context'] ?? Captcha::OTHER)), 0, 40) ?: Captcha::OTHER;
        $text = $this->text($submission['text'] ?? '');
        $name = trim((string) ($submission['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($submission['email'] ?? '')));
        $url = trim((string) ($submission['url'] ?? ''));
        $ip = trim((string) ($submission['ip'] ?? ''));
        $reasons = [];

        $maxLinks = (int) $this->plugin->setting('spam_max_links', 3);

        if ($maxLinks > 0 && self::links($text) > $maxLinks) {
            $reasons[] = 'links';
        }

        if ($this->plugin->setting('spam_links_in_name', true) && $name !== '' && self::nameHasLink($name)) {
            $reasons[] = 'name_link';
        }

        if ($this->plugin->setting('spam_bbcode', true) && preg_match('~\[(?:url|link)[=\]]|<a\s[^>]*href~iu', $text)) {
            $reasons[] = 'bbcode';
        }

        if ($this->plugin->setting('spam_shorteners', true) && self::hasShortener($text.' '.$url.' '.$name)) {
            $reasons[] = 'shortener';
        }

        if (self::containsAny(implode(' ', [$name, $email, $url, $text]), self::lines((string) $this->plugin->setting('spam_blocked_words', '')))) {
            $reasons[] = 'blocked_word';
        }

        $domain = str_contains($email, '@') ? substr($email, strrpos($email, '@') + 1) : '';

        if ($domain !== '' && self::domainIn($domain, array_map('mb_strtolower', self::lines((string) $this->plugin->setting('spam_blocked_domains', ''))))) {
            $reasons[] = 'blocked_domain';
        }

        if ($domain !== '' && $this->plugin->setting('spam_disposable', true) && self::domainIn($domain, SpamLists::DISPOSABLE)) {
            $reasons[] = 'disposable';
        }

        if ($this->plugin->setting('spam_script_mismatch', false) && self::foreignScript($text)) {
            $reasons[] = 'script';
        }

        if ($this->isDuplicate($text, $context)) {
            $reasons[] = 'duplicate';
        }

        if ($this->overRate($ip, $context.(is_string($submission['scope'] ?? null) && $submission['scope'] !== '' ? ':'.mb_substr($submission['scope'], 0, 100) : ''))) {
            $reasons[] = 'rate';
        }

        $score = array_sum(array_map(fn (string $reason) => self::WEIGHTS[$reason], $reasons));
        $threshold = self::THRESHOLDS[(string) $this->plugin->setting('spam_strictness', 'normal')] ?? self::THRESHOLDS['normal'];
        $hold = ($submission['hold'] ?? false) === true
            && (string) $this->plugin->setting('spam_action', Verdict::HOLD) === Verdict::HOLD
            && ! in_array('rate', $reasons, true);

        $verdict = new Verdict($score, $threshold, $reasons, $hold ? Verdict::HOLD : Verdict::REJECT);

        if ($verdict->isSpam()) {
            $this->log($context, $verdict);
        }

        return $verdict;
    }

    /** @return array<string, int> */
    public function blockedCounts(int $days = 30): array
    {
        return DB::table(self::LOG)
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('context, count(*) as total')
            ->groupBy('context')
            ->orderByDesc('total')
            ->pluck('total', 'context')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /** @return array<string, int> */
    public function reasonCounts(int $days = 30): array
    {
        $counts = [];

        DB::table(self::LOG)->where('created_at', '>=', now()->subDays($days))->whereNotNull('reasons')
            ->orderBy('id')->pluck('reasons')
            ->each(function (string $reasons) use (&$counts) {
                foreach (explode(',', $reasons) as $reason) {
                    $counts[$reason] = ($counts[$reason] ?? 0) + 1;
                }
            });

        arsort($counts);

        return $counts;
    }

    public function prune(): void
    {
        DB::table(self::HASHES)->where('created_at', '<', now()->subDay())->delete();
        DB::table(self::LOG)->where('created_at', '<', now()->subDays(30))->delete();
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text) ?? $text;
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي']);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public static function links(string $text): int
    {
        return (int) preg_match_all('~(?:https?://|(?<![/\w.-])www\.)~iu', $text);
    }

    public static function nameHasLink(string $name): bool
    {
        return (bool) preg_match('~https?://|www\.|[a-z0-9-]+\.(?:com|net|org|info|biz|ru|xyz|top|io|co|shop|online|site|club|link|click|store)\b~iu', $name);
    }

    public static function hasShortener(string $text): bool
    {
        foreach (SpamLists::SHORTENERS as $host) {
            if (preg_match('~(?<![\w.-])(?:https?://)?(?:www\.)?'.preg_quote($host, '~').'/\S+~iu', $text)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $needles */
    public static function containsAny(string $haystack, array $needles): bool
    {
        $haystack = self::normalize($haystack);

        foreach ($needles as $needle) {
            $needle = self::normalize($needle);

            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $domains */
    public static function domainIn(string $domain, array $domains): bool
    {
        foreach ($domains as $blocked) {
            $blocked = ltrim(trim($blocked), '@.');

            if ($blocked !== '' && ($domain === $blocked || str_ends_with($domain, '.'.$blocked))) {
                return true;
            }
        }

        return false;
    }

    public static function foreignScript(string $text): bool
    {
        $letters = (int) preg_match_all('/\p{L}/u', $text);

        if ($letters < 20) {
            return false;
        }

        $known = (int) preg_match_all('/[\p{Arabic}\p{Latin}]/u', $text);

        return $known / $letters < 0.5;
    }

    /** @return list<string> */
    public static function lines(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $value) ?: []), fn (string $line) => $line !== ''));
    }

    private function text(mixed $text): string
    {
        if (is_array($text)) {
            return implode("\n", array_map(fn ($value) => is_scalar($value) ? (string) $value : '', array_values($text)));
        }

        return is_scalar($text) ? (string) $text : '';
    }

    private function isDuplicate(string $text, string $context): bool
    {
        $limit = (int) $this->plugin->setting('spam_duplicates', 3);
        $normalized = self::normalize($text);

        if ($limit <= 0 || mb_strlen($normalized) < self::DUPLICATE_MIN_LENGTH) {
            return false;
        }

        $hash = hash('sha256', $normalized);
        $seen = DB::table(self::HASHES)->where('hash', $hash)->where('created_at', '>=', now()->subDay())->count();

        DB::table(self::HASHES)->insert(['hash' => $hash, 'context' => $context, 'created_at' => now()]);

        return $seen >= $limit;
    }

    private function overRate(string $ip, string $context): bool
    {
        $limit = (int) $this->plugin->setting('spam_rate', 5);

        if ($limit <= 0 || $ip === '') {
            return false;
        }

        $key = 'qalam-captcha:spam:'.sha1($context.'|'.$ip);
        $over = RateLimiter::tooManyAttempts($key, $limit);

        RateLimiter::hit($key, self::RATE_WINDOW);

        return $over;
    }

    private function log(string $context, Verdict $verdict): void
    {
        DB::table(self::LOG)->insert([
            'context' => $context,
            'action' => $verdict->action,
            'reasons' => mb_substr(implode(',', $verdict->reasons), 0, 255) ?: null,
            'score' => min(65535, $verdict->score),
            'created_at' => now(),
        ]);
    }
}
