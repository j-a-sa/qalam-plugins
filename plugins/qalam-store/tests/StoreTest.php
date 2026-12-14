<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use QalamStore\Filament\Resources\Orders\Pages\EditOrder;
use QalamStore\Filament\Resources\Orders\Pages\ListOrders;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Support\QrCode;
use QalamStore\Support\Zatca;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qsToken(int $ago = 30): string
{
    return Crypt::encryptString((string) (now()->timestamp - $ago));
}

function qsCheckout(array $items, array $overrides = []): array
{
    return array_merge([
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211',
        'method' => 'bank', 'items' => json_encode($items), '_t' => qsToken(),
    ], $overrides);
}

beforeEach(function () {
    app(Settings::class)->set('plugin.qalam-saudi-business', ['legal_name_ar' => 'متجر قلم', 'vat_number' => '300000000000003']);
    app(Settings::class)->set('plugin.qalam-store', [
        'bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي',
        'shipping_fee' => 25, 'free_shipping_over' => 300, 'vat_rate' => 15, 'prices_include_vat' => true, 'vat_registered' => true,
    ]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 10000, 'compare_price' => 12000, 'category' => 'أكواب', 'stock' => 5, 'cover' => 'store/mug.jpg']);
    $this->plate = Product::query()->create(['name' => 'طبق', 'price' => 5000, 'category' => 'أطباق']);
});

it('lists products and shows product pages with structured data', function () {
    Product::query()->create(['name' => 'مخفي', 'price' => 100, 'is_active' => false]);

    $this->get('/store')->assertOk()
        ->assertSee('كوب فخاري')->assertSee('100 ر.س')->assertSee('<s>120 ر.س</s>', false)
        ->assertSee('data-qs-filter="أكواب"', false)
        ->assertDontSee('مخفي');

    $this->get('/store/'.$this->mug->slug)->assertOk()
        ->assertSee('"@type":"Product"', false)
        ->assertSee('"price":"100.00"', false)
        ->assertSee('data-qs-add="'.$this->mug->id.'"', false)
        ->assertSee('<span aria-hidden="true">→</span> المتجر', false);

    $this->get('/store/missing')->assertNotFound();
    $this->get('/sitemap.xml')->assertSee('/store/'.rawurlencode($this->mug->slug), false);
});

it('quotes carts with shipping and inclusive VAT', function () {
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'method' => 'bank'])->assertOk()
        ->assertJson(['subtotal' => '200 ر.س', 'shipping' => '25 ر.س', 'vat' => '29.35 ر.س', 'total' => '225 ر.س', 'empty' => false]);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 3]])->assertJson(['shipping' => 'مجاني', 'total' => '300 ر.س']);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 9]])->assertJsonPath('lines.0.quantity', 5)->assertJsonCount(1, 'errors');
});

it('takes VAT from the business settings and works it out like the invoice', function () {
    \QalamSaudiBusiness\Config::save(['region' => 'saudi', 'prices_include_vat' => false]);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'method' => 'bank'])->assertOk()
        ->assertJson(['subtotal' => '200 ر.س', 'vat' => '33.75 ر.س', 'total' => '258.75 ر.س']);

    \QalamSaudiBusiness\Config::save(['vat_registered' => false]);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'method' => 'bank'])->assertJson(['total' => '225 ر.س'])->assertJsonPath('vat', null);

    \QalamSaudiBusiness\Config::save(['vat_registered' => true, 'prices_include_vat' => true]);
    $quote = (new \QalamStore\Pricing(app(\App\Plugins\PluginManager::class)->instance('qalam-store')))->quote([$this->mug->id => 1, $this->plate->id => 3], 'cod');
    $document = \App\Core\Business\VatCalculator::document(\QalamStore\Pricing::vatLines($quote['lines'], $quote['shipping'], $quote['fees']), 15, true);
    expect($quote['vat'])->toBe($document['vat'])->and($quote['total'])->toBe(25000 + $quote['shipping'] + $quote['fees']);
});

