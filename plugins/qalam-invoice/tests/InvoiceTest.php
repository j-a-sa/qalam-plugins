<?php

use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QalamInvoice\Config;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;
use QalamInvoice\Filament\Resources\Invoices\Pages\CreateInvoice;
use QalamInvoice\Filament\Resources\Invoices\Pages\EditInvoice;
use QalamInvoice\Filament\Resources\Invoices\Pages\ListInvoices;
use QalamInvoice\Filament\Resources\Invoices\Pages\ViewInvoice;
use QalamInvoice\Filament\SettingsPage;
use QalamInvoice\Http\InvoiceController;
use QalamInvoice\Issuer;
use QalamInvoice\IssueException;
use QalamInvoice\Models\Egs;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Onboarding;
use QalamInvoice\Submitter;
use QalamInvoice\Support\Calculator;
use QalamInvoice\Zatca\Certificate;
use QalamInvoice\Zatca\Csr;
use QalamInvoice\Zatca\Signer;
use QalamInvoice\Zatca\Tlv;
use QalamInvoice\Zatca\Xml;
use QalamSaudiBusiness\Config as BusinessConfig;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qiInvoice(array $items, array $extra = []): Invoice
{
    $invoice = Invoice::query()->create(array_merge(['vat_rate' => 15], $extra));

    foreach ($items as $n => $item) {
        $invoice->items()->create($item + ['sort' => $n]);
    }

    $invoice->recalculate();

    return $invoice->fresh();
}

function qiCustomer(): array
{
    return [
        'scope' => 'standard',
        'customer_name' => 'شركة نماذج فاتورة المحدودة',
        'customer_vat' => '399999999800003',
        'customer_street' => 'صلاح الدين',
        'customer_building' => '1111',
        'customer_district' => 'المروج',
        'customer_city' => 'الرياض',
        'customer_postal' => '12222',
    ];
}

function qiToken(): array
{
    $generated = Csr::generate([
        'serial' => Csr::serial('Qalam', '1.0.0', (string) Str::uuid()),
        'vat' => '399999999900003',
        'invoice_type' => '1100',
        'location' => 'Riyadh',
        'industry' => 'IT',
        'org_unit' => 'Main',
        'org_name' => 'Test Co',
        'common_name' => 'Qalam-Test',
    ], 'sandbox');
    $x509 = openssl_csr_sign($generated['csr'], null, $generated['key'], 365, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
    openssl_x509_export($x509, $pem);

    return [base64_encode((new Certificate($pem))->raw()), $generated['key']];
}

function qiEgs(): Egs
{
    [$token, $key] = qiToken();

    return Egs::query()->create([
        'environment' => 'sandbox',
        'serial' => (string) Str::uuid(),
        'invoice_types' => '1100',
        'private_key' => $key,
        'production_token' => $token,
        'production_secret' => 'secret',
        'icv' => 0,
    ]);
}

beforeEach(function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-27 09:00:00', 'Asia/Riyadh'));
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-invoice');
    BusinessConfig::save([
        'legal_name_ar' => 'شركة جمعة الأعمال',
        'legal_name_en' => 'Jumaat Alamal Co.',
        'cr_number' => '1010010000',
        'vat_number' => '399999999900003',
        'building_number' => '2322',
        'street' => 'الأمير سلطان',
        'district' => 'المربع',
        'city' => 'الرياض',
        'postal_code' => '23333',
        'prices_include_vat' => false,
    ]);
});

it('turns on and runs on any site with no registration, key or server call', function (string $url) {
    $plugins = app(PluginManager::class);
    $plugins->deactivate('qalam-invoice');
    config(['app.url' => $url]);
    Http::fake();

    expect($plugins->requirementErrors($plugins->manifest('qalam-invoice')))->toBe([])
        ->and($plugins->activate('qalam-invoice'))->toBe([])
        ->and($plugins->isActive('qalam-invoice'))->toBeTrue()
        ->and($plugins->bootPlugin('qalam-invoice'))->toBeTrue()
        ->and($plugins->adminResources())->toContain(InvoiceResource::class)
        ->and($plugins->adminPages())->toContain(SettingsPage::class)
        ->and(Illuminate\Support\Facades\Schema::hasTable('license_state'))->toBeFalse();

    Http::assertNothingSent();
})->with(['public domain' => ['https://unregistered-shop.sa'], 'localhost' => ['http://localhost'], 'local test domain' => ['http://shop.test']]);

