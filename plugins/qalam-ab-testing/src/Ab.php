<?php

namespace QalamAbTesting;

use App\Plugins\PluginManager;
use Illuminate\Http\Request;
use QalamAbTesting\Models\AbTest;
use QalamAbTesting\Models\Visitor;
use Throwable;

final class Ab
{
    public const COOKIE = 'qalam_ab';

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-ab-testing');
    }

    public static function path(string $value): string
    {
        $path = (string) (parse_url(trim($value), PHP_URL_PATH) ?? '');
        $path = \App\Support\Locales::strip('/'.trim(rawurldecode($path), '/'));

        return mb_substr($path, 0, 300);
    }

    public static function running(): array
    {
        return AbTest::query()->where('status', 'running')->orderBy('id')->get()
            ->map(fn (AbTest $t) => ['i' => $t->id, 'a' => $t->page_path, 'b' => $t->variant_path, 's' => $t->split, 'g' => $t->goal_type, 'p' => $t->goal_path])
            ->all();
    }

    public static function script(): string
    {
        if ((bool) self::plugin()?->setting('exclude_staff', true) && auth()->check()) {
            return '';
        }

        $tests = self::running();

        if ($tests === []) {
            return '';
        }

        $gated = app(PluginManager::class)->isActive('qalam-cookie-consent');

        return view('qalam-ab-testing::script', [
            'tests' => $tests,
            'view' => route('qalam-ab-testing.view', absolute: false),
            'convert' => route('qalam-ab-testing.convert', absolute: false),
            'gated' => $gated,
            'prefixes' => array_values(\App\Support\Locales::prefixed()),
        ])->render();
    }

    public static function hash(string $visitor): string
    {
        return hash_hmac('sha256', $visitor, (string) config('app.key'));
    }

    public static function parse(?string $cookie): array
    {
        $parts = explode('.', (string) $cookie, 2);

        if (! preg_match('/^[a-f0-9]{16}$/', $parts[0])) {
            return ['visitor' => null, 'map' => []];
        }

        $map = [];

        foreach (explode('-', $parts[1] ?? '') as $chunk) {
            if (preg_match('/^(\d{1,9})([ab])$/', $chunk, $m)) {
                $map[(int) $m[1]] = $m[2];
            }
        }

        return ['visitor' => $parts[0], 'map' => $map];
    }

    public static function fromRequest(Request $request): array
    {
        foreach (explode(';', (string) $request->headers->get('cookie', '')) as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');

            if ($name === self::COOKIE) {
                return self::parse(rawurldecode($value));
            }
        }

        return ['visitor' => null, 'map' => []];
    }

    public static function view(int $testId, string $variant, string $visitor): bool
    {
        if (! in_array($variant, ['a', 'b'], true) || ! preg_match('/^[a-f0-9]{16}$/', $visitor)) {
            return false;
        }

        if (! AbTest::query()->whereKey($testId)->where('status', 'running')->exists()) {
            return false;
        }

        return Visitor::query()->insertOrIgnore(['test_id' => $testId, 'visitor' => self::hash($visitor), 'variant' => $variant, 'created_at' => now()]) > 0;
    }

    public static function convert(int $testId, string $visitor, ?string $goal = null): bool
    {
        if (! preg_match('/^[a-f0-9]{16}$/', $visitor)) {
            return false;
        }

        $test = AbTest::query()->whereKey($testId)->where('status', 'running')->when($goal, fn ($q) => $q->where('goal_type', $goal))->first();

        if (! $test) {
            return false;
        }

        return Visitor::query()->where('test_id', $test->id)->where('visitor', self::hash($visitor))->whereNull('converted_at')->update(['converted_at' => now()]) > 0;
    }

    public static function goal(string $type): void
    {
        try {
            $state = self::fromRequest(request());

            if ($state['visitor'] === null || $state['map'] === []) {
                return;
            }

            foreach (array_keys($state['map']) as $testId) {
                self::convert($testId, $state['visitor'], $type);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function results(AbTest $test): array
    {
        $rows = Visitor::query()->where('test_id', $test->id)
            ->selectRaw('variant, count(*) as visitors, sum(case when converted_at is null then 0 else 1 end) as conversions')
            ->groupBy('variant')->get()->keyBy('variant');

        $out = [];

        foreach (['a', 'b'] as $variant) {
            $n = (int) ($rows[$variant]->visitors ?? 0);
            $c = (int) ($rows[$variant]->conversions ?? 0);
            $out[$variant] = ['visitors' => $n, 'conversions' => $c, 'rate' => $n > 0 ? (float) ($c / $n) : 0.0];
        }

        $a = $out['a'];
        $b = $out['b'];
        $uplift = $a['rate'] > 0 ? ($b['rate'] - $a['rate']) / $a['rate'] : null;
        $confidence = null;

        if ($a['visitors'] > 0 && $b['visitors'] > 0) {
            $pooled = ($a['conversions'] + $b['conversions']) / ($a['visitors'] + $b['visitors']);
            $se = sqrt($pooled * (1 - $pooled) * (1 / $a['visitors'] + 1 / $b['visitors']));
            $confidence = $se > 0 ? 2 * self::phi(abs(($b['rate'] - $a['rate']) / $se)) - 1 : 0.0;
        }

        $leader = $b['rate'] === $a['rate'] ? null : ($b['rate'] > $a['rate'] ? 'b' : 'a');
        $enough = min($a['visitors'], $b['visitors']) >= 100;

        return [
            'a' => $a,
            'b' => $b,
            'uplift' => $uplift,
            'confidence' => $confidence,
            'leader' => $leader,
            'enough' => $enough,
            'significant' => $enough && $confidence !== null && $confidence >= 0.95 && $leader !== null,
        ];
    }

    public static function phi(float $z): float
    {
        $t = 1 / (1 + 0.2316419 * abs($z));
        $d = 0.3989422804014327 * exp(-$z * $z / 2);
        $p = $d * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));

        return $z >= 0 ? 1 - $p : $p;
    }
}