it('places orders, keeps stock and shows a ZATCA invoice', function () {
    config(['mail.default' => 'array']);

    $response = $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 2, $this->plate->id => 1]))->assertOk()->assertJson(['ok' => true]);
    $order = Order::query()->with('items')->sole();

    expect($order->number)->toBe('QS-'.now()->format('Y').'-00001')
        ->and($order->total)->toBe(27500)
        ->and($order->vat)->toBe(3587)
        ->and($order->phone)->toBe('0551234567')
        ->and($order->items)->toHaveCount(2)
        ->and($this->mug->fresh()->stock)->toBe(3)
        ->and($response->json('redirect'))->toBe($order->url());
    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);

    $tlv = Zatca::decode(Zatca::tlv($order->seller_name, $order->seller_vat, $order->created_at, $order->total, $order->vat));
    expect($tlv)->toMatchArray([1 => 'متجر قلم', 2 => '300000000000003', 4 => '275.00', 5 => '35.87']);

    $this->get($order->url())->assertOk()
        ->assertSee('فاتورة ضريبية مبسطة')
        ->assertSee('<svg', false)
        ->assertSee('SA03 8000 0000 6080 1016 7519')
        ->assertSee('275 ر.س');

    $this->get('/store/order/'.$order->number.'?t=wrong')->assertNotFound();
});

it('rejects invalid checkouts', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 6]))->assertStatus(422)->assertJson(['ok' => false]);
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['phone' => '12345']))->assertStatus(422);
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['_t' => qsToken(0)]))->assertStatus(422);
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['method' => 'unknown']))->assertStatus(422);

    expect(Order::query()->count())->toBe(0)->and($this->mug->fresh()->stock)->toBe(5);
});

it('lets staff confirm payment and cancel orders with restocking', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 2]))->assertOk();
    $order = Order::query()->sole();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ListOrders::class)->callTableAction('markPaid', $order)->assertHasNoTableActionErrors();
    expect($order->fresh())->payment_status->toBe('paid')->status->toBe('processing');

    Livewire::test(EditOrder::class, ['record' => $order->id])
        ->fillForm(['status' => 'cancelled', 'payment_status' => 'refunded'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($order->fresh()->status)->toBe('cancelled')->and($this->mug->fresh()->stock)->toBe(5);
});

it('encodes QR codes of the right size', function () {
    expect(QrCode::matrix('hello'))->toHaveCount(21)
        ->and(QrCode::matrix(str_repeat('x', 120)))->toHaveCount(45);
});

it('cancels unpaid orders after the expiry and returns their stock', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 5]))->assertOk();
    $order = Order::query()->sole();
    expect($this->mug->fresh()->stock)->toBe(0);

    $this->travel(71)->hours();
    expect(\QalamStore\Expiry::run())->toBe(0);

    $this->travel(2)->hours();
    expect(\QalamStore\Expiry::run())->toBe(1)
        ->and($order->fresh()->status)->toBe('cancelled')
        ->and($this->mug->fresh()->stock)->toBe(5)
        ->and(\QalamStore\Expiry::run())->toBe(0)
        ->and($this->mug->fresh()->stock)->toBe(5);
});

it('never expires paid or processed orders, or anything when set to 0', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1]))->assertOk();
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['_t' => qsToken(), 'phone' => '0559999999']))->assertOk();
    [$paid, $unpaid] = Order::query()->orderBy('id')->get()->all();
    $paid->update(['payment_status' => 'paid']);

    $settings = app(Settings::class)->get('plugin.qalam-store');
    app(Settings::class)->set('plugin.qalam-store', array_merge($settings, ['unpaid_expiry_hours' => 0]));
    $this->travel(10)->days();
    expect(\QalamStore\Expiry::run())->toBe(0);

    app(Settings::class)->set('plugin.qalam-store', array_merge($settings, ['unpaid_expiry_hours' => 72]));
    expect(\QalamStore\Expiry::run())->toBe(1)
        ->and($paid->fresh()->status)->toBe('pending')
        ->and($unpaid->fresh()->status)->toBe('cancelled');
});

