<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamExpenses\Expenses;
use QalamExpenses\Filament\Pages\Report;
use QalamExpenses\Filament\Resources\Entries\Pages\CreateEntry;
use QalamExpenses\Filament\Resources\Entries\Pages\EditEntry;
use QalamExpenses\Models\Account;
use QalamExpenses\Models\Category;
use QalamExpenses\Models\Entry;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    expect(app(PluginManager::class)->activate('qalam-expenses'))->toBe([]);
});

it('records expenses with included, custom or no VAT from the form', function () {
    $this->actingAs($admin = User::factory()->role('admin')->create());
    $bank = Account::query()->create(['name' => 'الراجحي', 'kind' => 'bank']);
    $rent = Category::query()->create(['name' => 'الإيجار', 'kind' => 'expense']);

    Livewire::test(CreateEntry::class)
        ->fillForm(['type' => 'expense', 'entry_date' => '2026-12-01', 'amount' => 1150, 'vat_mode' => 'included', 'category_id' => $rent->id, 'account_id' => $bank->id, 'payee' => 'مكتب العقار', 'repeat' => 'none'])
        ->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateEntry::class)
        ->fillForm(['type' => 'expense', 'entry_date' => '2026-12-02', 'amount' => 500, 'vat_mode' => 'custom', 'vat' => 40, 'repeat' => 'none'])
        ->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateEntry::class)
        ->fillForm(['type' => 'expense', 'entry_date' => '2026-12-03', 'amount' => 80, 'vat_mode' => 'none', 'repeat' => 'none'])
        ->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateEntry::class)->fillForm(['type' => 'expense', 'amount' => null])->call('create')->assertHasFormErrors(['amount' => 'required']);

    [$included, $custom, $none] = Entry::query()->orderBy('id')->get()->all();
    expect((float) $included->vat)->toBe(150.0)->and($included->net())->toBe(1000.0)->and($included->created_by)->toBe($admin->id)
        ->and((float) $custom->vat)->toBe(40.0)->and((float) $none->vat)->toBe(0.0)
        ->and(Expenses::vatMode($included))->toBe('included')->and(Expenses::vatMode($custom))->toBe('custom');

    Livewire::test(EditEntry::class, ['record' => $included->getRouteKey()])
        ->assertSchemaStateSet(['vat_mode' => 'included'])
        ->fillForm(['amount' => 2300])->call('save')->assertHasNoFormErrors();
    expect((float) $included->fresh()->vat)->toBe(300.0);
});

it('keeps each account balance from its opening balance, income, expenses and transfers', function () {
    $bank = Account::query()->create(['name' => 'البنك', 'opening_balance' => 10000]);
    $cash = Account::query()->create(['name' => 'الصندوق', 'kind' => 'cash', 'opening_balance' => 500]);

    Entry::query()->create(['type' => 'income', 'entry_date' => '2026-12-01', 'amount' => 3000, 'account_id' => $bank->id]);
    Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-12-02', 'amount' => 1200, 'account_id' => $bank->id]);
    Entry::query()->create(['type' => 'transfer', 'entry_date' => '2026-12-03', 'amount' => 700, 'vat' => 50, 'category_id' => null, 'account_id' => $bank->id, 'to_account_id' => $cash->id]);
    Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-12-20', 'amount' => -100, 'account_id' => $cash->id]);

    expect($bank->balance())->toBe(11100.0)->and($cash->balance())->toBe(1100.0)
        ->and($cash->balance('2026-12-10'))->toBe(1200.0)
        ->and((float) Entry::query()->where('type', 'transfer')->sole()->vat)->toBe(0.0);
});

it('adds repeating entries when they fall due, once', function () {
    $this->travelTo('2026-12-15 09:00');
    $rent = Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-09-10', 'amount' => 4000, 'vat' => 0, 'payee' => 'المالك', 'repeat' => 'monthly']);
    expect($rent->next_repeat_on->toDateString())->toBe('2026-10-10');
    Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-12-01', 'amount' => 99, 'repeat' => 'yearly']);

    expect(Expenses::repeatDue())->toBe(3)->and(Expenses::repeatDue())->toBe(0);

    $copies = Entry::query()->where('repeated_from_id', $rent->id)->orderBy('entry_date')->get();
    expect($copies->map(fn ($e) => $e->entry_date->toDateString())->all())->toBe(['2026-10-10', '2026-11-10', '2026-12-10'])
        ->and($copies->every(fn ($e) => $e->repeat === 'none' && $e->payee === 'المالك'))->toBeTrue()
        ->and($rent->fresh()->next_repeat_on->toDateString())->toBe('2027-01-10');

    $this->travelTo('2027-01-10 02:00');
    expect(Expenses::repeatDue())->toBe(1);
});

