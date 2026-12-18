<?php

namespace QalamStore;

use App\Core\Privacy\PersonalData;
use App\Demo\CoverArt;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Support\Locales;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use QalamStore\Blocks\ProductsBlock;
use QalamStore\Filament\Resources\Coupons\CouponResource;
use QalamStore\Filament\Resources\Orders\OrderResource;
use QalamStore\Filament\Resources\Products\ProductResource;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Models\Review;
use QalamStore\Models\Subscription;
use QalamStore\Support\Money;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-store-orders' => [
                'label' => fn () => __('qalam-store::messages.privacy_orders'),
                'model' => Order::class,
                'email' => 'email',
                'export' => ['number', 'status', 'customer_name', 'email', 'phone', 'address', 'notes', 'total', 'created_at'],
                'erase' => PersonalData::KEEP,
                'reason' => fn () => __('qalam-store::messages.privacy_kept'),
            ],
            'qalam-store-subscriptions' => [
                'label' => fn () => __('qalam-store::messages.privacy_subscriptions'),
                'model' => Subscription::class,
                'email' => 'email',
                'export' => ['name', 'status', 'interval', 'customer_name', 'email', 'phone', 'address', 'created_at'],
                'erase' => PersonalData::KEEP,
                'reason' => fn () => __('qalam-store::messages.privacy_kept'),
            ],
            'qalam-store-reviews' => [
                'label' => fn () => __('qalam-store::messages.privacy_reviews'),
                'model' => Review::class,
                'query' => fn (string $email) => Review::query()->whereIn('order_id', Order::query()->whereRaw('lower(email) = ?', [$email])->select('id')),
                'export' => ['name', 'body', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('locales.servable', fn ($servable, string $path = '') => $servable || $path === '/'.$this->base() || str_starts_with($path, '/'.$this->base().'/'));
        Hooks::filter('frontend.not_found', fn ($response, $request = null) => $response ?? $this->notFound($request));
        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['store' => true]);
        Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, self::customerRows()));
        Hooks::filter('sitemap.urls', fn (array $urls) => array_merge($urls, $this->sitemap()));
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html));
        Hooks::filter('theme.header', fn (string $html) => $html.view('qalam-store::cart-link', ['url' => Locales::url('/'.$this->base().'/cart'), 'label' => __('qalam-store::messages.cart')])->render(), 60);
        \QalamStore\Giftcards\Feature::register();
        \QalamStore\Loyalty\Feature::register();
    }

    public function boot(): void
    {
        if (app()->runningInConsole()) {
            $command = \Illuminate\Support\Facades\Artisan::command('qalam-store:renew-subscriptions', function () {
                $this->info('Subscriptions handled: '.\QalamStore\Subscriptions\Billing::run());
            })->purpose('Create, charge and remind Qalam Store subscription renewals that are due');
            $kernel = app(\Illuminate\Contracts\Console\Kernel::class);

            if ((fn () => property_exists($this, 'artisan') && $this->artisan !== null)->call($kernel)) {
                $kernel->registerCommand($command);
            }
        }
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Expiry::run())->everyFifteenMinutes()->name('qalam-store:expire-unpaid')->withoutOverlapping(10);
        $schedule->call(fn () => \QalamStore\Subscriptions\Billing::run())->hourly()->name('qalam-store:renew-subscriptions')->withoutOverlapping(60);
        $schedule->call(fn () => \QalamStore\Shipping\Shipments::track())->hourly()->name('qalam-store:track-shipments')->withoutOverlapping(30);
    }

    public function adminPages(): array
    {
        return [\QalamStore\Shipping\CarriersPage::class];
    }

    public function adminResources(): array
    {
        return [ProductResource::class, OrderResource::class, CouponResource::class, \QalamStore\Filament\Resources\ShippingZones\ShippingZoneResource::class, \QalamStore\Filament\Resources\Reviews\ReviewResource::class, \QalamStore\Filament\Resources\Subscriptions\SubscriptionResource::class, \QalamStore\Filament\Resources\GiftCards\CardResource::class, \QalamStore\Filament\Resources\Loyalty\EntryResource::class];
    }

    public function editorBlocks(): array
    {
        return [ProductsBlock::class];
    }

    public function base(): string
    {
        $base = trim((string) $this->setting('base', 'store'), '/');

        return preg_match('/^[a-z0-9\-]{2,40}$/', $base) ? $base : 'store';
    }

    private function notFound($request): mixed
    {
        if (! $request || Locales::fromRequest($request) === null || Locales::strip($request->path()) !== '/'.$this->base()) {
            return null;
        }

        return app(\QalamStore\Http\StoreController::class)->index($request);
    }

    public function sitemap(): array
    {
        $base = $this->base();
        $entries = [['path' => '/'.$base, 'lastmod' => Product::query()->max('updated_at')]];

        foreach (Product::query()->visible()->get(['slug', 'updated_at']) as $product) {
            $entries[] = ['path' => '/'.$base.'/'.rawurlencode($product->slug), 'lastmod' => $product->updated_at];
        }

        $urls = [];

        foreach ($entries as $entry) {
            $alternates = [];

            foreach (Locales::enabled() as $locale) {
                $alternates[$locale] = Locales::url($entry['path'], $locale);
            }

            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'lastmod' => $entry['lastmod'], 'alternates' => $alternates];
            }
        }

        return $urls;
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-products')) {
            return $html;
        }

        return (string) preg_replace_callback('~<div[^>]*data-qalam-products="(\d+)"[^>]*data-category="([^"]*)"[^>]*></div>~u', function (array $m) {
            $category = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $products = Product::query()->visible()->with('variants')
                ->when($category !== '', fn ($q) => $q->where('category', $category))
                ->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id')
                ->limit(max(1, min(24, (int) $m[1])))->get();

            return $products->isEmpty() ? '' : view('qalam-store::grid', [
                'products' => $products->map(fn (Product $p) => $p->toCard($this->base()))->all(),
                'all' => Locales::url('/'.$this->base()),
            ])->render();
        }, $html);
    }

    public function sampleContent(array $items): array
    {
        $link = ['url' => '/'.$this->base(), 'labels' => ['ar' => 'المتجر', 'en' => 'Shop']];

        if ($items === [] || Product::query()->exists()) {
            return ['link' => $link];
        }

        $disk = Storage::disk('uploads');
        $count = 0;

        foreach ($items as $i => $item) {
            if (! is_array($item) || blank($item['name'] ?? null)) {
                continue;
            }

            $cover = 'store/samples/'.($i + 1).'.jpg';

            try {
                $disk->makeDirectory('store/samples');
                is_string($item['image_path'] ?? null) && is_file($item['image_path'])
                    ? copy($item['image_path'], $disk->path($cover))
                    : CoverArt::render($disk->path($cover), $i + 3, 900, 900);
            } catch (Throwable) {
                $cover = null;
            }

            $product = Product::query()->create([
                'name' => mb_substr((string) $item['name'], 0, 200),
                'category' => $item['category'] ?? null,
                'price' => Money::fromInput($item['price'] ?? 0),
                'compare_price' => isset($item['compare_price']) ? Money::fromInput($item['compare_price']) : null,
                'stock' => $item['stock'] ?? null,
                'cover' => $cover,
                'summary' => $item['summary'] ?? null,
                'description' => $item['description'] ?? null,
                'is_active' => true,
                'is_featured' => (bool) ($item['featured'] ?? false),
                'sort' => $i,
            ]);

            foreach (array_values((array) ($item['options'] ?? [])) as $sort => $option) {
                $product->variants()->create([
                    'name' => (string) ($option['name'] ?? ''),
                    'price' => isset($option['price']) ? Money::fromInput($option['price']) : null,
                    'stock' => $option['stock'] ?? null,
                    'sort' => $sort,
                    'is_active' => true,
                ]);
            }

            $count++;
        }

        return ['count' => $count, 'link' => $link];
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamStore\Models\Order::query()->toBase()->where('status', '!=', 'cancelled')->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)
            ->get(['customer_name', 'email', 'phone', 'created_at', 'total', 'payment_status'])
            ->map(fn ($o) => ['name' => $o->customer_name, 'email' => $o->email, 'phone' => $o->phone, 'at' => strtotime((string) $o->created_at), 'amount' => $o->payment_status === 'paid' ? (int) $o->total : 0])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.store')])->all();
    }
}
