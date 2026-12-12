<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use QalamStore\Filament\Resources\Orders\Pages\EditOrder;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Models\ShippingZone;
use QalamStore\Shipping\CarrierException;
use QalamStore\Shipping\CarriersPage;
use QalamStore\Shipping\Config;
use QalamStore\Shipping\Shipments;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

const QC_PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

function qcOrder(array $overrides = [], array $items = []): Order
{
    test()->postJson('/store/checkout', array_merge([
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'city' => 'جدة', 'district' => 'الروضة', 'street' => 'شارع الأمير سلطان', 'building' => '2929', 'postal_code' => '23435',
        'method' => 'cod', 'items' => json_encode($items ?: [test()->mug->id => 2]), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ], $overrides))->assertOk()->assertJson(['ok' => true]);

    return Order::query()->latest('id')->firstOrFail();
}

function qcCarriers(array $overrides = []): void
{
    Config::save(array_merge([
        'smsa_enabled' => true, 'smsa_test' => true, 'smsa_api_key' => 'smsa-secret-key',
        'aramex_enabled' => true, 'aramex_test' => false, 'aramex_username' => 'api@example.com', 'aramex_password' => 'aramex-secret-pass',
        'aramex_account_number' => '20016', 'aramex_account_pin' => '331421', 'aramex_account_entity' => 'RUH', 'aramex_account_country' => 'SA',
        'shipper_name' => 'متجر قلم', 'shipper_phone' => '0500000000', 'shipper_city' => 'الرياض', 'shipper_street' => 'العليا', 'default_weight' => 0.5,
    ], $overrides));
}

function qcStatusHooks(): ArrayObject
{
    $fired = new ArrayObject;
    Hooks::action('qalam-store.order_status', fn ($order, string $status) => $fired->append($status));

    return $fired;
}

