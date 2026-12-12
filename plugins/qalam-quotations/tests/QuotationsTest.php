<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamQuotations\Config;
use Illuminate\Support\Facades\Mail;
use QalamQuotations\Filament\Resources\Products\ProductResource;
use QalamQuotations\Filament\Resources\Quotations\Pages\CreateQuotation;
use QalamQuotations\Filament\Resources\Quotations\Pages\EditQuotation;
use QalamQuotations\Filament\Resources\Quotations\Pages\ListQuotations;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Filament\SettingsPage;
use QalamQuotations\Models\Product;
use QalamQuotations\Models\Quotation;
use QalamQuotations\Plugin;
use QalamQuotations\Support\Calculator;
use QalamQuotations\Support\Words;
use QalamSaudiBusiness\Config as BusinessConfig;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function qqQuote(array $items, array $extra = []): Quotation
{
    $quote = Quotation::createWithNumber(array_merge(['customer_name' => 'أحمد السالم', 'customer_email' => 'ahmad@example.com', 'vat_rate' => 15], $extra));

    foreach ($items as $i => $item) {
        $quote->items()->create($item + ['sort' => $i]);
    }

    $quote->recalculate();

    return $quote->fresh();
}

beforeEach(function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-26 09:00:00', 'Asia/Riyadh'));
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-saudi-business', ['region' => 'saudi', 'prices_include_vat' => false]);
});

it('needs the Saudi business plugin', function () {
    expect(app(PluginManager::class)->activate('qalam-quotations'))->not->toBe([]);
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-quotations'))->toBe([]);
});

it('turns on and runs on any site with no registration, key or server call', function (string $url) {
    config(['app.url' => $url]);
    Illuminate\Support\Facades\Http::fake();
    $plugins = app(PluginManager::class);

    expect($plugins->activate('qalam-saudi-business'))->toBe([])
        ->and($plugins->requirementErrors($plugins->manifest('qalam-quotations')))->toBe([])
        ->and($plugins->activate('qalam-quotations'))->toBe([])
        ->and($plugins->isActive('qalam-quotations'))->toBeTrue()
        ->and($plugins->bootPlugin('qalam-quotations'))->toBeTrue()
        ->and($plugins->adminResources())->toContain(QuotationResource::class)
        ->and($plugins->adminPages())->toContain(SettingsPage::class)
        ->and(Illuminate\Support\Facades\Schema::hasTable('license_state'))->toBeFalse();

    Illuminate\Support\Facades\Http::assertNothingSent();
})->with(['public domain' => ['https://unregistered-shop.sa'], 'localhost' => ['http://localhost'], 'local test domain' => ['http://shop.test']]);

it('calculates lines with discounts, exempt items and both VAT modes', function () {
    $lines = [
        ['quantity' => 1, 'unit_price' => '12500', 'discount_percent' => 10, 'taxable' => true],
        ['quantity' => '2', 'unit_price' => '٨٩٩٫٥٠', 'discount_percent' => 0, 'taxable' => true],
        ['quantity' => 1.5, 'unit_price' => '150', 'discount_percent' => 0, 'taxable' => false],
    ];

    $ex = Calculator::totals($lines, 15, false);
    expect([$ex['gross'], $ex['discount'], $ex['subtotal'], $ex['vat'], $ex['total']])->toBe([1452400, 125000, 1327400, 195735, 1523135]);

    $in = Calculator::totals([['quantity' => 1, 'unit_price' => '115', 'taxable' => true]], 15, true);
    expect([$in['subtotal'], $in['vat'], $in['total']])->toBe([10000, 1500, 11500]);
});

it('writes the amount in Arabic and English words', function () {
    expect(Words::arabic(1523135))->toBe('فقط خمسة عشر ألفاً ومائتان وواحد وثلاثون ريال سعودي وخمسة وثلاثون هللة لا غير')
        ->and(Words::arabic(300000))->toBe('فقط ثلاثة آلاف ريال سعودي لا غير')
        ->and(Words::arabic(200000000))->toBe('فقط مليونان ريال سعودي لا غير')
        ->and(Words::english(1523135))->toBe('Fifteen thousand two hundred thirty-one Saudi Riyals and thirty-five Halalas only');
});

it('numbers quotations per year, saves totals and keeps old lines when the catalogue changes', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    Config::save(['prefix' => 'JA']);
    $product = Product::query()->create(['name_ar' => 'استضافة', 'name_en' => 'Hosting', 'price' => '899.50']);

    $first = qqQuote([$product->toLine() + ['quantity' => 2]]);
    $second = qqQuote([['name_ar' => 'بند يدوي', 'quantity' => 1, 'unit_price' => '100', 'taxable' => true]]);
    $product->update(['price' => '1000']);

    expect($first->number)->toBe('JA-2026-0001')
        ->and($second->number)->toBe('JA-2026-0002')
        ->and($first->total)->toBe(206885)
        ->and($first->valid_until->toDateString())->toBe('2026-12-11')
        ->and($first->fresh()->items->first()->unit_price)->toBe('899.50');

    $copy = $first->duplicate();
    expect($copy->number)->toBe('JA-2026-0003')->and($copy->total)->toBe(206885)->and($copy->status)->toBe('draft');
});