it('calculates exclusive and inclusive lines with category VAT', function () {
    $r = Calculator::document([
        ['quantity' => 1, 'unit_price' => '12500', 'discount_percent' => 10],
        ['quantity' => '2', 'unit_price' => '٨٩٩٫٥٠'],
        ['quantity' => 1.5, 'unit_price' => '150', 'tax_category' => 'E', 'exemption_code' => 'VATEX-SA-29'],
    ], 15, false);

    expect([$r['gross'], $r['discount'], $r['subtotal'], $r['vat'], $r['total']])->toBe([1452400, 125000, 1327400, 195735, 1523135]);

    $in = Calculator::document([['quantity' => 3, 'unit_price' => '9.99', 'discount_percent' => 12.5]], 15, true);
    expect([$in['subtotal'], $in['vat'], $in['total']])->toBe([2280, 342, 2622]);
});

it('issues a phase 1 tax invoice with a sequential number and a five-field QR code', function () {
    Config::save(['mode' => 'phase1']);
    $invoice = Issuer::issue(qiInvoice([['name_ar' => 'استضافة', 'quantity' => 1, 'unit_price' => '100']], qiCustomer()));
    $tags = Tlv::decode((string) $invoice->qr);

    expect($invoice->number)->toBe('INV-2026-000001')
        ->and($invoice->status)->toBe('issued')
        ->and($invoice->supply_date->toDateString())->toBe('2026-11-27')
        ->and(array_keys($tags))->toBe([1, 2, 3, 4, 5])
        ->and($tags[2])->toBe('399999999900003')
        ->and($tags[4])->toBe('115.00')
        ->and($tags[5])->toBe('15.00');

    expect(fn () => $invoice->update(['total' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $invoice->delete())->toThrow(LogicException::class);
});

it('rejects a tax invoice without the buyer details', function () {
    Config::save(['mode' => 'phase1']);

    try {
        Issuer::issue(qiInvoice([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '50']], ['scope' => 'standard']));
        $this->fail('Expected an IssueException.');
    } catch (IssueException $e) {
        expect($e->errors)->toContain('err_customer_name', 'err_customer_vat_or_id', 'err_customer_address');
    }

    expect(Invoice::query()->first()->status)->toBe('draft');
});

it('issues a non-tax invoice without VAT or QR code', function () {
    Config::save(['mode' => 'nontax']);
    $invoice = Issuer::issue(qiInvoice([['name_ar' => 'خدمة', 'quantity' => 2, 'unit_price' => '50']]));

    expect($invoice->mode)->toBe('nontax')
        ->and($invoice->vat)->toBe(0)
        ->and($invoice->total)->toBe(10000)
        ->and($invoice->qr)->toBeNull();
});

it('needs a reason and the original invoice for credit notes', function () {
    Config::save(['mode' => 'phase1']);
    $invoice = Issuer::issue(qiInvoice([['name_ar' => 'استضافة', 'quantity' => 1, 'unit_price' => '100']], qiCustomer()));
    $note = $invoice->adjustment('credit');

    expect(fn () => Issuer::issue($note))->toThrow(IssueException::class);

    $note->update(['reason' => 'إرجاع']);
    $issued = Issuer::issue($note->fresh());

    expect($issued->number)->toBe('CRN-2026-000001')
        ->and($issued->original_number)->toBe('INV-2026-000001');
});

it('signs, chains and reports phase 2 invoices', function () {
    Config::save(['mode' => 'phase2', 'environment' => 'sandbox']);
    $egs = qiEgs();

    Http::fake([
        '*/invoices/reporting/single' => Http::response(['reportingStatus' => 'REPORTED', 'validationResults' => ['status' => 'PASS', 'warningMessages' => [], 'errorMessages' => []]], 200),
        '*/invoices/clearance/single' => fn (Request $request) => Http::response([
            'clearanceStatus' => 'CLEARED',
            'clearedInvoice' => $request->data()['invoice'],
            'validationResults' => ['status' => 'WARNING', 'warningMessages' => [['code' => 'BR-KSA-08', 'message' => 'warn']], 'errorMessages' => []],
        ], 200),
    ]);

    $simplified = Issuer::issue(qiInvoice([['name_ar' => 'قهوة', 'quantity' => 2, 'unit_price' => '11.50']], ['scope' => 'simplified']));
    $standard = Issuer::issue(qiInvoice([['name_ar' => 'استضافة', 'quantity' => 1, 'unit_price' => '899.50', 'discount_percent' => 10]], qiCustomer()));

    expect($simplified->zatca_status)->toBe('reported')
        ->and($simplified->icv)->toBe(1)
        ->and($simplified->pih)->toBe(Xml::INITIAL_PIH)
        ->and(array_keys(Tlv::decode((string) $simplified->qr)))->toBe([1, 2, 3, 4, 5, 6, 7, 8, 9])
        ->and(Signer::verify((string) $simplified->xml))->toBe(['hash' => true, 'signature' => true, 'signed_properties' => true, 'cert_digest' => true]);

    expect($standard->zatca_status)->toBe('cleared')
        ->and($standard->icv)->toBe(2)
        ->and($standard->pih)->toBe($simplified->hash)
        ->and($standard->zatca_messages[0]['code'])->toBe('BR-KSA-08')
        ->and($egs->fresh()->icv)->toBe(2)
        ->and($egs->fresh()->last_hash)->toBe($standard->hash);

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/invoices/reporting/single') && $r->header('Clearance-Status') === ['0'] && $r->data()['uuid'] === $simplified->uuid);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/invoices/clearance/single') && $r->header('Clearance-Status') === ['1']);

    expect(substr(InvoiceController::binary($standard), 0, 4))->toBe('%PDF');
});