it('reports profit and VAT including paid Store orders and issued invoices', function () {
    $this->travelTo('2026-12-15 09:00');
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-invoice'))->toBe([]);

    $order = fn (string $payment, string $status, int $total, int $vat, string $paid) => DB::table('qalam_store_orders')->insert([
        'token' => bin2hex(random_bytes(8)), 'payment_method' => 'cod', 'customer_name' => 'عميل', 'phone' => '0500000000', 'address' => '{}',
        'subtotal' => $total - $vat, 'vat' => $vat, 'total' => $total, 'status' => $status, 'payment_status' => $payment, 'paid_at' => $paid, 'created_at' => $paid, 'updated_at' => $paid,
    ]);
    $order('paid', 'completed', 115000, 15000, '2026-12-05 10:00:00');
    $order('paid', 'cancelled', 23000, 3000, '2026-12-06 10:00:00');
    $order('unpaid', 'pending', 46000, 6000, '2026-12-07 10:00:00');
    $order('paid', 'completed', 11500, 1500, '2026-11-30 10:00:00');
    DB::table('qalam_invoices')->insert([
        ['kind' => 'invoice', 'status' => 'issued', 'issued_at' => '2026-12-08 10:00:00', 'subtotal' => 200000, 'vat' => 30000, 'total' => 230000],
        ['kind' => 'credit', 'status' => 'issued', 'issued_at' => '2026-12-09 10:00:00', 'subtotal' => 20000, 'vat' => 3000, 'total' => 23000],
        ['kind' => 'invoice', 'status' => 'draft', 'issued_at' => null, 'subtotal' => 900000, 'vat' => 0, 'total' => 900000],
    ]);
    $rent = Category::query()->create(['name' => 'الإيجار']);
    Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-12-01', 'amount' => 4600, 'vat' => 600, 'category_id' => $rent->id]);
    Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-12-02', 'amount' => 100]);
    Entry::query()->create(['type' => 'income', 'entry_date' => '2026-12-03', 'amount' => 300]);
    Entry::query()->create(['type' => 'expense', 'entry_date' => '2026-11-02', 'amount' => 999]);

    $report = Expenses::report(...Expenses::period('this_month'));

    expect($report['sources'])->toBe([
        ['name' => 'طلبات المتجر المدفوعة', 'amount' => 1150.0, 'vat' => 150.0, 'count' => 1],
        ['name' => 'الفواتير الصادرة', 'amount' => 2070.0, 'vat' => 270.0, 'count' => 2],
    ])
        ->and($report['income_total'])->toBe(3520.0)->and($report['expense_total'])->toBe(4700.0)->and($report['profit'])->toBe(-1180.0)
        ->and($report['vat_out'])->toBe(420.0)->and($report['vat_in'])->toBe(600.0)->and($report['vat_due'])->toBe(-180.0)
        ->and(collect($report['expenses'])->pluck('name')->all())->toBe(['الإيجار', 'بدون تصنيف']);

    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-expenses', ['store_income' => false, 'invoice_income' => false]);
    expect(Expenses::report(...Expenses::period('this_month'))['sources'])->toBe([]);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(Report::class)->assertOk()->assertSee('الإيجار')->set('period', 'last_month')->assertSee('999.00')->set('period', 'nonsense')->assertSet('period', 'this_month');
});

it('records goods received in Inventory as a purchase expense', function () {
    expect(app(PluginManager::class)->activate('qalam-inventory'))->toBe([]);
    $supplier = \QalamInventory\Models\Supplier::query()->create(['name' => 'مصنع الخزف']);
    $item = \QalamInventory\Models\Item::query()->create(['name' => 'كوب', 'unit' => 'قطعة']);
    $order = \QalamInventory\Models\PurchaseOrder::query()->create(['supplier_id' => $supplier->id, 'warehouse_id' => \QalamInventory\Models\Warehouse::query()->first()->id]);
    $line = $order->lines()->create(['item_id' => $item->id, 'quantity' => 10, 'unit_cost' => 12.5, 'sort' => 0]);
    $order->recalculate();
    \QalamInventory\Inventory::place($order->fresh());

    \QalamInventory\Inventory::receive($order->fresh(), [$line->id => 4]);

    $entry = Entry::query()->sole();
    expect($entry)->type->toBe('expense')->payee->toBe('مصنع الخزف')->reference->toBe($order->fresh()->number)
        ->and((float) $entry->amount)->toBe(50.0)->and($entry->category->name)->toBe('المشتريات');

    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-expenses', ['record_purchases' => false]);
    \QalamInventory\Inventory::receive($order->fresh(), [$line->id => 6]);
    expect(Entry::query()->count())->toBe(1);
});

it('exports entries as CSV safely and keeps finance to people who manage sales', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $entry = Entry::query()->create(['type' => 'expense', 'entry_date' => now()->toDateString(), 'amount' => 230, 'vat' => 30, 'payee' => '=HYPERLINK("x")', 'receipt_path' => 'qalam-expenses/r.pdf', 'receipt_name' => 'r.pdf']);
    Storage::disk('local')->put('qalam-expenses/r.pdf', 'pdf');

    $csv = Expenses::csv(...Expenses::period('this_month'));
    expect($csv)->toContain("'=HYPERLINK")->toContain('230.00,30.00,200.00')->toStartWith("\xEF\xBB\xBF");

    Livewire::test(Report::class)->callAction('csv')->assertFileDownloaded();

    foreach (['/admin/qalam-expenses', '/admin/qalam-expenses/create', '/admin/qalam-expenses/'.$entry->id.'/edit', '/admin/qalam-expenses-accounts', '/admin/qalam-expenses-categories', '/admin/qalam-expenses-report'] as $url) {
        $this->get($url)->assertOk();
    }

    $entry->delete();
    expect(Storage::disk('local')->exists('qalam-expenses/r.pdf'))->toBeFalse();

    $this->actingAs(User::factory()->role('editor')->create());
    expect($this->get('/admin/qalam-expenses')->status())->toBeIn([302, 403])
        ->and($this->get('/admin/qalam-expenses-report')->status())->toBeIn([302, 403]);
});

it('names both accounts on a transfer in the entries list', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $bank = Account::query()->create(['name' => 'البنك', 'opening_balance' => 10000]);
    $cash = Account::query()->create(['name' => 'الصندوق', 'kind' => 'cash']);
    Entry::query()->create(['type' => 'transfer', 'entry_date' => '2026-12-03', 'amount' => 700, 'account_id' => $bank->id, 'to_account_id' => $cash->id]);

    $this->get('/admin/qalam-expenses')->assertOk()->assertSee('من البنك إلى الصندوق')->assertDontSee(':from');
});