it('lets only administrators open the PDF and print view', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    BusinessConfig::save(['legal_name_ar' => 'شركة جمعة الأعمال', 'legal_name_en' => 'Jumaat Alamal Co.', 'vat_number' => '310123456700003', 'cr_number' => '1010123456']);
    $quote = qqQuote([['name_ar' => 'تصميم', 'name_en' => 'Design', 'quantity' => 1, 'unit_price' => '1000', 'taxable' => true]]);

    $this->get('/qalam-quotations/'.$quote->id.'/pdf')->assertForbidden();
    $this->actingAs(User::factory()->role('editor')->create())->get('/qalam-quotations/'.$quote->id.'/pdf')->assertForbidden();

    $this->actingAs(User::factory()->role('admin')->create());
    $pdf = $this->get('/qalam-quotations/'.$quote->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 5))->toBe('%PDF-');

    $this->get('/qalam-quotations/'.$quote->id.'/print')->assertOk()
        ->assertSee('عرض سعر')->assertSee('QUOTATION')
        ->assertSee('Jumaat Alamal Co.')->assertSee('310123456700003')
        ->assertSee('1,150.00')->assertSee('فقط ألف ومائة وخمسون ريال سعودي لا غير');

    Livewire::test(ListQuotations::class)->assertCanSeeTableRecords([$quote]);
});

it('hides what the admin turns off', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    BusinessConfig::save(['vat_number' => '310123456700003']);
    $this->actingAs(User::factory()->role('admin')->create());
    $quote = qqQuote([['name_ar' => 'تصميم', 'quantity' => 1, 'unit_price' => '1000']], ['display' => ['legal_name']]);

    $this->get('/qalam-quotations/'.$quote->id.'/print')->assertOk()
        ->assertDontSee('310123456700003')->assertDontSee('المبلغ كتابةً');
});

it('creates, edits, emails and duplicates a quotation from the admin screens', function () {
    Mail::fake();
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    $this->actingAs(User::factory()->role('admin')->create());
    $product = Product::query()->create(['name_ar' => 'استضافة', 'name_en' => 'Hosting', 'unit_ar' => 'سنة', 'price' => '899.50']);

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'customer_name' => 'مؤسسة السالم',
            'customer_email' => 'salem@example.com',
            'vat_rate' => 15,
            'prices_include_vat' => false,
            'items' => [
                ['product_id' => $product->id, 'name_ar' => 'استضافة', 'name_en' => 'Hosting', 'quantity' => 2, 'unit_price' => '899.50', 'discount_percent' => 0, 'taxable' => true],
                ['name_ar' => 'تصميم شعار', 'quantity' => 1, 'unit_price' => '1000', 'discount_percent' => 10, 'taxable' => true, 'save_to_catalog' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $quote = Quotation::query()->sole();
    expect($quote->number)->toBe('Q-2026-0001')
        ->and($quote->items)->toHaveCount(2)
        ->and($quote->total)->toBe(310385)
        ->and(Product::query()->where('name_ar', 'تصميم شعار')->exists())->toBeTrue();

    Livewire::test(EditQuotation::class, ['record' => $quote->getRouteKey()])
        ->assertSuccessful()
        ->assertSchemaStateSet(['customer_name' => 'مؤسسة السالم'])
        ->fillForm(['vat_rate' => 0])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($quote->fresh()->total)->toBe(269900);

    Livewire::test(ListQuotations::class)
        ->callAction(\Filament\Actions\Testing\TestAction::make('email')->table($quote), ['to' => 'salem@example.com', 'subject' => 'عرض', 'body' => 'مرفق'])
        ->assertHasNoFormErrors();
    expect($quote->fresh()->status)->toBe('sent')->and($quote->fresh()->sent_at)->not->toBeNull();

    Livewire::test(ListQuotations::class)->callAction(\Filament\Actions\Testing\TestAction::make('duplicate')->table($quote));
    expect(Quotation::query()->count())->toBe(2);

    $this->get(QuotationResource::getUrl('index'))->assertOk();
    $this->get(QuotationResource::getUrl('create'))->assertOk();
    $this->get(ProductResource::getUrl('index'))->assertOk();
    $this->get(SettingsPage::getUrl())->assertOk();
});

it('keeps the admin screens away from editors', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    $this->actingAs(User::factory()->role('editor')->create());

    $this->get(QuotationResource::getUrl('index'))->assertForbidden();
    $this->get(SettingsPage::getUrl())->assertForbidden();
});

it('saves the settings page', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SettingsPage::class)
        ->fillForm(['prefix' => 'ja', 'iban' => 'sa03 8000 0000 6080 1016 7519', 'display' => ['logo', 'cr']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Config::get())->prefix->toBe('JA')->iban->toBe('SA03 8000 0000 6080 1016 7519')->display->toBe(['logo', 'cr']);

    Livewire::test(SettingsPage::class)->fillForm(['iban' => 'SA12'])->call('save')->assertHasFormErrors(['iban']);
});