it('keeps unsent invoices pending, retries them and marks rejections', function () {
    Config::save(['mode' => 'phase2', 'environment' => 'sandbox']);
    qiEgs();

    $state = 'down';
    Http::fake(function (Request $request) use (&$state) {
        return match ($state) {
            'down' => Http::failedConnection('down'),
            'ok' => Http::response(['reportingStatus' => 'REPORTED', 'validationResults' => []], 200),
            default => Http::response(['reportingStatus' => 'NOT_REPORTED', 'validationResults' => ['errorMessages' => [['code' => 'BR-KSA-37', 'message' => 'bad']]]], 400),
        };
    });

    $invoice = Issuer::issue(qiInvoice([['name_ar' => 'قهوة', 'quantity' => 1, 'unit_price' => '10']], ['scope' => 'simplified']));

    expect($invoice->zatca_status)->toBe('pending')->and($invoice->attempts)->toBe(1);

    $state = 'ok';
    Submitter::retryPending();

    expect($invoice->fresh()->zatca_status)->toBe('reported');

    $state = 'bad';
    $rejected = Issuer::issue(qiInvoice([['name_ar' => 'قهوة', 'quantity' => 1, 'unit_price' => '10']], ['scope' => 'simplified']));

    expect($rejected->zatca_status)->toBe('rejected')
        ->and($rejected->zatca_messages[0]['code'])->toBe('BR-KSA-37')
        ->and($rejected->icv)->toBe(2);
});

it('onboards the invoicing unit with compliance checks', function () {
    Config::save(['mode' => 'phase2', 'environment' => 'sandbox', 'egs_invoice_types' => '1100']);
    [$compliance] = qiToken();
    [$production] = qiToken();

    Http::fake([
        '*/compliance' => Http::response(['requestID' => 1234567890123, 'dispositionMessage' => 'ISSUED', 'binarySecurityToken' => $compliance, 'secret' => 'c-secret'], 200),
        '*/compliance/invoices' => Http::response(['clearanceStatus' => 'CLEARED', 'reportingStatus' => 'REPORTED', 'validationResults' => ['warningMessages' => [], 'errorMessages' => []]], 200),
        '*/production/csids' => Http::response(['requestID' => 99, 'dispositionMessage' => 'ISSUED', 'binarySecurityToken' => $production, 'secret' => 'p-secret'], 200),
    ]);

    $checks = Onboarding::run('123345');
    $egs = Egs::for('sandbox');

    expect($checks)->toHaveCount(6)
        ->and(collect($checks)->every(fn ($c) => $c['passed']))->toBeTrue()
        ->and($egs->ready())->toBeTrue()
        ->and($egs->production_secret)->toBe('p-secret')
        ->and($egs->icv)->toBe(0);

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/compliance') && $r->header('OTP') === ['123345']);
    Http::assertSentCount(8);
});

it('refuses to issue until the Saudi business details are complete', function () {
    Config::save(['mode' => 'phase1']);
    BusinessConfig::save(['vat_number' => '', 'postal_code' => '']);

    try {
        Issuer::issue(qiInvoice([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '50']], ['scope' => 'simplified']));
        $this->fail('Expected an IssueException.');
    } catch (IssueException $e) {
        expect($e->errors)->toContain('err_business:vat_number,postal_code')
            ->and(implode(' ', $e->messages()))->toContain(__('qalam-invoice::messages.biz_vat_number'));
    }
});