it('expires unpaid orders lazily from the cart when cron is missing', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 5]))->assertOk();
    \Illuminate\Support\Facades\Cache::forget('qalam-store:expire-unpaid');
    $this->travel(73)->hours();

    $this->get('/store/cart')->assertOk();
    expect($this->mug->fresh()->stock)->toBe(5);
});

it('keeps the order link out of analytics and referrers', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1]))->assertOk();
    $order = Order::query()->sole();

    $this->get($order->url())->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    expect(request()->attributes->get('qalam.sensitive'))->toBeTrue();
});

it('puts products and orders in the Sales group', function () {
    expect(\QalamStore\Filament\Resources\Orders\OrderResource::getNavigationGroup())->toBe(__('admin.nav.sales'))
        ->and(\QalamStore\Filament\Resources\Products\ProductResource::getNavigationGroup())->toBe(__('admin.nav.sales'));
});

it('names the Saudi Business details as the seller', function () {
    $business = \QalamSaudiBusiness\Business::current()->document();

    expect($business['name_ar'])->toBe('متجر قلم')
        ->and($business['vat'])->toBe('300000000000003')
        ->and(\QalamStore\Seller::details(app(PluginManager::class)->instance('qalam-store')))->toBe(['name' => 'متجر قلم', 'vat' => '300000000000003']);
});

it('applies coupons in the cart and uses them up at checkout', function () {
    \QalamStore\Models\Coupon::query()->create(['code' => 'save10', 'type' => 'percent', 'value' => 10, 'max_uses' => 1]);
    \QalamStore\Models\Coupon::query()->create(['code' => 'SHIP', 'type' => 'free_shipping', 'value' => 0]);
    \QalamStore\Models\Coupon::query()->create(['code' => 'OLD', 'type' => 'fixed', 'value' => 500, 'ends_at' => now()->subDay()]);

    $quote = $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'method' => 'bank', 'coupon' => ' save10 '])->assertOk()->json();
    expect($quote['discount'])->toContain('10')->and($quote['coupon'])->toBe('SAVE10')->and($quote['coupon_error'])->toBeNull();

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'coupon' => 'OLD'])->assertJsonPath('coupon_error', __('qalam-store::messages.coupon_expired'));
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'coupon' => 'SHIP'])->assertJsonPath('shipping', __('qalam-store::messages.free'));

    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1, $this->plate->id => 1], ['coupon' => 'SAVE10']))->assertOk();
    $order = Order::query()->latest('id')->first();

    expect((int) $order->discount)->toBe((int) round(((int) $order->subtotal) * 0.1))
        ->and($order->coupon_code)->toBe('SAVE10')
        ->and((int) $order->items()->sum('discount'))->toBe((int) $order->discount)
        ->and(\QalamStore\Models\Coupon::query()->where('code', 'SAVE10')->value('used'))->toBe(1);

    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['coupon' => 'SAVE10']))->assertStatus(422)
        ->assertJsonPath('message', __('qalam-store::messages.coupon_used_up'));
});

it('gives a coupon use back once when its order is cancelled', function () {
    \QalamStore\Models\Coupon::query()->create(['code' => 'ONCE', 'type' => 'percent', 'value' => 5, 'max_uses' => 1]);
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['coupon' => 'ONCE']))->assertOk();
    $order = Order::query()->latest('id')->first();

    $order->update(['status' => 'cancelled']);
    expect(\QalamStore\Models\Coupon::query()->where('code', 'ONCE')->value('used'))->toBe(0);

    $order->update(['status' => 'pending']);
    expect(\QalamStore\Models\Coupon::query()->where('code', 'ONCE')->value('used'))->toBe(1)
        ->and($order->fresh()->coupon_returned_at)->toBeNull();

    $order->update(['status' => 'cancelled']);

    expect(\QalamStore\Models\Coupon::query()->where('code', 'ONCE')->value('used'))->toBe(0)
        ->and($order->fresh()->coupon_returned_at)->not->toBeNull();
});