it('imports store products at their price, since both share the business VAT settings', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    app(PluginManager::class)->activate('qalam-store');
    \QalamStore\Models\Product::query()->create(['name' => 'كوب فخار', 'sku' => 'CUP-1', 'price' => 11500]);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(\QalamQuotations\Filament\Resources\Products\Pages\ListProducts::class)->callAction('importStore');
    Livewire::test(\QalamQuotations\Filament\Resources\Products\Pages\ListProducts::class)->callAction('importStore');

    expect(Product::query()->count())->toBe(1)
        ->and(Product::query()->sole())->name_ar->toBe('كوب فخار')->price->toBe('115.00');
});

it('expires quotations past their validity', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    $old = qqQuote([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '10']], ['issue_date' => '2026-10-01', 'valid_until' => '2026-10-15', 'status' => 'sent']);
    $accepted = qqQuote([['name_ar' => 'بند', 'quantity' => 1, 'unit_price' => '10']], ['issue_date' => '2026-10-01', 'valid_until' => '2026-10-15', 'status' => 'accepted']);

    expect(Plugin::expire())->toBe(1)
        ->and($old->fresh()->status)->toBe('expired')
        ->and($accepted->fresh()->status)->toBe('accepted');
});

it('sits in the Sales group and adds its open quotations to the Qalam dashboard', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-quotations'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());
    qqQuote([['quantity' => 1, 'unit_price' => '100', 'taxable' => true]])->forceFill(['status' => 'sent'])->save();
    qqQuote([['quantity' => 1, 'unit_price' => '100', 'taxable' => true]]);

    $metric = collect(\App\Plugins\Hooks::applyFilters('dashboard.metrics', []))->firstWhere('key', 'qalam-quotations.open');

    expect(\QalamQuotations\Filament\Resources\Quotations\QuotationResource::getNavigationGroup())->toBe(__('admin.nav.sales'))
        ->and($metric['value'])->toBe(1)
        ->and($metric['attention'])->toMatchArray(['count' => 1, 'tone' => 'warning']);
});

it('totals quotations with the same VAT rules as invoices', function () {
    $lines = [
        ['quantity' => 3, 'unit_price' => '0.33', 'discount_percent' => 0, 'taxable' => true],
        ['quantity' => 1, 'unit_price' => '10.01', 'discount_percent' => 5, 'taxable' => true],
        ['quantity' => 2, 'unit_price' => '7.50', 'discount_percent' => 0, 'taxable' => false],
    ];

    foreach ([true, false] as $inclusive) {
        $quotation = \QalamQuotations\Support\Calculator::totals($lines, 15, $inclusive);
        $invoice = \App\Core\Business\VatCalculator::document(array_map(fn ($l) => $l + ['tax_category' => $l['taxable'] ? 'S' : 'Z'], $lines), 15, $inclusive);

        expect($quotation['vat'])->toBe($invoice['vat'])
            ->and($quotation['subtotal'])->toBe($invoice['subtotal'])
            ->and($quotation['total'])->toBe($invoice['payable'])
            ->and($quotation['rounding'])->toBe($invoice['rounding']);
    }
});

it('keeps store products in the quotation catalogue as they change', function () {
    app(PluginManager::class)->activate('qalam-saudi-business');
    app(PluginManager::class)->activate('qalam-quotations');
    app(PluginManager::class)->activate('qalam-store');

    $mug = \QalamStore\Models\Product::query()->create(['name' => 'كوب', 'sku' => 'CUP', 'price' => 4500]);
    expect(Product::query()->where('store_product_id', $mug->id)->sole())->name_ar->toBe('كوب')->price->toBe('45.00');

    $mug->update(['price' => 5000, 'is_active' => false]);
    expect(Product::query()->where('store_product_id', $mug->id)->sole())->price->toBe('50.00')->is_active->toBeFalse();

    $mug->delete();
    expect(Product::query()->where('store_product_id', $mug->id)->exists())->toBeFalse();
});