it('invoices the first order of a store subscription when it is paid', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true]);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();
    $product = \QalamStore\Models\Product::query()->create(['name' => 'صندوق القهوة', 'price' => 10000, 'subscription_interval' => 'month']);

    $order = \QalamStore\Models\Order::query()->create([
        'status' => 'pending', 'payment_method' => 'bank', 'payment_status' => 'unpaid',
        'customer_name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211'],
        'subtotal' => 10000, 'shipping' => 0, 'fees' => 0, 'vat' => 1304, 'total' => 10000, 'vat_rate' => 15, 'prices_include_vat' => true,
        'subscription_terms' => \QalamStore\Subscriptions\Terms::of($product, null),
    ]);
    $order->items()->create(['product_id' => $product->id, 'name' => 'صندوق القهوة', 'unit_price' => 10000, 'quantity' => 1, 'total' => 10000]);

    $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);

    $subscription = \QalamStore\Models\Subscription::query()->sole();
    expect($order->fresh()->subscription_id)->toBe($subscription->id)
        ->and($order->subscription_id)->toBe($subscription->id)
        ->and($order->isDirty())->toBeFalse()
        ->and(Invoice::query()->where('store_order_id', $order->id)->where('kind', 'invoice')->sole()->total)->toBe(10000);
});

it('keeps gift card lines of a store order out of the scope of VAT', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true]);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();

    $order = \QalamStore\Models\Order::query()->create([
        'status' => 'pending', 'payment_method' => 'bank', 'payment_status' => 'unpaid',
        'customer_name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211'],
        'subtotal' => 20000, 'shipping' => 0, 'fees' => 0, 'vat' => 1304, 'total' => 20000, 'vat_rate' => 15, 'prices_include_vat' => true,
    ]);
    $order->items()->create(['name' => 'كوب فخاري', 'unit_price' => 10000, 'quantity' => 1, 'total' => 10000]);
    $order->items()->create(['name' => 'بطاقة هدية', 'unit_price' => 10000, 'quantity' => 1, 'total' => 10000, 'tax_category' => 'O']);

    $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'processing']);

    $invoice = Invoice::query()->where('store_order_id', $order->id)->where('kind', 'invoice')->sole();
    $gift = $invoice->items()->where('name_ar', 'بطاقة هدية')->sole();
    expect($invoice->total)->toBe(20000)->and($invoice->vat)->toBe(1304)
        ->and($gift->tax_category)->toBe('O')->and($gift->exemption_code)->toBe('VATEX-SA-OOS')
        ->and($invoice->items()->where('name_ar', 'كوب فخاري')->sole()->tax_category)->toBe('S');
});

it('invoices paid store orders and credits refunds', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true]);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();

    $order = \QalamStore\Models\Order::query()->create([
        'status' => 'pending', 'payment_method' => 'bank', 'payment_status' => 'unpaid',
        'customer_name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building' => '2929', 'postal_code' => '12211'],
        'subtotal' => 20000, 'shipping' => 2500, 'fees' => 0, 'vat' => 2935, 'total' => 22500, 'vat_rate' => 15, 'prices_include_vat' => true,
    ]);
    $order->items()->create(['product_id' => null, 'name' => 'كوب فخاري', 'sku' => 'MUG', 'unit_price' => 10000, 'quantity' => 2, 'total' => 20000]);

    expect(Invoice::query()->count())->toBe(0);

    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    $invoice = Invoice::query()->where('store_order_id', $order->id)->firstOrFail();

    expect($invoice->status)->toBe('issued')
        ->and($invoice->scope)->toBe('simplified')
        ->and($invoice->reference)->toBe($order->number)
        ->and($invoice->items()->count())->toBe(2)
        ->and($invoice->total)->toBe(22500)
        ->and($invoice->public_token)->toHaveLength(40);

    $this->get(route('qalam-invoice.public', ['token' => $invoice->public_token]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($order->url())->assertOk()->assertSee($invoice->number)->assertSee(route('qalam-invoice.public', ['token' => $invoice->public_token]), false);

    $order->update(['payment_status' => 'refunded']);
    $credit = Invoice::query()->where('kind', 'credit')->firstOrFail();

    expect($credit->status)->toBe('issued')
        ->and($credit->original_id)->toBe($invoice->id)
        ->and($credit->number)->toBe('CRN-2026-000001');
});

it('creates, previews and issues invoices from the admin panel', function () {
    Config::save(['mode' => 'phase1']);
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());

    Livewire::test(ListInvoices::class)->assertOk();

    Livewire::test(CreateInvoice::class)
        ->fillForm(qiCustomer() + [
            'kind' => 'invoice',
            'payment_means' => '42',
            'customer_country' => 'sa',
            'vat_rate' => 15,
            'items' => [['name_ar' => 'استضافة', 'name_en' => 'Hosting', 'quantity' => 2, 'unit_price' => '100', 'discount_percent' => 0, 'tax_category' => 'S']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $invoice = Invoice::query()->sole();
    expect($invoice->total)->toBe(23000)->and($invoice->customer_country)->toBe('SA')->and($invoice->status)->toBe('draft');

    $this->get(route('qalam-invoice.print', ['id' => $invoice->id]))->assertOk()->assertSee('مسودة');

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])->assertOk()->callAction('issue')->assertHasNoActionErrors();

    $invoice->refresh();
    expect($invoice->status)->toBe('issued')->and($invoice->number)->toBe('INV-2026-000001');

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertOk()->assertSee('INV-2026-000001');
    Livewire::test(ListInvoices::class)->assertCanSeeTableRecords([$invoice])->callTableAction('credit_note', $invoice);

    expect(Invoice::query()->where('kind', 'credit')->where('original_id', $invoice->id)->exists())->toBeTrue();

    $html = $this->get(route('qalam-invoice.print', ['id' => $invoice->id]))->assertOk()->assertSee('INV-2026-000001')->assertSee('فاتورة ضريبية')->getContent();
    expect(substr($this->get(route('qalam-invoice.pdf', ['id' => $invoice->id]))->getContent(), 0, 4))->toBe('%PDF');

    expect(strpos($html, 'alt="QR"'))->toBeGreaterThan(strpos($html, 'Amounts in Saudi Riyals.'))
        ->and($html)->not->toContain('<td style="width:20%" class="qr">');
});