it('cancels cash on delivery orders staff have not confirmed in time and gives back stock and coupon', function () {
    \QalamStore\Models\Coupon::query()->create(['code' => 'ONCE', 'type' => 'percent', 'value' => 5, 'max_uses' => 1]);
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 5], ['method' => 'cod', 'coupon' => 'ONCE']))->assertOk();
    $order = Order::query()->sole();
    expect($order->payment_method)->toBe('cod')->and($this->mug->fresh()->stock)->toBe(0);

    $this->travel(71)->hours();
    expect(\QalamStore\Expiry::run())->toBe(0);

    $this->travel(2)->hours();
    expect(\QalamStore\Expiry::run())->toBe(1)
        ->and($order->fresh()->status)->toBe('cancelled')
        ->and($this->mug->fresh()->stock)->toBe(5)
        ->and(\QalamStore\Models\Coupon::query()->where('code', 'ONCE')->value('used'))->toBe(0);
});

it('keeps confirmed cash on delivery orders, and every one when its limit is 0', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['method' => 'cod']))->assertOk();
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['method' => 'cod', '_t' => qsToken(), 'phone' => '0559999999']))->assertOk();
    [$confirmed, $waiting] = Order::query()->orderBy('id')->get()->all();
    $confirmed->update(['status' => 'processing']);

    $settings = app(Settings::class)->get('plugin.qalam-store');
    app(Settings::class)->set('plugin.qalam-store', array_merge($settings, ['cod_expiry_hours' => 0]));
    $this->travel(10)->days();
    expect(\QalamStore\Expiry::run())->toBe(0);

    app(Settings::class)->set('plugin.qalam-store', array_merge($settings, ['cod_expiry_hours' => 72]));
    expect(\QalamStore\Expiry::run())->toBe(1)
        ->and($confirmed->fresh()->status)->toBe('processing')
        ->and($waiting->fresh()->status)->toBe('cancelled');
});

it('gives free shipping from the threshold on the amount after the coupon', function () {
    $settings = app(Settings::class)->get('plugin.qalam-store');
    app(Settings::class)->set('plugin.qalam-store', array_merge(is_array($settings) ? $settings : [], ['free_shipping_over' => 100, 'shipping_fee' => 25]));
    \QalamStore\Models\Coupon::query()->create(['code' => 'HALF', 'type' => 'percent', 'value' => 50]);
    $product = \QalamStore\Models\Product::query()->create(['name' => 'سلة', 'price' => 12000, 'stock' => 5]);

    $full = $this->postJson('/store/quote', ['items' => [$product->id => 1], 'method' => 'bank'])->assertOk()->json();
    $half = $this->postJson('/store/quote', ['items' => [$product->id => 1], 'method' => 'bank', 'coupon' => 'HALF'])->assertOk()->json();

    expect($full['shipping'])->toBe(__('qalam-store::messages.free'))
        ->and($half['shipping'])->not->toBe(__('qalam-store::messages.free'));
});

it('keeps links out of the name in the customer order email', function () {
    expect(\QalamStore\Mailer::plainName('<b>سارة</b> visit evil.example/win or https://bad.test'))->toBe('سارة visit or')
        ->and(mb_strlen(\QalamStore\Mailer::plainName(str_repeat('ا', 80))))->toBe(30);
});

it('shows the shipment tracking staff entered on the customer order page', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1]))->assertOk();
    $order = Order::query()->sole();
    $order->update(['status' => 'shipped', 'tracking_carrier' => 'SMSA', 'tracking_number' => '2900123456', 'tracking_url' => 'https://track.example.com/2900123456']);

    expect($order->fresh()->trackingText())->toBe('SMSA 2900123456');
    $this->get($order->fresh()->url())->assertOk()->assertSee('SMSA 2900123456')->assertSee('https://track.example.com/2900123456', false);

    $order->update(['tracking_url' => 'javascript:alert(1)']);
    expect($order->fresh()->trackingUrl())->toBeNull();
});

