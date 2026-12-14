<?php

namespace QalamStore\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use QalamStore\Expiry;
use QalamStore\Mailer;
use QalamStore\Models\Coupon;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Models\Variant;
use QalamStore\Payments\Gateways;
use QalamStore\Plugin;
use QalamStore\Pricing;
use QalamStore\Seller;
use QalamStore\Support\Money;
use QalamStore\Support\Zatca;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class StoreController
{
    private function plugin(): Plugin
    {
        return app(PluginManager::class)->instance('qalam-store');
    }

    private function labels(): array
    {
        return collect(['all', 'add_to_cart', 'added', 'view_cart', 'out_of_stock_short', 'cart', 'empty_cart', 'continue', 'quantity', 'remove', 'subtotal', 'shipping', 'cod_fee', 'total', 'discount', 'coupon', 'coupon_apply', 'checkout', 'name', 'phone', 'email', 'city', 'district', 'street', 'building', 'postal_code', 'notes', 'payment', 'place_order', 'placing', 'agree', 'returns_policy', 'sku', 'back', 'network', 'optional', 'price', 'product', 'empty_store', 'order', 'order_received', 'order_number', 'order_status', 'payment_status', 'invoice', 'invoice_title', 'seller', 'vat_number', 'invoice_date', 'unit_price', 'line_total', 'vat_amount', 'total_with_vat', 'customer', 'delivery_address', 'how_to_pay', 'invoice_number', 'download_invoice', 'tracking', 'track_shipment', 'from', 'choose_option', 'reviews', 'write_review', 'rating', 'review_text', 'send_review', 'review_thanks', 'review_invalid', 'reviewed', 'your_downloads', 'download', 'wishlist', 'add_to_wishlist', 'in_wishlist', 'empty_wishlist', 'amount_due', 'nothing_due'])
            ->mapWithKeys(fn ($k) => [$k => __('qalam-store::messages.'.$k)])
            ->all();
    }

    public function index(Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = $this->plugin();
        $base = $plugin->base();
        $title = (string) $plugin->setting('title_'.$locale) ?: __('qalam-store::messages.store');

        return app(ThemeRenderer::class)->render(['@qalam-store/index'], [
            'store' => [
                'title' => $title,
                'base_url' => Locales::url('/'.$base),
                'cart_url' => Locales::url('/'.$base.'/cart'),
                'wishlist_url' => $this->wishlistOn() ? Locales::url('/'.$base.'/wishlist') : null,
                'categories' => Product::categories(),
                'products' => Product::query()->visible()->with('variants')->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id')->get()->map(fn (Product $p) => $p->toCard($base))->all(),
            ],
            'labels' => $this->labels(),
            'seo' => ['title' => $title, 'canonical' => Locales::url('/'.$base)],
        ]);
    }

    public function product(string $slug): Response
    {
        FrontendController::bootLocale();
        $plugin = $this->plugin();
        $base = $plugin->base();
        $product = Product::query()->visible()->where('slug', $slug)->first();

        if (! $product) {
            return app(FrontendController::class)->notFound();
        }

        $page = $product->toPage($base);
        $reviews = (bool) $plugin->setting('reviews_enabled', true)
            ? \QalamStore\Models\Review::query()->where('product_id', $product->id)->where('is_approved', true)->latest('id')->limit(50)->get()
            : collect();
        $summary = $reviews->isEmpty() ? ['average' => 0, 'count' => 0] : \QalamStore\Models\Review::summary($product->id);
        $page['rating'] = $summary;
        $page['reviews'] = $reviews->map(fn ($r) => ['name' => $r->name, 'rating' => $r->rating, 'stars' => str_repeat('★', $r->rating), 'empty' => str_repeat('★', 5 - $r->rating), 'body' => (string) $r->body, 'date' => qalam_date($r->created_at)])->all();
        $schema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => $product->summary ?: null,
            'sku' => $product->sku ?: null,
            'image' => $page['images'] ?: null,
            'aggregateRating' => $summary['count'] > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $summary['average'], 'reviewCount' => $summary['count'], 'bestRating' => 5, 'worstRating' => 1] : null,
            'offers' => $product->fromPrice()[1] ? [
                '@type' => 'AggregateOffer',
                'lowPrice' => Money::decimal($product->fromPrice()[0]),
                'highPrice' => Money::decimal((int) $product->options()->map(fn ($v) => $v->price ?? $product->price)->max()),
                'offerCount' => $product->options()->count(),
                'priceCurrency' => \App\Core\Business\Currency::code(),
                'availability' => $product->inStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => $page['url'],
            ] : [
                '@type' => 'Offer',
                'price' => Money::decimal($product->fromPrice()[0]),
                'priceCurrency' => \App\Core\Business\Currency::code(),
                'availability' => $product->inStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => $page['url'],
            ],
        ]);

        return app(ThemeRenderer::class)->render(['@qalam-store/product'], [
            'product' => $page,
            'store' => ['base_url' => Locales::url('/'.$base), 'cart_url' => Locales::url('/'.$base.'/cart'), 'wishlist_url' => $this->wishlistOn() ? Locales::url('/'.$base.'/wishlist') : null, 'back_arrow' => qalam_dir() === 'rtl' ? '→' : '←'],
            'schema' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
            'labels' => $this->labels(),
            'seo' => ['title' => $product->name, 'description' => $product->summary, 'image' => $page['cover'], 'canonical' => $page['url'], 'type' => 'product'],
        ]);
    }

    private function wishlistOn(): bool
    {
        return (bool) $this->plugin()->setting('wishlist_enabled', true);
    }

    /** The wishlist is kept in the visitor's browser, like the cart; this page shows it. */
    public function wishlist(): Response
    {
        FrontendController::bootLocale();

        if (! $this->wishlistOn()) {
            return app(FrontendController::class)->notFound();
        }

        $base = $this->plugin()->base();

        return app(ThemeRenderer::class)->render(['@qalam-store/wishlist'], [
            'store' => ['base_url' => Locales::url('/'.$base), 'items_url' => Locales::url('/'.$base.'/wishlist/items')],
            'labels' => $this->labels(),
            'seo' => ['title' => __('qalam-store::messages.wishlist'), 'noindex' => true],
        ]);
    }

    /** Public card data (name, price, image, link) of the visible products among the given ids. */
    public function wishlistItems(Request $request): JsonResponse
    {
        if (! $this->wishlistOn()) {
            return response()->json(['items' => []], 404);
        }

        FrontendController::bootLocale();
        $ids = array_slice(array_values(array_unique(array_filter(array_map(fn ($id) => (int) (is_scalar($id) ? $id : 0), (array) $request->input('ids'))))), 0, 50);
        $base = $this->plugin()->base();
        $products = $ids === [] ? collect() : Product::query()->visible()->with('variants')->whereKey($ids)->get()->keyBy('id');

        return response()->json(['items' => collect($ids)->filter(fn ($id) => $products->has($id))->map(fn ($id) => $products[$id]->toCard($base))->values()->all()]);
    }

    public function cart(): Response
    {
        $locale = FrontendController::bootLocale();
        $plugin = $this->plugin();
        $base = $plugin->base();
        request()->attributes->set('qalam.no_cache', true);
        Expiry::lazy();

        return app(ThemeRenderer::class)->render(['@qalam-store/cart'], [
            'store' => [
                'base_url' => Locales::url('/'.$base),
                'quote_url' => Locales::url('/'.$base.'/quote'),
                'checkout_url' => Locales::url('/'.$base.'/checkout'),
                'token' => \App\Core\Security\AntiBot::token(),
                'terms_url' => filter_var($plugin->setting('terms_url'), FILTER_VALIDATE_URL) ? $plugin->setting('terms_url') : null,
                'methods' => array_values(array_map(fn ($g) => ['id' => $g->id(), 'label' => $g->label(), 'description' => $g->description()], Gateways::available($plugin))),
                'locale' => $locale,
                'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'store.checkout'),
                'fields' => (string) Hooks::applyTypedFilters('string', 'qalam-store.cart.fields', '', $locale),
            ],
            'labels' => $this->labels(),
            'seo' => ['title' => __('qalam-store::messages.cart'), 'noindex' => true],
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        FrontendController::bootLocale();
        $plugin = $this->plugin();
        $pricing = new Pricing($plugin);

        if (trim((string) $request->input('coupon', '')) !== '') {
            $key = 'qalam-store-coupon:'.sha1((string) $request->ip());

            if (RateLimiter::tooManyAttempts($key, 20)) {
                return response()->json(['ok' => false, 'message' => __('qalam-store::messages.too_many')], 429);
            }

            RateLimiter::hit($key, 60);
        }

        $quote = $pricing->quote((array) $request->input('items', []), (string) $request->input('method'), (string) $request->input('coupon', ''), mb_substr(trim((string) $request->input('city', '')), 0, 80), true, self::context($request));

        return response()->json($pricing->present($quote, $plugin->base()));
    }

    public function checkout(Request $request): JsonResponse
    {
        FrontendController::bootLocale();
        $plugin = $this->plugin();
        $t = fn (string $key, array $r = []) => __('qalam-store::messages.'.$key, $r);
        $key = 'qalam-store:'.sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['ok' => false, 'message' => $t('too_many')], 429);
        }

        RateLimiter::hit($key, 60);
        Expiry::lazy();

        if (! \App\Core\Security\AntiBot::passes($request, 3)) {
            return response()->json(['ok' => false, 'message' => $t('try_again')], 422);
        }

        if (is_string($captcha = Hooks::applyFilters('captcha.verify', null, $request, 'store.checkout'))) {
            return response()->json(['ok' => false, 'message' => $captcha], 422);
        }

        $phone = preg_replace('/[\s\-()]/', '', \App\Core\Arabic\ArabicText::toLatinDigits((string) $request->input('phone')));
        $data = [
            'name' => trim(strip_tags((string) $request->input('name'))),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'city' => trim(strip_tags((string) $request->input('city'))),
            'district' => trim(strip_tags((string) $request->input('district'))),
            'street' => trim(strip_tags((string) $request->input('street'))),
            'building' => trim(strip_tags((string) $request->input('building'))),
            'postal_code' => trim((string) $request->input('postal_code')),
            'notes' => trim(strip_tags((string) $request->input('notes'))),
        ];
        $errors = [];

        if (mb_strlen($data['name']) < 2 || mb_strlen($data['name']) > 120) {
            $errors[] = $t('invalid_name');
        }

        if (! preg_match('/^(\+?9665|009665|05)\d{8}$/', $phone)) {
            $errors[] = $t('invalid_phone');
        }

        if ($data['email'] !== '' && (filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false || mb_strlen($data['email']) > 160)) {
            $errors[] = $t('invalid_email');
        }

        if (mb_strlen($data['city']) < 2 || mb_strlen($data['city']) > 80 || mb_strlen($data['street'].$data['district']) > 240 || mb_strlen($data['notes']) > 500 || mb_strlen($data['building']) > 20) {
            $errors[] = $t('invalid_address');
        }

        if ($data['postal_code'] !== '' && ! preg_match('/^\d{5}$/', $data['postal_code'])) {
            $errors[] = $t('invalid_postal');
        }

        $gateway = Gateways::find($plugin, (string) $request->input('method'));
        $gateway = $gateway && $gateway->available() ? $gateway : null;

        if (filter_var($plugin->setting('terms_url'), FILTER_VALIDATE_URL) && ! $request->boolean('agree')) {
            $errors[] = $t('must_agree');
        }

        $items = json_decode((string) $request->input('items', '{}'), true);
        $items = is_array($items) ? $items : (array) $request->input('items', []);

        if ($errors !== []) {
            return response()->json(['ok' => false, 'message' => implode(' ', $errors)], 422);
        }

        try {
            $order = DB::transaction(function () use ($plugin, $items, $gateway, $data, $phone, $request) {
                $keys = array_map(fn ($key) => explode(':', (string) $key), array_keys($items));
                Product::query()->whereKey(array_map(fn (array $k) => (int) $k[0], $keys))->lockForUpdate()->get();
                Variant::query()->whereKey(array_map(fn (array $k) => (int) ($k[1] ?? 0), $keys))->lockForUpdate()->get();
                $context = self::context($request);
                $quote = (new Pricing($plugin))->quote($items, $gateway?->id(), (string) $request->input('coupon', ''), $data['city'], false, $context);

                if (! $gateway && $quote['amount_due'] > 0) {
                    throw new RuntimeException(__('qalam-store::messages.invalid_method'));
                }

                if ($quote['notices'] !== []) {
                    throw new RuntimeException(implode(' ', array_column($quote['notices'], 'message')));
                }

                if ($quote['coupon_error'] !== null) {
                    throw new RuntimeException(__('qalam-store::messages.'.$quote['coupon_error']));
                }

                if ($quote['coupon'] !== null && Coupon::query()->where('code', $quote['coupon'])
                    ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used', '<', 'max_uses'))
                    ->increment('used') !== 1) {
                    throw new RuntimeException(__('qalam-store::messages.coupon_used_up'));
                }

                if ($quote['lines'] === []) {
                    throw new RuntimeException(__('qalam-store::messages.empty_cart'));
                }

                if ($quote['errors'] !== []) {
                    throw new RuntimeException(implode(' ', $quote['errors']));
                }

                $trial = collect($quote['lines'])->first(fn (array $line) => (int) ($line['subscription']['trial_days'] ?? 0) > 0);

                if ($trial && \QalamStore\Subscriptions\Trials::used((int) $trial['id'], $data['email'], $phone)) {
                    throw new RuntimeException(__('qalam-store::subscriptions.trial_used'));
                }

                $seller = Seller::details($plugin);
                $order = Order::query()->create([
                    'status' => 'pending',
                    'payment_method' => $gateway?->id() ?? 'balance',
                    'payment_status' => 'unpaid',
                    'customer_name' => $data['name'],
                    'email' => $data['email'] ?: null,
                    'phone' => preg_replace('/^(\+?966|00966)/', '0', $phone),
                    'address' => array_filter(['city' => $data['city'], 'district' => $data['district'], 'street' => $data['street'], 'building' => $data['building'], 'postal_code' => $data['postal_code']]),
                    'notes' => $data['notes'] ?: null,
                    'subtotal' => $quote['subtotal'],
                    'discount' => $quote['discount'],
                    'coupon_code' => $quote['coupon'],
                    'shipping' => $quote['shipping'],
                    'fees' => $quote['fees'],
                    'vat' => $quote['vat'],
                    'total' => $quote['total'],
                    'adjustments' => $quote['adjustments'] ?: null,
                    'prepaid' => $quote['prepaid'],
                    'vat_rate' => $quote['rate'],
                    'prices_include_vat' => $quote['inclusive'],
                    'seller_name' => $seller['name'],
                    'seller_vat' => $seller['vat'] ?: null,
                    'locale' => app()->getLocale(),
                    'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
                    'subscription_terms' => collect($quote['lines'])->pluck('subscription')->filter()->first(),
                ]);

                foreach ($quote['lines'] as $line) {
                    $order->items()->create(['product_id' => $line['id'], 'variant_id' => $line['variant_id'], 'name' => $line['name'], 'sku' => $line['sku'], 'unit_price' => $line['unit'], 'quantity' => $line['quantity'], 'total' => $line['total'], 'discount' => $line['discount'] ?? 0, 'tax_category' => $line['tax_category'] ?? 'S', 'download_id' => empty($line['fee']) ? $line['product']->download_id : null]);

                    if ($line['stock'] !== null) {
                        Product::moveStock((int) $line['id'], $line['variant_id'] ? (int) $line['variant_id'] : null, -(int) $line['quantity']);
                    }
                }

                if ($trial) {
                    \QalamStore\Subscriptions\Trials::claim((int) $trial['id'], $order->id, $data['email'], $phone);
                }

                if ($quote['adjustments'] !== []) {
                    $claimed = Hooks::applyTypedFilters('array', 'qalam-store.checkout.claim', array_map(fn (array $row) => $row + ['claimed' => false], $quote['adjustments']), $order, $context + ['phone' => $order->phone, 'email' => (string) $order->email]);
                    $problems = array_filter(array_map(fn ($row) => is_array($row) && is_string($row['error'] ?? null) ? $row['error'] : null, $claimed));

                    if ($problems !== []) {
                        throw new RuntimeException(implode(' ', $problems));
                    }

                    if (count($claimed) !== count($quote['adjustments']) || collect($claimed)->contains(fn ($row) => ! is_array($row) || ($row['claimed'] ?? false) !== true)) {
                        throw new RuntimeException(__('qalam-store::messages.adjustment_failed'));
                    }
                }

                return $order;
            });
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $placed = $order->fresh('items');
        \Illuminate\Support\defer(fn () => (new Mailer($plugin))->placed($placed));
        \App\Plugins\Hooks::doAction('qalam-store.order_placed', $order);

        if ($order->due() <= 0 && ($order->savesCard() || (int) $order->prepaid > 0 || ! $gateway)) {
            $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => (int) $order->prepaid > 0 ? 'balance' : 'free', 'status' => 'processing']);
        }

        $redirect = $order->payment_status === 'paid' || ! $gateway ? null : $gateway->start($order);

        return response()->json([
            'ok' => true,
            'redirect' => $redirect && method_exists($redirect, 'getTargetUrl') ? $redirect->getTargetUrl() : $order->url(),
        ]);
    }

    /** What a quote and checkout tell plugins about the shopper: the extra cart fields and the contact details. */
    private static function context(Request $request): array
    {
        return [
            'extras' => (array) $request->input('extras', []),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'phone' => preg_replace('/[\s\-()]/', '', \App\Core\Arabic\ArabicText::toLatinDigits((string) $request->input('phone'))),
        ];
    }

    public function order(Request $request, string $number): Response
    {
        FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $plugin = $this->plugin();
        $order = Order::query()->with('items')->where('number', $number)->first();

        if (! $order || ! hash_equals($order->token, (string) $request->query('t'))) {
            return app(FrontendController::class)->notFound();
        }

        app()->setLocale($order->locale ?: app()->getLocale());
        // The URL carries the order's secret token: keep it out of analytics tags and Referer headers.
        $request->attributes->set('qalam.sensitive', true);
        $gateway = Gateways::find($plugin, $order->payment_method);
        $saudi = ! class_exists(\QalamSaudiBusiness\Business::class) || ! method_exists(\QalamSaudiBusiness\Business::class, 'isSaudi') || \QalamSaudiBusiness\Business::current()->isSaudi();
        $qr = $saudi && $order->seller_vat && $order->vat_rate > 0 ? Zatca::qrSvg(Zatca::tlv((string) $order->seller_name, (string) $order->seller_vat, $order->created_at, $order->total, $order->vat)) : null;
        $address = (array) $order->address;
        $official = Hooks::applyFilters('qalam-store.order.invoice', null, $order);
        $paid = $order->payment_status === 'paid' && $order->status !== 'cancelled';
        $reviewed = $paid ? \QalamStore\Models\Review::query()->where('order_id', $order->id)->pluck('product_id')->flip()->all() : [];
        $official = is_array($official) && isset($official['number'], $official['url']) ? $official : null;

        if ($official && ! empty($official['qr'])) {
            $qr = $official['qr'];
        }

        $response = app(ThemeRenderer::class)->render(['@qalam-store/order'], [
            'order' => [
                'number' => $order->number,
                'date' => qalam_date($order->created_at, true),
                'status' => Order::statusLabels()[$order->status] ?? $order->status,
                'tracking' => $order->trackingText(),
                'tracking_url' => $order->trackingUrl(),
                'payment_status' => Order::paymentLabels()[$order->payment_status] ?? $order->payment_status,
                'method' => $gateway?->label() ?? __($order->payment_method === 'balance' ? 'qalam-store::messages.method_balance' : 'qalam-store::messages.method_other'),
                'instructions' => $gateway?->instructions($order) ?? '',
                'customer' => $order->customer_name,
                'phone' => $order->phone,
                'email' => (string) $order->email,
                'address' => implode(qalam_dir() === 'rtl' ? '، ' : ', ', array_filter([$address['building'] ?? null, $address['street'] ?? null, $address['district'] ?? null, $address['city'] ?? null, $address['postal_code'] ?? null])),
                'items' => $order->items->map(fn ($i) => ['name' => $i->name, 'quantity' => $i->quantity, 'unit' => Money::format($i->unit_price), 'total' => Money::format($i->total), 'note' => $i->tax_category === 'O' ? __('qalam-store::giftcards.out_of_scope') : ''])->all(),
                'downloads' => $order->downloadsOpen() ? $order->items->filter(fn ($i) => $i->download_id)->map(fn ($i) => ['name' => $i->name, 'url' => route('qalam-store.download', ['number' => $order->number, 'item' => $i->id, 't' => $order->token])])->values()->all() : [],
                'reviews' => $paid && (bool) $plugin->setting('reviews_enabled', true) ? $order->items->filter(fn ($i) => $i->product_id)->unique('product_id')->map(fn ($i) => ['product' => $i->product_id, 'name' => preg_replace('/ — .*$/u', '', $i->name), 'done' => isset($reviewed[$i->product_id])])->values()->all() : [],
                'review_url' => route('qalam-store.review'),
                'review_state' => in_array($request->query('review'), ['thanks', 'invalid'], true) ? (string) $request->query('review') : '',
                'token' => $order->token,
                'subtotal' => Money::format($order->subtotal),
                'discount' => ($coupon = (int) $order->discount - array_sum(array_column($order->adjustmentRows('discount'), 'amount'))) > 0 ? '− '.Money::format($coupon) : null,
                'adjustments' => array_map(fn (array $row) => ['label' => (string) ($row['label'] ?? ''), 'amount' => '− '.Money::format((int) ($row['amount'] ?? 0))], $order->adjustmentRows('discount')),
                'tenders' => array_map(fn (array $row) => ['label' => (string) ($row['label'] ?? ''), 'amount' => '− '.Money::format((int) ($row['amount'] ?? 0))], $order->adjustmentRows('tender')),
                'amount_due' => (int) $order->prepaid > 0 ? Money::format($order->due()) : null,
                'coupon' => (string) $order->coupon_code,
                'shipping' => $order->shipping > 0 ? Money::format($order->shipping) : __('qalam-store::messages.free'),
                'fees' => $order->fees > 0 ? Money::format($order->fees) : null,
                'vat' => $order->vat_rate > 0 ? Money::format($order->vat) : null,
                'vat_label' => $order->vat_rate > 0 ? __($order->prices_include_vat ? 'qalam-store::messages.vat_included' : 'qalam-store::messages.vat_added', ['rate' => rtrim(rtrim(number_format($order->vat_rate, 2), '0'), '.')]) : null,
                'total' => Money::format($order->total),
                'seller' => (string) $order->seller_name,
                'seller_vat' => (string) $order->seller_vat,
                'qr' => $qr,
                'official' => $official ? ['number' => (string) $official['number'], 'url' => (string) $official['url']] : null,
                'base_url' => Locales::url('/'.$plugin->base()),
                'subscription_url' => $order->subscription_id ? \QalamStore\Models\Subscription::query()->find($order->subscription_id)?->url() : null,
            ],
            'labels' => $this->labels() + ['view_subscription' => __('qalam-store::subscriptions.view_subscription')],
            'seo' => ['title' => __('qalam-store::messages.order').' '.$order->number, 'noindex' => true],
        ]);
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