it('warns about missing business details and saves settings', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    BusinessConfig::save(['vat_number' => '']);
    Config::save(['mode' => 'phase1']);

    Livewire::test(ListInvoices::class)->assertSee(__('qalam-invoice::messages.biz_vat_number'));

    Livewire::test(SettingsPage::class)
        ->fillForm(['mode' => 'phase2', 'environment' => 'simulation', 'prefix_invoice' => 'ja', 'egs_invoice_types' => '0100'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::mode())->toBe('phase2')
        ->and(Config::environment())->toBe('simulation')
        ->and(Config::prefix('invoice'))->toBe('JA')
        ->and(Config::scopes())->toBe(['simplified']);
});

it('keeps the admin pages away from non-admins', function () {
    $this->actingAs(\App\Models\User::factory()->create());
    $invoice = qiInvoice([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '10']]);

    $this->get(route('qalam-invoice.print', ['id' => $invoice->id]))->assertForbidden();
    expect(InvoiceResource::canViewAny())->toBeFalse();
});

it('runs the Fatoora sandbox check command', function () {
    [$compliance] = qiToken();
    [$production] = qiToken();

    Http::fake([
        '*/compliance' => Http::response(['requestID' => 1, 'binarySecurityToken' => $compliance, 'secret' => 's'], 200),
        '*/compliance/invoices' => Http::response(['clearanceStatus' => 'CLEARED', 'reportingStatus' => 'REPORTED', 'validationResults' => []], 200),
        '*/production/csids' => Http::response(['requestID' => 2, 'binarySecurityToken' => $production, 'secret' => 'p'], 200),
    ]);

    $this->artisan('qalam-invoice:fatoora-test')->expectsOutputToContain('all checks passed')->assertExitCode(0);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'developer-portal/compliance') && $r->header('OTP') === ['123345']);
});

it('keeps issued invoices when the plugin is uninstalled', function () {
    Config::save(['mode' => 'phase1']);
    Issuer::issue(qiInvoice([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '10']], ['scope' => 'simplified']));

    (require dirname(__DIR__).'/database/migrations/2026_11_27_000000_create_qalam_invoice_tables.php')->down();

    expect(\Illuminate\Support\Facades\Schema::hasTable('qalam_invoices'))->toBeTrue()
        ->and(Invoice::query()->count())->toBe(1);
});

it('stops credit notes above the original amount or of another category', function () {
    Config::save(['mode' => 'phase1']);
    $invoice = Issuer::issue(qiInvoice([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '100']], ['scope' => 'simplified']));

    $first = $invoice->adjustment('credit');
    $first->update(['reason' => 'إرجاع']);
    Issuer::issue($first->fresh());

    $second = $invoice->adjustment('credit');
    $second->update(['reason' => 'إرجاع مكرر']);

    try {
        Issuer::issue($second->fresh());
        $this->fail('Expected an IssueException.');
    } catch (IssueException $e) {
        expect($e->errors)->toContain('err_credit_exceeds');
    }

    $mismatch = $invoice->adjustment('debit');
    $mismatch->update(['reason' => 'فرق', 'scope' => 'standard'] + qiCustomer());

    try {
        Issuer::issue($mismatch->fresh());
        $this->fail('Expected an IssueException.');
    } catch (IssueException $e) {
        expect($e->errors)->toContain('err_original_mismatch');
    }
});

it('warns when phase 2 is not in production or the certificate is expiring', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    Config::save(['mode' => 'phase2', 'environment' => 'sandbox']);
    qiEgs()->update(['expires_at' => now()->addDays(10)]);

    Livewire::test(ListInvoices::class)
        ->assertSee(__('qalam-invoice::messages.warn_sandbox', ['env' => __('qalam-invoice::messages.env_sandbox')]))
        ->assertSee(__('qalam-invoice::messages.warn_expiring', ['date' => now()->addDays(10)->format('Y/m/d')]));
});