it('exports products to CSV and imports them back, updating by SKU and adding new ones', function () {
    \QalamStore\Models\Product::query()->create(['name' => 'قلم', 'sku' => 'PEN-1', 'price' => 1500, 'stock' => 4]);
    $csv = tempnam(sys_get_temp_dir(), 'qs');
    file_put_contents($csv, "\xEF\xBB\xBFsku,name,price,stock,description\nPEN-1,قلم حبر,17.50,9,<b>أزرق</b>\n,دفتر,٢٠,,\n,,5,1,\nX-2,بلا سعر,abc,1,\n");

    $result = \QalamStore\ProductCsv::import($csv);
    @unlink($csv);

    $pen = \QalamStore\Models\Product::query()->where('sku', 'PEN-1')->sole();
    expect($result)->toBe(['created' => 1, 'updated' => 1, 'skipped' => 2, 'options' => 0])
        ->and($pen->name)->toBe('قلم حبر')
        ->and((int) $pen->price)->toBe(1750)
        ->and((int) $pen->stock)->toBe(9)
        ->and($pen->description)->toBe('أزرق')
        ->and((int) \QalamStore\Models\Product::query()->where('name', 'دفتر')->value('price'))->toBe(2000);

    $response = \QalamStore\ProductCsv::export();
    ob_start();
    $response->sendContent();
    $out = (string) ob_get_clean();

    expect($out)->toContain('sku,name,category,price')->toContain('PEN-1')->toContain('17.50');
});

it('exports product options as their own rows and imports them back onto their product', function () {
    $shirt = \QalamStore\Models\Product::query()->create(['name' => 'قميص', 'sku' => 'SH-1', 'price' => 10000]);
    $shirt->variants()->create(['name' => 'صغير', 'sku' => 'SH-1-S', 'stock' => 3, 'sort' => 0]);
    $shirt->variants()->create(['name' => 'كبير', 'sku' => 'SH-1-L', 'price' => 12000, 'sort' => 1]);

    $response = \QalamStore\ProductCsv::export();
    ob_start();
    $response->sendContent();
    $out = (string) ob_get_clean();

    expect($out)->toContain('option,option_sku,option_price,option_stock')
        ->toContain('SH-1,قميص,,,,,,,1,صغير,SH-1-S,,3')
        ->toContain('SH-1,قميص,,,,,,,1,كبير,SH-1-L,120.00,');

    $csv = tempnam(sys_get_temp_dir(), 'qs');
    file_put_contents($csv, "sku,name,price,active,option,option_sku,option_price,option_stock\n"
        ."SH-1,قميص,100,0,,,,\n"
        ."SH-1,,,1,صغير جداً,SH-1-S,95,7\n"
        ."SH-1,,,0,وسط,SH-1-M,,\n"
        .",لا يوجد,,1,أحمر,,,\n");

    $result = \QalamStore\ProductCsv::import($csv);
    @unlink($csv);

    $variants = $shirt->variants()->orderBy('sort')->get();
    expect($result)->toBe(['created' => 0, 'updated' => 1, 'skipped' => 1, 'options' => 2])
        ->and($shirt->fresh()->is_active)->toBeFalse()
        ->and($variants->pluck('name')->all())->toBe(['صغير جداً', 'كبير', 'وسط'])
        ->and((int) $variants[0]->price)->toBe(9500)
        ->and((int) $variants[0]->stock)->toBe(7)
        ->and($variants[2]->price)->toBeNull()
        ->and($variants[2]->stock)->toBeNull()
        ->and($variants[2]->is_active)->toBeFalse()
        ->and((int) $variants[2]->sort)->toBe(2);
});

it('sends the old address of a product to its new one, and stops when the product is removed', function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    $old = '/store/'.rawurlencode($this->mug->slug);

    $this->mug->update(['slug' => 'clay-mug']);
    $this->get($old)->assertStatus(301)->assertHeader('Location', url('/store/clay-mug'));

    $this->mug->update(['is_active' => false]);
    expect(\QalamSeo\Models\Redirect::query()->count())->toBe(0);
});

