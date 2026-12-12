<?php

namespace QalamAnalytics\Insights;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Reports
{
    public const RANGES = [7, 28, 90];

    public static function range(int $days): array
    {
        $days = in_array($days, self::RANGES, true) ? $days : 28;
        $end = now()->subDays(2)->startOfDay();

        return [$end->copy()->subDays($days - 1)->toDateString(), $end->toDateString(), $days];
    }

    public static function remember(string $name, int $days, callable $callback): array
    {
        return Cache::remember('qalam-insights:'.$name.':'.$days.':'.md5(json_encode(Config::get())), Config::ttl(), $callback);
    }

    public static function flush(): void
    {
        foreach (['search', 'analytics'] as $name) {
            foreach (self::RANGES as $days) {
                Cache::forget('qalam-insights:'.$name.':'.$days.':'.md5(json_encode(Config::get())));
            }
        }
    }

    public static function search(int $days = 28): array
    {
        $site = Config::site() ?? throw new RuntimeException(__('qalam-analytics::insights.no_site'));
        [$start, $end, $days] = self::range($days);

        return self::remember('search', $days, function () use ($site, $start, $end) {
            $url = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($site).'/searchAnalytics/query';
            $query = fn (array $dimensions, int $limit) => (array) (Google::post($url, [
                'startDate' => $start,
                'endDate' => $end,
                'dimensions' => $dimensions,
                'rowLimit' => $limit,
            ])['rows'] ?? []);

            $daily = collect($query(['date'], 500))->map(fn ($r) => [
                'date' => $r['keys'][0],
                'clicks' => (int) $r['clicks'],
                'impressions' => (int) $r['impressions'],
            ])->sortBy('date')->values()->all();

            $clicks = array_sum(array_column($daily, 'clicks'));
            $impressions = array_sum(array_column($daily, 'impressions'));
            $totals = $query([], 1)[0] ?? [];
            $rows = fn (array $dimensions) => collect($query($dimensions, 10))->map(fn ($r) => [
                'key' => $r['keys'][0],
                'clicks' => (int) $r['clicks'],
                'impressions' => (int) $r['impressions'],
                'ctr' => round(((float) $r['ctr']) * 100, 1),
                'position' => round((float) $r['position'], 1),
            ])->all();

            return [
                'start' => $start,
                'end' => $end,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 1) : 0.0,
                'position' => round((float) ($totals['position'] ?? 0), 1),
                'daily' => $daily,
                'queries' => $rows(['query']),
                'pages' => $rows(['page']),
            ];
        });
    }

    public static function analytics(int $days = 28): array
    {
        $property = Config::property() ?? throw new RuntimeException(__('qalam-analytics::insights.no_property'));
        [$start, $end, $days] = self::range($days);
        $end = now()->toDateString();
        $start = now()->subDays($days - 1)->toDateString();

        return self::remember('analytics', $days, function () use ($property, $start, $end) {
            $url = 'https://analyticsdata.googleapis.com/v1beta/properties/'.$property.':runReport';
            $report = fn (array $dimensions, array $metrics, int $limit, array $extra = []) => Google::post($url, [
                'dateRanges' => [['startDate' => $start, 'endDate' => $end]],
                'dimensions' => array_map(fn ($d) => ['name' => $d], $dimensions),
                'metrics' => array_map(fn ($m) => ['name' => $m], $metrics),
                'limit' => $limit,
            ] + $extra);
            $values = fn (array $row) => array_map(fn ($v) => (float) ($v['value'] ?? 0), (array) ($row['metricValues'] ?? []));

            $totals = $values((array) ($report([], ['activeUsers', 'sessions', 'screenPageViews', 'averageSessionDuration'], 1)['rows'][0] ?? []));

            $daily = collect((array) ($report(['date'], ['activeUsers', 'screenPageViews'], 500, ['orderBys' => [['dimension' => ['dimensionName' => 'date']]]])['rows'] ?? []))
                ->map(function ($row) use ($values) {
                    $d = (string) $row['dimensionValues'][0]['value'];
                    [$users, $views] = $values($row) + [0, 0];

                    return ['date' => substr($d, 0, 4).'-'.substr($d, 4, 2).'-'.substr($d, 6, 2), 'users' => (int) $users, 'views' => (int) $views];
                })->values()->all();

            $top = fn (string $dimension, string $metric) => collect((array) ($report([$dimension], [$metric], 10, ['orderBys' => [['metric' => ['metricName' => $metric], 'desc' => true]]])['rows'] ?? []))
                ->map(fn ($row) => ['key' => (string) $row['dimensionValues'][0]['value'], 'value' => (int) $values($row)[0]])->all();

            return [
                'start' => $start,
                'end' => $end,
                'users' => (int) ($totals[0] ?? 0),
                'sessions' => (int) ($totals[1] ?? 0),
                'views' => (int) ($totals[2] ?? 0),
                'duration' => (int) round($totals[3] ?? 0),
                'daily' => $daily,
                'pages' => $top('pagePath', 'screenPageViews'),
                'sources' => $top('sessionSource', 'sessions'),
                'countries' => $top('country', 'activeUsers'),
            ];
        });
    }

    public static function pagespeed(string $url, string $strategy = 'mobile'): array
    {
        $strategy = $strategy === 'desktop' ? 'desktop' : 'mobile';
        $key = trim((string) Config::get()['pagespeed_key']);
        $response = Http::timeout(90)->acceptJson()->get('https://www.googleapis.com/pagespeedonline/v5/runPagespeed', array_filter([
            'url' => $url,
            'strategy' => $strategy,
            'category' => 'performance',
            'key' => $key ?: null,
        ]));

        if (! $response->successful()) {
            throw new RuntimeException(Google::error($response->json(), $response->status()));
        }

        $audits = (array) $response->json('lighthouseResult.audits', []);
        $metric = fn (string $id) => ['value' => (string) ($audits[$id]['displayValue'] ?? '—'), 'score' => isset($audits[$id]['score']) ? (float) $audits[$id]['score'] : null];
        $field = (array) $response->json('loadingExperience.metrics', []);

        $result = [
            'url' => $url,
            'strategy' => $strategy,
            'score' => (int) round(((float) $response->json('lighthouseResult.categories.performance.score', 0)) * 100),
            'metrics' => [
                'fcp' => $metric('first-contentful-paint'),
                'lcp' => $metric('largest-contentful-paint'),
                'tbt' => $metric('total-blocking-time'),
                'cls' => $metric('cumulative-layout-shift'),
                'si' => $metric('speed-index'),
            ],
            'field' => array_filter([
                'lcp' => $field['LARGEST_CONTENTFUL_PAINT_MS']['category'] ?? null,
                'inp' => $field['INTERACTION_TO_NEXT_PAINT']['category'] ?? null,
                'cls' => $field['CUMULATIVE_LAYOUT_SHIFT_SCORE']['category'] ?? null,
            ]),
            'checked_at' => now()->toIso8601String(),
        ];

        Cache::forever('qalam-insights:pagespeed:'.$strategy, $result);

        return $result;
    }

    public static function lastPagespeed(string $strategy): ?array
    {
        return Cache::get('qalam-insights:pagespeed:'.$strategy);
    }
}
