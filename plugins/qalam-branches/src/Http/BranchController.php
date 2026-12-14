<?php

namespace QalamBranches\Http;

use App\Core\Settings\SiteIdentity;
use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use QalamBranches\Models\Branch;
use Symfony\Component\HttpFoundation\Response;

class BranchController
{
    public function index(Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        request()->attributes->set('qalam.no_cache', true);
        $plugin = app(PluginManager::class)->instance('qalam-branches');
        $title = (string) $plugin?->setting('title_'.$locale) ?: __('qalam-branches::messages.page_title');
        $intro = (string) $plugin?->setting('intro_'.$locale);
        $city = qalam_query_string('city');
        $cities = Branch::cities();
        $city = in_array($city, $cities, true) ? $city : '';
        $branches = Branch::ordered(Branch::query()->active()->when($city !== '', fn ($q) => $q->where('city', $city)))->get();
        [$type, $country, $business] = self::identity($locale);

        return app(ThemeRenderer::class)->render(['@qalam-branches/index'], [
            'branches' => [
                'title' => $title,
                'html' => view('qalam-branches::list', [
                    'title' => $title,
                    'intro' => $intro,
                    'branches' => $branches->map(fn (Branch $b) => $b->toCard())->all(),
                    'cities' => $cities,
                    'city' => $city,
                    'action' => Locales::url('/branches', $locale),
                    'schema' => $branches->isEmpty() ? null : json_encode(['@context' => 'https://schema.org', '@graph' => $branches->map(fn (Branch $b) => array_diff_key($b->schema($type, $country, $business), ['@context' => true]))->all()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
                ])->render(),
            ],
            'seo' => ['title' => $city !== '' ? $title.' — '.$city : $title, 'description' => Str::limit($intro ?: __('qalam-branches::messages.page_description', ['count' => $branches->count()]), 160), 'canonical' => Locales::url('/branches', $locale), 'noindex' => $city !== ''],
        ]);
    }

    public function show(string $slug): Response
    {
        $locale = FrontendController::bootLocale();
        request()->attributes->set('qalam.no_cache', true);
        $branch = Branch::query()->active()->where('slug', $slug)->first();
        abort_unless($branch, 404);
        $plugin = app(PluginManager::class)->instance('qalam-branches');
        [$type, $country, $business] = self::identity($locale);

        return app(ThemeRenderer::class)->render(['@qalam-branches/show'], [
            'branches' => [
                'title' => $branch->name,
                'html' => view('qalam-branches::branch', [
                    'branch' => $branch->toCard() + ['note' => $branch->hours_note, 'postal' => $branch->postal_code],
                    'week' => $branch->hasHours() ? $branch->week() : [],
                    'map' => $plugin?->setting('map_embed', true) ? $branch->embedUrl() : null,
                    'back' => Locales::url('/branches', $locale),
                    'schema' => json_encode($branch->schema($type, $country, $business), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
                ])->render(),
            ],
            'seo' => ['title' => $branch->name.' — '.$branch->city, 'description' => Str::limit(implode(' · ', array_filter([$branch->address, $branch->district, $branch->city, $branch->phone])), 160), 'canonical' => $branch->url($locale), 'image' => $branch->imageUrl()],
        ]);
    }

    public static function identity(?string $locale = null): array
    {
        $plugin = app(PluginManager::class)->instance('qalam-branches');
        $type = (string) $plugin?->setting('business_type', 'LocalBusiness');
        $country = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $plugin?->setting('country', 'SA')), 0, 2)) ?: 'SA';

        return [preg_match('/^[A-Z][A-Za-z]+$/', $type) ? $type : 'LocalBusiness', $country, SiteIdentity::title($locale)];
    }
}