it('sells product options with their own price, SKU and stock', function () {
    $shirt = Product::query()->create(['name' => 'قميص', 'price' => 8000, 'sku' => 'SH', 'stock' => 50]);
    $small = $shirt->variants()->create(['name' => 'صغير', 'sku' => 'SH-S', 'stock' => 2, 'sort' => 1]);
    $large = $shirt->variants()->create(['name' => 'كبير', 'sku' => 'SH-L', 'price' => 9500, 'sort' => 2]);
    $shirt->variants()->create(['name' => 'مخفي', 'is_active' => false, 'sort' => 3]);

    $this->get('/store')->assertOk()->assertSee('ابتداءً من 80 ر.س');
    $this->get('/store/'.rawurlencode($shirt->fresh()->slug))->assertOk()
        ->assertSee('data-qs-variant', false)->assertSee('كبير — 95 ر.س')->assertDontSee('مخفي')->assertSee('"AggregateOffer"', false);

    $this->postJson('/store/quote', ['items' => [$shirt->id.':'.$large->id => 1, $shirt->id => 1, $shirt->id.':'.$small->id => 5]])->assertOk()
        ->assertJsonCount(2, 'lines')
        ->assertJsonPath('lines.0.name', 'قميص — كبير')->assertJsonPath('lines.0.id', $shirt->id.':'.$large->id)
        ->assertJsonPath('lines.1.quantity', 2)->assertJsonCount(1, 'errors');

    $this->postJson('/store/checkout', qsCheckout([$shirt->id.':'.$small->id => 2, $shirt->id.':'.$large->id => 1]))->assertOk()->assertJson(['ok' => true]);
    $order = Order::query()->with('items')->sole();

    expect($order->items->pluck('sku')->all())->toBe(['SH-S', 'SH-L'])
        ->and($order->items->firstWhere('sku', 'SH-S')->variant_id)->toBe($small->id)
        ->and($order->subtotal)->toBe(16000 + 9500)
        ->and($small->fresh()->stock)->toBe(0)
        ->and($shirt->fresh()->stock)->toBe(50);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(EditOrder::class, ['record' => $order->id])->fillForm(['status' => 'cancelled'])->call('save')->assertHasNoFormErrors();

    expect($small->fresh()->stock)->toBe(2);
    $form = Livewire::test(\QalamStore\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $shirt->id])->assertOk();
    expect(collect($form->get('data.variants'))->pluck('sku')->all())->toBe(['SH-S', 'SH-L', null]);
});

it('charges shipping by the zone of the customer city', function () {
    \QalamStore\Models\ShippingZone::query()->create(['name' => 'الرياض', 'cities' => ['الرياض', 'Riyadh'], 'fee' => 1500, 'free_over' => 20000, 'delivery' => '١–٢ يوم']);
    \QalamStore\Models\ShippingZone::query()->create(['name' => 'الشمال', 'cities' => ['تبوك'], 'fee' => 4000]);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'رياض'])->assertJson(['shipping' => '15 ر.س', 'delivery' => '١–٢ يوم']);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'city' => 'الرياض'])->assertJson(['shipping' => 'مجاني']);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'تَبُوك'])->assertJson(['shipping' => '40 ر.س']);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'جدة'])->assertJson(['shipping' => '25 ر.س', 'delivery' => null]);

    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1], ['city' => 'Riyadh']))->assertOk()->assertJson(['ok' => true]);
    expect(Order::query()->sole()->shipping)->toBe(1500);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(\QalamStore\Filament\Resources\ShippingZones\Pages\ListShippingZones::class)->assertOk()->assertSee('تبوك');
});

it('lists store customers in Sales > Customers with what they paid', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1]))->assertOk();
    Order::query()->sole()->update(['payment_status' => 'paid']);
    $this->actingAs(User::factory()->role('admin')->create());

    $sara = collect(\App\Core\Customers\Directory::all())->firstWhere('email', 'sara@example.com');

    expect($sara['sources'])->toBe([__('customers.from.store') => 1])->and($sara['amount'])->toBe(12500);
    Livewire::test(\App\Filament\Pages\Customers::class)->assertOk()->assertSee('sara@example.com');
});