beforeEach(function () {
    app(Settings::class)->set('plugin.qalam-store', ['shipping_fee' => 25, 'free_shipping_over' => 0]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $this->mug = Product::query()->create(['name' => 'كوب فخاري', 'price' => 10000, 'stock' => 50, 'weight' => 1.25]);
    $this->plate = Product::query()->create(['name' => 'طبق', 'price' => 5000]);
    Http::preventStrayRequests();
});

it('keeps carrier secrets encrypted, never shows them back and keeps them when left blank', function () {
    \QalamSaudiBusiness\Config::save(['region' => 'saudi', 'city' => 'الدمام', 'district' => 'الشاطئ', 'street' => 'الخليج', 'phone' => '0130000000']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CarriersPage::class)
        ->assertFormSet(['shipper_city' => 'الدمام', 'shipper_district' => 'الشاطئ', 'smsa_api_key' => null])
        ->fillForm(['smsa_enabled' => true, 'smsa_api_key' => 'smsa-live-123', 'aramex_password' => 'pa$$', 'aramex_account_pin' => '4321', 'shipper_city' => 'الخبر'])
        ->call('save')->assertHasNoFormErrors();

    $stored = app(Settings::class)->get(Config::KEY);
    expect($stored['smsa_api_key'])->toStartWith('enc:')->not->toContain('smsa-live-123')
        ->and($stored['aramex_password'])->toStartWith('enc:')
        ->and(json_encode($stored))->not->toContain('pa$$')
        ->and(Config::resolved()['smsa_api_key'])->toBe('smsa-live-123')
        ->and($stored['shipper_city'])->toBe('الخبر');

    Livewire::test(CarriersPage::class)
        ->assertFormSet(['smsa_api_key' => null, 'aramex_password' => null, 'shipper_city' => 'الخبر'])
        ->assertDontSee('smsa-live-123')
        ->fillForm(['smsa_api_key' => '', 'smsa_test' => false])
        ->call('save')->assertHasNoFormErrors();

    expect(Config::resolved())->smsa_api_key->toBe('smsa-live-123')->aramex_password->toBe('pa$$')->smsa_test->toBeFalse();

    Livewire::test(CarriersPage::class)->fillForm(['smsa_api_key' => 'smsa-new'])->call('save');
    expect(Config::resolved()['smsa_api_key'])->toBe('smsa-new');
});

it('tests a carrier connection from the settings page', function () {
    qcCarriers();
    Http::fake([
        'ecomapis-sandbox.azurewebsites.net/*' => Http::response(['message' => 'Unauthorized'], 401),
        'ws.aramex.net/*' => Http::response(['HasErrors' => false, 'Notifications' => [], 'TotalAmount' => ['CurrencyCode' => 'SAR', 'Value' => 20]]),
    ]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CarriersPage::class)->callAction('test_smsa')->assertNotified(__('qalam-store::shipping.test_failed'));
    Livewire::test(CarriersPage::class)->callAction('test_aramex')->assertNotified(__('qalam-store::shipping.test_ok', ['carrier' => 'Aramex']));

    Http::assertSent(fn (Request $r) => $r->hasHeader('apikey', 'smsa-secret-key') && str_starts_with($r->url(), 'https://ecomapis-sandbox.azurewebsites.net/'));
    Http::assertSent(fn (Request $r) => $r->url() === 'https://ws.aramex.net/ShippingAPI.V2/RateCalculator/Service_1_0.svc/json/CalculateRate' && $r['ClientInfo']['AccountPin'] === '331421');
});

it('creates an SMSA shipment with the cash on delivery amount and marks the order shipped once', function () {
    qcCarriers();
    $order = qcOrder();
    $fired = qcStatusHooks();
    Http::fake(['https://ecomapis-sandbox.azurewebsites.net/api/shipment/b2c/new' => Http::response(['sawb' => '231200000001', 'waybills' => [['awb' => '231200000001', 'awbFile' => base64_encode(QC_PDF)]]])]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(EditOrder::class, ['record' => $order->id])
        ->assertFormFieldExists('status')
        ->callAction('createShipment', data: ['carrier' => 'smsa', 'weight' => 2.5])
        ->assertHasNoActionErrors()
        ->assertFormSet(['tracking_number' => '231200000001', 'status' => 'shipped']);

    $order->refresh();
    expect($order)->tracking_carrier->toBe('SMSA')->tracking_number->toBe('231200000001')->status->toBe('shipped')
        ->shipment_carrier->toBe('smsa')->shipment_status->toBe('created')
        ->and($order->trackingUrl())->toBe('https://smsaexpress.com/trackingdetails?tracknumbers=231200000001')
        ->and($fired->getArrayCopy())->toBe(['shipped']);

    Http::assertSent(fn (Request $r) => $r->hasHeader('apikey', 'smsa-secret-key')
        && $r['CODAmount'] === round($order->total / 100, 2) && $r['CODAmount'] > 0
        && $r['Weight'] === 2.5 && $r['OrderNumber'] === $order->number
        && $r['ConsigneeAddress']['City'] === 'جدة' && $r['ConsigneeAddress']['ContactPhoneNumber'] === '0551234567'
        && $r['ShipperAddress']['City'] === 'الرياض');
});

it('creates an Aramex shipment, with COD only for unpaid cash on delivery orders', function () {
    qcCarriers();
    $cod = qcOrder([], [$this->mug->id => 2, $this->plate->id => 1]);
    $bank = qcOrder();
    $bank->update(['payment_status' => 'paid']);
    Http::fake(['https://ws.aramex.net/ShippingAPI.V2/Shipping/Service_1_0.svc/json/CreateShipments' => Http::sequence()
        ->push(['HasErrors' => false, 'Notifications' => [], 'Shipments' => [['ID' => '44000001', 'HasErrors' => false, 'Notifications' => [], 'ShipmentLabel' => ['LabelURL' => 'https://ws.aramex.net/content/rpt_cache/44000001.pdf']]]])
        ->push(['HasErrors' => false, 'Notifications' => [], 'Shipments' => [['ID' => '44000002', 'HasErrors' => false, 'Notifications' => [], 'ShipmentLabel' => ['LabelURL' => 'http://evil.example/x.pdf']]]])]);

    Shipments::create($cod, 'aramex');
    Shipments::create($bank, 'aramex');

    expect($cod->fresh())->tracking_carrier->toBe('Aramex')->tracking_number->toBe('44000001')->shipment_label->toBe('https://ws.aramex.net/content/rpt_cache/44000001.pdf')
        ->and($bank->fresh())->tracking_number->toBe('44000002')->shipment_label->toBeNull();

    $sent = Http::recorded()->map(fn ($pair) => $pair[0]->data())->values();
    $first = $sent[0]['Shipments'][0];
    expect($sent[0]['ClientInfo'])->toMatchArray(['UserName' => 'api@example.com', 'AccountNumber' => '20016', 'AccountEntity' => 'RUH', 'AccountCountryCode' => 'SA'])
        ->and($first['Details'])->toMatchArray(['NumberOfPieces' => 3, 'Services' => 'CODS', 'ProductGroup' => 'DOM', 'ActualWeight' => ['Unit' => 'KG', 'Value' => 3.0]])
        ->and($first['Details']['CashOnDeliveryAmount'])->toBe(['CurrencyCode' => 'SAR', 'Value' => round($cod->total / 100, 2)])
        ->and($first['Consignee']['PartyAddress']['City'])->toBe('جدة')
        ->and($first['ShippingDateTime'])->toMatch('~^/Date\(\d+\)/$~')
        ->and($sent[1]['Shipments'][0]['Details']['Services'])->toBe('')
        ->and($sent[1]['Shipments'][0]['Details'])->not->toHaveKey('CashOnDeliveryAmount');
});

it('refuses a second shipment until the first is removed', function () {
    qcCarriers();
    $order = qcOrder();
    Http::fake(['ecomapis-sandbox.azurewebsites.net/api/shipment/b2c/new' => Http::sequence()->push(['sawb' => '231200000001'])->push(['sawb' => '231200000002'])]);

    Shipments::create($order, 'smsa');
    expect(fn () => Shipments::create($order->fresh(), 'smsa'))->toThrow(CarrierException::class, __('qalam-store::shipping.error_duplicate'))
        ->and(fn () => Shipments::create($order->fresh(), 'aramex'))->toThrow(CarrierException::class);
    Http::assertSentCount(1);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(EditOrder::class, ['record' => $order->id])->assertActionHidden('createShipment')->assertActionVisible('printLabel')
        ->callAction('clearShipment')->assertActionVisible('createShipment');

    expect($order->fresh())->shipment_carrier->toBeNull()->tracking_number->toBeNull();
    Shipments::create($order->fresh(), 'smsa');
    expect($order->fresh()->tracking_number)->toBe('231200000002');
});

it('shows carrier errors as a readable notification and saves nothing', function () {
    qcCarriers();
    $order = qcOrder();
    $smsa = new ArrayObject([
        Http::response(['errors' => ['ConsigneeAddress.City' => ['<b>City</b> is invalid']]], 400),
        Http::response(['errors' => ['ConsigneeAddress.City' => ['<b>City</b> is invalid']]], 400),
        Http::response(['sawb' => '<script>']),
    ]);
    Http::fake([
        'ecomapis-sandbox.azurewebsites.net/*' => function () use ($smsa) {
            $next = $smsa->getArrayCopy()[0] ?? null;
            $smsa->exchangeArray(array_slice($smsa->getArrayCopy(), 1));

            return $next ?? throw new ConnectionException('timed out');
        },
        'ws.aramex.net/*' => Http::response(['HasErrors' => true, 'Notifications' => [], 'Shipments' => [['ID' => null, 'HasErrors' => true, 'Notifications' => [['Code' => 'ERR52', 'Message' => 'Consignee City is invalid']]]]]),
    ]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(EditOrder::class, ['record' => $order->id])
        ->callAction('createShipment', data: ['carrier' => 'smsa', 'weight' => 1])
        ->assertNotified(__('qalam-store::shipping.create_failed'));

    expect(fn () => Shipments::create($order->fresh(), 'smsa'))->toThrow(CarrierException::class, 'SMSA: City is invalid')
        ->and(fn () => Shipments::create($order->fresh(), 'aramex'))->toThrow(CarrierException::class, 'Aramex: ERR52 Consignee City is invalid')
        ->and($order->fresh())->shipment_carrier->toBeNull()->shipment_status->toBeNull()->tracking_number->toBeNull()->status->toBe('pending');

});

it('keeps a shipment the carrier may have made when its answer is unclear or lost, until staff clear it', function () {
    qcCarriers();
    $order = qcOrder();
    $smsa = new ArrayObject([Http::response(['sawb' => '<script>']), Http::response(['message' => 'Internal error'], 503)]);
    Http::fake([
        'ecomapis-sandbox.azurewebsites.net/*' => function () use ($smsa) {
            $next = $smsa->getArrayCopy()[0] ?? null;
            $smsa->exchangeArray(array_slice($smsa->getArrayCopy(), 1));

            return $next ?? throw new ConnectionException('timed out');
        },
    ]);

    expect(fn () => Shipments::create($order->fresh(), 'smsa'))->toThrow(CarrierException::class, __('qalam-store::shipping.error_uncertain'))
        ->and($order->fresh()->shipment_status)->toBe('creating')
        ->and(fn () => Shipments::create($order->fresh(), 'smsa'))->toThrow(CarrierException::class, __('qalam-store::shipping.error_duplicate'));

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(EditOrder::class, ['record' => $order->id])->assertActionHidden('createShipment')->assertActionVisible('clearShipment');

    Shipments::clear($order->fresh());
    expect(fn () => Shipments::create($order->fresh(), 'smsa'))->toThrow(CarrierException::class, __('qalam-store::shipping.error_uncertain'))
        ->and($order->fresh()->shipment_status)->toBe('creating');

    Shipments::clear($order->fresh());
    expect(fn () => Shipments::create($order->fresh(), 'smsa'))->toThrow(CarrierException::class, __('qalam-store::shipping.error_uncertain'))
        ->and($order->fresh())->shipment_status->toBe('creating')->tracking_number->toBeNull()->status->toBe('pending');
});

it('downloads labels only for staff who manage sales, straight from the carrier', function () {
    qcCarriers();
    $order = qcOrder();
    Http::fake([
        'ecomapis-sandbox.azurewebsites.net/api/shipment/b2c/new' => Http::response(['sawb' => '231200000001']),
        'ecomapis-sandbox.azurewebsites.net/api/shipment/b2c/query/231200000001' => Http::response(['waybills' => [['awb' => '231200000001', 'awbFile' => base64_encode(QC_PDF)]]]),
    ]);
    Shipments::create($order, 'smsa');
    $url = route('qalam-store.shipment-label', ['order' => $order->id]);

    $this->get($url)->assertForbidden();
    $this->actingAs(User::factory()->role('editor')->create())->get($url)->assertForbidden();

    $response = $this->actingAs(User::factory()->role('admin')->create())->get($url)->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="label-231200000001.pdf"');
    expect($response->getContent())->toBe(QC_PDF)
        ->and(collect(\Illuminate\Support\Facades\Storage::disk('public')->allFiles())->filter(fn ($f) => str_ends_with($f, '.pdf'))->all())->toBe([]);

    $this->get(route('qalam-store.shipment-label', ['order' => qcOrder()->id]))->assertStatus(502);
});

it('tracks open shipments and marks delivered orders completed without messaging twice', function () {
    qcCarriers();
    $smsa = qcOrder();
    $aramex = qcOrder();
    Http::fake([
        'ecomapis-sandbox.azurewebsites.net/api/shipment/b2c/new' => Http::response(['sawb' => '231200000001']),
        'ws.aramex.net/ShippingAPI.V2/Shipping/*' => Http::response(['HasErrors' => false, 'Shipments' => [['ID' => '44000001', 'HasErrors' => false]]]),
        'ecomapis-sandbox.azurewebsites.net/api/track/single/231200000001' => Http::response(['AWB' => '231200000001', 'isDelivered' => true, 'Scans' => [
            ['ScanType' => 'OD', 'ScanDescription' => 'Out for Delivery', 'ScanDateTime' => '2026-12-06T08:00:00'],
            ['ScanType' => 'DL', 'ScanDescription' => 'Delivered', 'ScanDateTime' => '2026-12-06T12:00:00'],
        ]]),
        'ws.aramex.net/ShippingAPI.V2/Tracking/*' => Http::response(['HasErrors' => false, 'TrackingResults' => [
            ['Key' => '44000001', 'Value' => [['UpdateCode' => 'SH003', 'UpdateDescription' => 'Out for <i>Delivery</i>']]],
            ['Key' => '99999999', 'Value' => [['UpdateCode' => 'SH005', 'UpdateDescription' => 'Delivered']]],
        ]]),
    ]);
    Shipments::create($smsa, 'smsa');
    Shipments::create($aramex, 'aramex');
    $fired = qcStatusHooks();

    expect(Shipments::track())->toBe(2);
    expect(Shipments::track())->toBe(1);

    expect($smsa->fresh())->status->toBe('completed')->shipment_status->toBe('delivered')->shipment_status_text->toBe('Delivered')
        ->and($aramex->fresh())->status->toBe('shipped')->shipment_status->toBe('in_transit')->shipment_status_text->toBe('Out for Delivery')
        ->and($fired->getArrayCopy())->toBe(['completed']);

    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->description);
    expect($events)->toContain('qalam-store:track-shipments');
});

it('prices a zone with the live Aramex rate and falls back to its fixed fee', function () {
    qcCarriers();
    ShippingZone::query()->create(['name' => 'الغربية', 'cities' => ['جدة'], 'fee' => 1500, 'rate_carrier' => 'aramex']);
    Http::fake(['https://ws.aramex.net/ShippingAPI.V2/RateCalculator/Service_1_0.svc/json/CalculateRate' => Http::sequence()
        ->push(['HasErrors' => false, 'TotalAmount' => ['CurrencyCode' => 'SAR', 'Value' => 33.5]])
        ->push(['HasErrors' => true, 'Notifications' => [['Code' => 'ERR', 'Message' => 'down']]])
        ->push(['HasErrors' => false, 'TotalAmount' => ['CurrencyCode' => 'USD', 'Value' => 9]])]);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => ' جده '])->assertJson(['shipping' => '33.50 ر.س']);
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'جدة'])->assertJson(['shipping' => '33.50 ر.س']);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r['DestinationAddress']['City'] === 'جدة' && (float) $r['ShipmentDetails']['ActualWeight']['Value'] === 2.0);

    Cache::flush();
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'جدة'])->assertJson(['shipping' => '15 ر.س']);
    Cache::flush();
    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'جدة'])->assertJson(['shipping' => '15 ر.س']);

    Cache::flush();
    Http::fake(['ws.aramex.net/*' => fn () => throw new ConnectionException('timed out')]);
    $order = qcOrder();
    expect($order->shipping)->toBe(1500);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 1], 'city' => 'الرياض'])->assertJson(['shipping' => '25 ر.س']);
});