it('never lets customer text form a signature placeholder in the invoice XML', function () {
    foreach ([Xml::QR, Xml::EXTENSIONS, 'name@example.sa'] as $text) {
        $escaped = Xml::e($text);

        expect($escaped)->not->toContain('@')
            ->and(html_entity_decode($escaped, ENT_XML1 | ENT_QUOTES, 'UTF-8'))->toBe($text);
    }
});

it('keeps a signed phase 2 invoice valid when the customer name looks like a placeholder', function () {
    Config::save(['mode' => 'phase2', 'environment' => 'sandbox']);
    qiEgs();
    Http::fake(['*/invoices/reporting/single' => Http::response(['reportingStatus' => 'REPORTED', 'validationResults' => ['status' => 'PASS', 'warningMessages' => [], 'errorMessages' => []]], 200)]);

    $invoice = Issuer::issue(qiInvoice([['name_ar' => 'قهوة', 'quantity' => 1, 'unit_price' => '10.00']], ['scope' => 'simplified', 'customer_name' => Xml::QR]));

    expect(Signer::verify((string) $invoice->xml)['hash'])->toBeTrue()
        ->and(preg_match_all('/<ds:Signature[\s>]/',(string) $invoice->xml))->toBe(1);
});

it('keeps the working key and certificate when re-onboarding fails before the new certificate is issued', function () {
    Config::save(['mode' => 'phase2', 'environment' => 'sandbox', 'egs_invoice_types' => '1100']);
    [$compliance] = qiToken();
    [$production] = qiToken();
    $refuse = false;

    Http::fake([
        '*/compliance' => function () use (&$refuse, $compliance) {
            return Http::response(['requestID' => 1, 'binarySecurityToken' => $compliance, 'secret' => $refuse ? 'c-secret-2' : 'c-secret'], 200);
        },
        '*/compliance/invoices' => Http::response(['clearanceStatus' => 'CLEARED', 'reportingStatus' => 'REPORTED', 'validationResults' => ['warningMessages' => [], 'errorMessages' => []]], 200),
        '*/production/csids' => function () use (&$refuse, $production) {
            return $refuse
                ? Http::response(['errors' => [['code' => 'X', 'message' => 'refused']]], 400)
                : Http::response(['requestID' => 2, 'binarySecurityToken' => $production, 'secret' => 'p-secret'], 200);
        },
    ]);

    Onboarding::run('111111');
    $key = Egs::for('sandbox')->private_key;

    $refuse = true;
    expect(fn () => Onboarding::run('222222'))->toThrow(RuntimeException::class);

    $after = Egs::for('sandbox');

    expect($after->private_key)->toBe($key)
        ->and($after->compliance_secret)->toBe('c-secret')
        ->and($after->production_secret)->toBe('p-secret')
        ->and($after->ready())->toBeTrue();
});

it('fits long store address fields into the invoice columns instead of losing the invoice', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true]);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();

    $order = \QalamStore\Models\Order::query()->create([
        'status' => 'pending', 'payment_method' => 'cod', 'payment_status' => 'unpaid',
        'customer_name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'address' => ['city' => 'الرياض', 'district' => '', 'street' => str_repeat('شارع ', 40), 'building' => 'مبنى رقم 1234', 'postal_code' => '12211'],
        'subtotal' => 10000, 'shipping' => 0, 'fees' => 0, 'vat' => 1304, 'total' => 10000, 'vat_rate' => 15, 'prices_include_vat' => true,
    ]);
    $order->items()->create(['product_id' => null, 'name' => 'كوب', 'sku' => 'MUG', 'unit_price' => 10000, 'quantity' => 1, 'total' => 10000]);

    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    $invoice = Invoice::query()->where('store_order_id', $order->id)->firstOrFail();

    expect(mb_strlen($invoice->customer_street))->toBeLessThanOrEqual(120)
        ->and(mb_strlen($invoice->customer_building))->toBeLessThanOrEqual(10)
        ->and($invoice->customer_district)->toBeNull();
});

