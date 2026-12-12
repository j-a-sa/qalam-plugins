<?php

namespace QalamListings\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use App\Themes\ThemeRenderer;
use App\Themes\ViewData;
use QalamListings\Models\Listing;
use QalamListings\Plugin;
use Symfony\Component\HttpFoundation\Response;

class ListingsController
{
    public function index(): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = app(PluginManager::class)->instance('qalam-listings');
        $base = $plugin->base();
        $request = request();
        $t = fn (string $key, array $replace = []) => __('qalam-listings::messages.'.$key, $replace);

        $filters = [
            'q' => mb_substr(trim((string) $request->query('q')), 0, 80),
            'kind' => mb_substr(trim((string) $request->query('kind')), 0, 80),
            'city' => mb_substr(trim((string) $request->query('city')), 0, 80),
            'offer' => in_array($request->query('offer'), Listing::OFFERS, true) ? (string) $request->query('offer') : '',
            'min' => $this->number($request->query('min')),
            'max' => $this->number($request->query('max')),
        ];
        $filtered = array_filter($filters, fn ($value) => $value !== '' && $value !== null) !== [];
        $like = '%'.addcslashes($filters['q'], '%_\\').'%';

        $paginator = Listing::query()->visible()->forLocale($locale)
            ->when($filters['q'] !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('title', 'like', $like)->orWhere('district', 'like', $like)->orWhere('city', 'like', $like)->orWhere('summary', 'like', $like)))
            ->when($filters['kind'] !== '', fn ($query) => $query->where('kind', $filters['kind']))
            ->when($filters['city'] !== '', fn ($query) => $query->where('city', $filters['city']))
            ->when($filters['offer'] !== '', fn ($query) => $query->where('offer', $filters['offer']))
            ->when($filters['min'] !== null, fn ($query) => $query->where('price', '>=', $filters['min']))
            ->when($filters['max'] !== null, fn ($query) => $query->where('price', '<=', $filters['max']))
            ->ordered()
            ->paginate(max(9, min(24, (int) $plugin->setting('per_page', 12))))
            ->withQueryString();

        if ($paginator->currentPage() > 1 && $paginator->isEmpty()) {
            return app(FrontendController::class)->notFound();
        }

        $request->attributes->set('qalam.paginated', true);
        $title = (string) $plugin->setting('title_'.$locale) ?: $t('title');
        $columns = max(2, min(4, (int) $plugin->setting('columns', 3)));

        return app(ThemeRenderer::class)->render(['@qalam-listings/index'], [
            'listings' => [
                'title' => $title,
                'intro' => (string) $plugin->setting('intro_'.$locale),
                'url' => url('/'.$base),
                'grid' => $plugin->grid($paginator->items(), $columns),
                'style' => Plugin::STYLE,
                'count' => trans_choice('qalam-listings::messages.count', $paginator->total(), ['count' => $plugin->digits((string) $paginator->total())]),
                'filters' => $filters,
                'filtered' => $filtered,
                'kinds' => Listing::values('kind'),
                'cities' => Listing::values('city'),
                'offers' => ['sale' => $t('sale'), 'rent' => $t('rent')],
                'pagination' => ViewData::pagination($paginator),
                'labels' => [
                    'filters' => $t('filters'), 'search' => $t('search'), 'search_placeholder' => $t('search_placeholder'),
                    'any_kind' => $t('any_kind'), 'any_city' => $t('any_city'), 'any_offer' => $t('any_offer'),
                    'kind' => $t('kind'), 'city' => $t('city'), 'offer' => $t('offer'),
                    'min' => $t('min'), 'max' => $t('max'), 'filter' => $t('filter'), 'reset' => $t('reset'),
                    'empty' => $filtered ? $t('no_match') : $t('empty'),
                    'pagination' => $t('pagination'), 'previous' => $t('previous'), 'next' => $t('next'),
                ],
            ],
            'seo' => ['title' => $title, 'description' => (string) $plugin->setting('intro_'.$locale) ?: null, 'canonical' => url('/'.$base)],
        ]);
    }

    public function show(string $slug): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = app(PluginManager::class)->instance('qalam-listings');
        $base = $plugin->base();
        $listing = Listing::query()->visible()->where('slug', $slug)->first();

        if (! $listing) {
            return app(FrontendController::class)->notFound();
        }

        $page = $listing->toPage($base);
        $t = fn (string $key, array $replace = []) => __('qalam-listings::messages.'.$key, $replace);
        $message = $t('enquiry', ['title' => $listing->title])."\n".$page['url'];
        $whatsapp = preg_replace('/\D+/', '', (string) $plugin->setting('whatsapp'));
        $phone = preg_replace('/[^\d+]+/', '', (string) $plugin->setting('phone'));
        $email = filter_var(trim((string) $plugin->setting('email')), FILTER_VALIDATE_EMAIL) ?: '';
        $map = null;

        if ($page['lat'] !== null) {
            $lat = round($page['lat'], 6);
            $lng = round($page['lng'], 6);
            $map = [
                'link' => 'https://www.google.com/maps/search/?api=1&query='.$lat.','.$lng,
                'embed' => $plugin->setting('map', 'link') === 'embed'
                    ? 'https://www.openstreetmap.org/export/embed.html?bbox='.($lng - 0.01).','.($lat - 0.006).','.($lng + 0.01).','.($lat + 0.006).'&layer=mapnik&marker='.$lat.','.$lng
                    : null,
            ];
        }

        return app(ThemeRenderer::class)->render(['@qalam-listings/listing'], [
            'listing' => $page,
            'map' => $map,
            'contact' => array_filter([
                'whatsapp' => $whatsapp !== '' ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode($message) : null,
                'phone' => $phone !== '' ? 'tel:'.$phone : null,
                'email' => $email !== '' ? 'mailto:'.$email.'?subject='.rawurlencode($listing->title).'&body='.rawurlencode($message) : null,
            ]),
            'lightbox' => $page['images'] !== [] && app(PluginManager::class)->isActive('qalam-gallery') && method_exists(\QalamGallery\Renderer::class, 'lightbox')
                ? \QalamGallery\Renderer::lightbox()
                : null,
            'labels' => [
                'details' => $t('details'), 'description' => $t('description'), 'photos' => $t('photos'),
                'location' => $t('location'), 'open_map' => $t('open_map'), 'map_title' => $t('map_title'),
                'contact' => $t('contact'), 'whatsapp' => $t('whatsapp'), 'call' => $t('call'), 'email' => $t('email'),
                'featured' => $t('featured'), 'back' => $t('back'), 'back_url' => url('/'.$base),
            ],
            'seo' => ['title' => $listing->title, 'description' => $listing->summary ?: null, 'image' => $page['cover'], 'canonical' => $page['url'], 'locale' => $listing->locale],
        ]);
    }

    private function number(mixed $value): ?int
    {
        $digits = preg_replace('/\D+/', '', \App\Core\Arabic\ArabicText::toLatinDigits((string) (is_scalar($value) ? $value : '')));

        return $digits === '' ? null : (int) min((int) mb_substr($digits, 0, 15), PHP_INT_MAX);
    }
}