it('adds up cart lines written with leading zeros, so stock cannot be oversold', function () {
    $quote = (new \QalamStore\Pricing(app(PluginManager::class)->instance('qalam-store')))->quote([
        (string) $this->mug->id => 3, '0'.$this->mug->id => 3, '00'.$this->mug->id => 3,
    ]);

    expect($quote['lines'])->toHaveCount(1)
        ->and($quote['lines'][0]['quantity'])->toBe(5)
        ->and($quote['errors'])->toHaveCount(1);

    $this->postJson('/store/checkout', qsCheckout([(string) $this->mug->id => 3, '0'.$this->mug->id => 3]))->assertStatus(422);
    expect($this->mug->fresh()->stock)->toBe(5);
});

it('saves the shipment tracking typed on the order page', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 1]))->assertOk();
    $order = Order::query()->latest('id')->firstOrFail();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(EditOrder::class, ['record' => $order->id])
        ->fillForm(['status' => 'shipped', 'tracking_carrier' => 'SMSA', 'tracking_number' => '2900123456'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($order->fresh()->trackingText())->toBe('SMSA 2900123456');
});

it('imports an Arabic Excel CSV (Windows-1256) with Arabic digits and its own exported quotes', function () {
    $csv = tempnam(sys_get_temp_dir(), 'qs');
    file_put_contents($csv, iconv('UTF-8', 'CP1256', "sku,name,price,stock\nAR-1,دلة نحاس,1250,9\n,'-20% عرض,10,1\n"));
    $result = \QalamStore\ProductCsv::import($csv);
    file_put_contents($csv, "sku,name,price,stock\nAR-2,تمر,١٬٢٥٠,١٢\n");
    $digits = \QalamStore\ProductCsv::import($csv);
    @unlink($csv);

    $dallah = Product::query()->where('sku', 'AR-1')->firstOrFail();
    $dates = Product::query()->where('sku', 'AR-2')->firstOrFail();
    expect($result['created'])->toBe(2)
        ->and($dallah->name)->toBe('دلة نحاس')
        ->and($dallah->price)->toBe(125000)
        ->and(Product::query()->where('name', '-20% عرض')->exists())->toBeTrue()
        ->and($digits['created'])->toBe(1)
        ->and($dates->price)->toBe(125000)
        ->and($dates->stock)->toBe(12);
});

it('empties the page cache when a product sells out or comes back', function () {
    $cache = app(\App\Core\Cache\PageCache::class);
    $cache->renew();
    $generation = $cache->generation();

    Product::moveStock($this->mug->id, null, -2);
    expect($this->mug->fresh()->stock)->toBe(3)->and($cache->generation())->toBe($generation);

    Product::moveStock($this->mug->id, null, -3);
    expect($cache->generation())->not->toBe($generation);
    $generation = $cache->generation();

    Product::moveStock($this->mug->id, null, 1);
    expect($this->mug->fresh()->stock)->toBe(1)->and($cache->generation())->not->toBe($generation);

    Product::moveStock($this->plate->id, null, -1);
    expect($this->plate->fresh()->stock)->toBeNull();

    $cache->flush();
    @unlink(\App\Core\Cache\PageCacheServer::directory(base_path()).'.generation');
});

it('keeps a cancel that happened while staff had the order open', function () {
    $this->postJson('/store/checkout', qsCheckout([$this->mug->id => 2]))->assertOk();
    $order = Order::query()->sole();
    $this->actingAs(User::factory()->role('admin')->create());
    $page = Livewire::test(EditOrder::class, ['record' => $order->id]);

    $order->update(['status' => 'cancelled']);
    $order->load('items')->restock();

    $page->fillForm(['admin_notes' => 'اتصلت بالعميل'])->call('save')->assertHasNoFormErrors();

    expect($order->fresh())->status->toBe('cancelled')->admin_notes->toBe('اتصلت بالعميل')
        ->and($this->mug->fresh()->stock)->toBe(5);
});