it('adds a rounding line so a VAT-inclusive store invoice is due exactly what the shopper paid', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true]);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();

    $order = \QalamStore\Models\Order::query()->create([
        'status' => 'pending', 'payment_method' => 'bank', 'payment_status' => 'unpaid',
        'customer_name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com',
        'address' => ['city' => 'الرياض'],
        'subtotal' => 1100, 'shipping' => 0, 'fees' => 0, 'vat' => 143, 'total' => 1100, 'vat_rate' => 15, 'prices_include_vat' => true,
    ]);
    $order->items()->create(['product_id' => null, 'name' => 'قهوة', 'sku' => 'C', 'unit_price' => 1100, 'quantity' => 1, 'total' => 1100]);

    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    $invoice = Invoice::query()->where('store_order_id', $order->id)->firstOrFail();

    expect($invoice->status)->toBe('issued')
        ->and($invoice->total)->toBe(1101)
        ->and($invoice->rounding)->toBe(-1)
        ->and($invoice->payable())->toBe(1100);

    $xml = \QalamInvoice\Zatca\Xml::build(\QalamInvoice\Issuer::payload($invoice, \QalamInvoice\Support\Seller::current(), ['number' => $invoice->number, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'icv' => 1, 'pih' => \QalamInvoice\Zatca\Xml::INITIAL_PIH, 'issue_date' => '2026-11-29', 'issue_time' => '10:00:00', 'supply_date' => null]));

    expect($xml)->toContain('<cbc:PayableRoundingAmount currencyID="SAR">-0.01</cbc:PayableRoundingAmount>')
        ->and($xml)->toContain('<cbc:PayableAmount currencyID="SAR">11.00</cbc:PayableAmount>')
        ->and(strpos($xml, 'PayableRoundingAmount'))->toBeLessThan(strpos($xml, '<cbc:PayableAmount'));

    $this->get(route('qalam-invoice.public', ['token' => $invoice->public_token]))->assertOk();
});

it('holds a store invoice whose total is far from the amount paid', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true]);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();

    $order = \QalamStore\Models\Order::query()->create([
        'status' => 'pending', 'payment_method' => 'bank', 'payment_status' => 'unpaid',
        'customer_name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com', 'address' => ['city' => 'الرياض'],
        'subtotal' => 1100, 'shipping' => 0, 'fees' => 0, 'vat' => 143, 'total' => 900, 'vat_rate' => 15, 'prices_include_vat' => true,
    ]);
    $order->items()->create(['product_id' => null, 'name' => 'قهوة', 'sku' => 'C', 'unit_price' => 1100, 'quantity' => 1, 'total' => 1100]);

    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    $invoice = Invoice::query()->where('store_order_id', $order->id)->firstOrFail();

    expect($invoice->status)->toBe('draft')
        ->and($invoice->zatca_messages[0]['message'])->toBe(__('qalam-invoice::messages.err_store_total'));
});

it('keeps a zero VAT rate when a quotation becomes an invoice', function () {
    Config::save(['mode' => 'phase1', 'vat_rate' => 15]);
    $quotation = (object) ['id' => null, 'customer_company' => null, 'customer_name' => 'عميل', 'customer_vat' => null, 'customer_cr' => null,
        'customer_address' => null, 'customer_phone' => null, 'customer_email' => null, 'prices_include_vat' => false, 'vat_rate' => 0.0,
        'notes_ar' => null, 'notes_en' => null, 'terms_ar' => null, 'terms_en' => null, 'items' => []];

    expect((float) Invoice::fromQuotation($quotation)->vat_rate)->toBe(0.0);
});

it('sits in the Sales group and adds a new invoice button to the Qalam dashboard', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());

    $actions = \App\Plugins\Hooks::applyFilters('dashboard.actions', []);

    expect(InvoiceResource::getNavigationGroup())->toBe(__('admin.nav.sales'))
        ->and(collect($actions)->pluck('label')->all())->toContain(InvoiceResource::t('dashboard_action'));

    $this->actingAs(\App\Models\User::factory()->role('editor')->create());
    expect(\App\Plugins\Hooks::applyFilters('dashboard.actions', []))->toBe([]);
});

it('takes the seller block from Saudi Business exactly as invoices stored it before', function () {
    \QalamSaudiBusiness\Config::save(['legal_name_ar' => 'شركة قلم', 'freelance_number' => 'FL-١٢٣', 'building_number' => '١٢٣٤', 'postal_code' => '١٢٣٤', 'short_address' => 'abcd 1234', 'phone' => '0500', 'vat_number' => '300000000000003']);
    \QalamInvoice\Config::save(['seller_id_scheme' => 'OTH', 'seller_id' => '']);

    $s = \QalamInvoice\Support\Seller::current();

    expect($s['id'])->toBe('FL123')
        ->and($s['building'])->toBe('1234')
        ->and($s['postal'])->toBe('1234')
        ->and($s['short_address'])->toBe('ABCD1234')
        ->and($s['phone'])->toBe('0500')
        ->and(\QalamInvoice\Support\Seller::addressLine($s))->toContain('1234')->toContain('ABCD1234');
});