it('prices checkout from a cached carrier quote only, and caps live quotes per minute', function () {
    qcCarriers();
    ShippingZone::query()->create(['name' => 'الغربية', 'cities' => ['جدة'], 'fee' => 1500, 'rate_carrier' => 'aramex']);
    Http::fake(['ws.aramex.net/*' => Http::response(['HasErrors' => false, 'TotalAmount' => ['CurrencyCode' => 'SAR', 'Value' => 33.5]])]);

    expect(qcOrder()->shipping)->toBe(1500);
    Http::assertSentCount(0);

    $this->postJson('/store/quote', ['items' => [$this->mug->id => 2], 'city' => 'جدة'])->assertJson(['shipping' => '33.50 ر.س']);
    expect(qcOrder()->shipping)->toBe(3350);
    Http::assertSentCount(1);

    Cache::flush();
    $this->freezeTime();
    $plate = Product::query()->create(['name' => 'صحن', 'price' => 1000, 'stock' => 500, 'weight' => 1]);

    foreach (range(1, \QalamStore\Shipping\LiveRates::BUDGET + 5) as $quantity) {
        $this->postJson('/store/quote', ['items' => [$plate->id => $quantity], 'city' => 'جدة'])->assertOk();
    }

    Http::assertSentCount(1 + \QalamStore\Shipping\LiveRates::BUDGET);
    $this->postJson('/store/quote', ['items' => [$plate->id => 60], 'city' => 'جدة'])->assertJson(['shipping' => '15 ر.س']);

    $this->travel(1)->minutes();
    $this->postJson('/store/quote', ['items' => [$plate->id => 61], 'city' => 'جدة'])->assertJson(['shipping' => '33.50 ر.س']);
});

it('lets only allowed staff manage carriers and shipments', function () {
    qcCarriers();
    $order = qcOrder();
    $sales = Role::findOrCreate('sales-staff', 'web');
    $sales->givePermissionTo('sales.manage');
    $seller = User::factory()->create();
    $seller->assignRole($sales);

    $this->actingAs(User::factory()->role('editor')->create());
    $this->get(CarriersPage::getUrl())->assertForbidden();
    $this->get(\QalamStore\Filament\Resources\Orders\OrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();

    $this->actingAs($seller);
    $this->get(CarriersPage::getUrl())->assertForbidden();
    Livewire::test(EditOrder::class, ['record' => $order->id])->assertActionVisible('createShipment');

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(CarriersPage::class)->assertOk()->assertSee(__('qalam-store::shipping.carriers'))->assertDontSee('smsa-secret-key')->assertDontSee('aramex-secret-pass');
});