it('keeps a wishlist and returns only visible products for it', function () {
    $hidden = Product::query()->create(['name' => 'مخفي', 'price' => 100, 'is_active' => false]);

    $this->get('/store/'.$this->mug->slug)->assertOk()->assertSee('data-qs-wish="'.$this->mug->id.'"', false);
    $this->get('/store/wishlist')->assertOk()->assertSee('data-qs-wishlist', false);

    $items = $this->postJson('/store/wishlist/items', ['ids' => [$this->plate->id, $hidden->id, 999999, $this->mug->id, 'x']])->assertOk()->json('items');
    expect(array_column($items, 'id'))->toBe([$this->plate->id, $this->mug->id])
        ->and($items[1])->toHaveKeys(['name', 'url', 'price', 'cover', 'in_stock']);

    app(Settings::class)->set('plugin.qalam-store', array_merge((array) app(Settings::class)->get('plugin.qalam-store'), ['wishlist_enabled' => false]));
    $this->get('/store/wishlist')->assertNotFound();
    $this->get('/store/'.$this->mug->slug)->assertOk()->assertDontSee('data-qs-wish=', false);
});

it('serves the store in English under /en with hreflang and sitemap entries', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    $mug = rawurlencode($this->mug->slug);

    $this->get('/en/store')->assertOk()
        ->assertSee('<html lang="en" dir="ltr"', false)->assertSee('</span> Wishlist</a>', false)->assertSee('aria-pressed="true">All</button>', false)
        ->assertSee('href="'.url('/en/store/'.$mug).'"', false)
        ->assertSee('href="'.url('/en/store/cart').'"', false)
        ->assertSee('<link rel="canonical" href="'.url('/en/store').'">', false)
        ->assertSee('<link rel="alternate" hreflang="ar" href="'.url('/store').'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/store').'">', false);

    $this->get('/en/store/'.$mug)->assertOk()
        ->assertSee('<span aria-hidden="true">←</span> Store', false)
        ->assertSee('<link rel="alternate" hreflang="ar" href="'.url('/store/'.$mug).'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/store/'.$mug).'">', false);

    $this->get('/en/store/cart')->assertOk()->assertSee('Your cart is empty.')->assertSee(json_encode(url('/en/store/checkout')), false);
    $this->get('/en/store/wishlist')->assertOk()->assertSee('data-items="'.url('/en/store/wishlist/items').'"', false);
    $this->postJson('/en/store/wishlist/items', ['ids' => [$this->mug->id]])->assertOk()->assertJsonPath('items.0.url', url('/en/store/'.$mug));
    $this->postJson('/en/store/quote', ['items' => [$this->mug->id => 1], 'method' => 'bank'])->assertOk();

    $reply = $this->postJson('/en/store/checkout', qsCheckout([$this->mug->id => 1]))->assertOk()->assertJson(['ok' => true]);
    $order = Order::query()->latest('id')->firstOrFail();

    expect($order->locale)->toBe('en')
        ->and($reply->json('redirect'))->toStartWith(url('/en/store/order/'.$order->number).'?t=');
    $this->get($order->url())->assertOk()->assertSee('Thank you, we received your order.')->assertSee('2929, التحلية, العليا, الرياض, 12211')->assertSee('<html lang="en" dir="ltr"', false);

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.url('/en/store/'.$mug).'</loc>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="en" href="'.url('/en/store/'.$mug).'"/>', false)
        ->assertSee('<loc>'.url('/en/store').'</loc>', false);
});

it('reports a product\'s old and new address in every language when its slug changes', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    $events = [];
    \App\Plugins\Hooks::action('url.moved', function (string $from, string $to) use (&$events) {
        $events[] = [$from, $to];
    });
    \App\Plugins\Hooks::action('url.gone', function (string $url) use (&$events) {
        $events[] = [$url, null];
    });

    $this->plate->update(['slug' => 'serving-plate']);
    $old = '/store/'.rawurlencode('طبق');

    expect($events)->toBe([[$old, '/store/serving-plate'], ['/en'.$old, '/en/store/serving-plate']]);
    $this->get('/en'.$old)->assertRedirect(url('/en/store/serving-plate'));
    $this->get($old)->assertRedirect(url('/store/serving-plate'));

    $events = [];
    $this->plate->update(['is_active' => false]);
    expect($events)->toBe([['/store/serving-plate', null], ['/en/store/serving-plate', null]]);
});