it('offers a plain tax invoice instead of the ZATCA modes outside Saudi Arabia', function () {
    \QalamInvoice\Config::save(['mode' => 'phase2']);
    \QalamSaudiBusiness\Config::save(['region' => 'international', 'legal_name_en' => 'Qalam Ltd', 'tax_id' => 'GB123456789', 'street' => '1 High Street', 'city' => 'London']);

    expect(\QalamInvoice\Config::modes())->toBe(['nontax', 'tax'])
        ->and(\QalamInvoice\Config::mode())->toBe('tax')
        ->and(\QalamInvoice\Support\Seller::missing('tax'))->toBe([]);

    \QalamSaudiBusiness\Config::save(['region' => 'saudi']);

    expect(\QalamInvoice\Config::mode())->toBe('phase2');
});

it('invoices store orders with a coupon at the same total', function () {
    Config::save(['mode' => 'phase1', 'store_invoices' => true]);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-store', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true, 'shipping_fee' => 25, 'bank_iban' => 'SA0380000000608010167519', 'bank_name' => 'الراجحي']);
    expect(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    \QalamInvoice\StoreBridge::boot();
    $mug = \QalamStore\Models\Product::query()->create(['name' => 'كوب', 'price' => 3333, 'stock' => 9]);
    $plate = \QalamStore\Models\Product::query()->create(['name' => 'طبق', 'price' => 7777, 'stock' => 9]);
    \QalamStore\Models\Coupon::query()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10]);

    $this->postJson('/store/checkout', [
        'name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com', 'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية',
        'building' => '2929', 'postal_code' => '12211', 'method' => 'bank', 'coupon' => 'TEN', 'items' => json_encode([$mug->id => 3, $plate->id => 2]),
        '_t' => \Illuminate\Support\Facades\Crypt::encryptString((string) (now()->timestamp - 30)),
    ])->assertOk();
    $order = \QalamStore\Models\Order::query()->latest('id')->firstOrFail();
    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    $invoice = Invoice::query()->where('store_order_id', $order->id)->firstOrFail();

    expect((int) $order->discount)->toBeGreaterThan(0)
        ->and($invoice->status)->toBe('issued')
        ->and((int) $invoice->payable())->toBe((int) $order->total);
});

it('charges exactly the VAT-inclusive price, with the halala difference as rounding', function () {
    $invoice = qiInvoice([['name_ar' => 'اشتراك', 'quantity' => 1, 'unit_price' => '10.00']], ['prices_include_vat' => true]);

    expect((int) $invoice->subtotal)->toBe(870)
        ->and((int) $invoice->vat)->toBe(131)
        ->and((int) $invoice->rounding)->toBe(-1)
        ->and($invoice->payable())->toBe(1000);

    $exclusive = qiInvoice([['name_ar' => 'اشتراك', 'quantity' => 1, 'unit_price' => '10.00']]);

    expect((int) $exclusive->rounding)->toBe(0)->and($exclusive->payable())->toBe(1150);
});

it('makes a draft invoice for a booking at the price amount of its service', function () {
    expect(app(PluginManager::class)->activate('qalam-bookings'))->toBe([]);
    $service = \QalamBookings\Models\Service::query()->create(['name' => 'استشارة', 'duration' => 60, 'capacity' => 1, 'price_amount' => 15000]);
    $booking = \QalamBookings\Models\Booking::query()->create(['service_id' => $service->id, 'title' => 'استشارة', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'name' => 'سارة', 'phone' => '0551234567', 'email' => 'sara@example.com', 'status' => 'confirmed', 'locale' => 'ar']);

    $invoice = Invoice::fromBooking($booking);

    expect($invoice->isDraft())->toBeTrue()
        ->and($invoice->customer_name)->toBe('سارة')
        ->and($invoice->items()->sole()->name_ar)->toBe('استشارة')
        ->and((int) $invoice->subtotal)->toBe(15000)
        ->and($invoice->payable())->toBe(17250)
        ->and(\QalamBookings\Http\BookingController::priceText($service))->toBe(\App\Core\Business\Currency::format(15000, null, null, true));
});

it('removes QR and XML files older than a day from its cache folder, and keeps newer ones', function () {
    $dir = storage_path('framework/cache/qalam-invoice');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
    $old = [$dir.'/qr-test-old.svg', $dir.'/xml-test-old.xml'];
    $new = $dir.'/qr-test-new.svg';

    foreach ([...$old, $new] as $file) {
        file_put_contents($file, 'x');
    }

    foreach ($old as $file) {
        touch($file, time() - 2 * 86400);
    }

    try {
        expect(\QalamInvoice\Plugin::pruneTempFiles())->toBeGreaterThanOrEqual(2)
            ->and(file_exists($old[0]) || file_exists($old[1]))->toBeFalse()
            ->and(file_exists($new))->toBeTrue();
    } finally {
        @unlink($new);
    }
});
