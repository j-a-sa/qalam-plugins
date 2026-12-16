<?php

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamInventory\Filament\Resources\Items\ItemResource;
use QalamInventory\Filament\Resources\Items\Pages\ViewItem;
use QalamInventory\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use QalamInventory\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use QalamInventory\Inventory;
use QalamInventory\Models\Item;
use QalamInventory\Models\Movement;
use QalamInventory\Models\PurchaseOrder;
use QalamInventory\Models\Supplier;
use QalamInventory\Models\Warehouse;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-inventory'))->toBe([]);
    $this->main = Warehouse::query()->sole();
    $this->main->update(['is_online' => false]);
    $this->jeddah = Warehouse::query()->create(['name' => 'مستودع جدة', 'code' => 'jed']);
    $this->supplier = Supplier::query()->create(['name' => 'مصنع الخزف', 'email' => 'Sales@Example.com', 'contact_name' => 'فهد']);
    $this->item = Item::query()->create(['name' => 'كوب فخاري', 'sku' => 'MUG-1', 'unit' => 'قطعة', 'cost' => 12, 'reorder_level' => 5, 'supplier_id' => $this->supplier->id]);
});

function qinvOrder($test, array $lines): PurchaseOrder
{
    $order = PurchaseOrder::query()->create(['supplier_id' => $test->supplier->id, 'warehouse_id' => $test->main->id]);

    foreach ($lines as $i => [$item, $quantity, $cost]) {
        $order->lines()->create(['item_id' => $item->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'sort' => $i]);
    }

    $order->recalculate();

    return $order->fresh();
}

it('creates a main warehouse on first activation and numbers orders', function () {
    expect($this->main->code)->toBe('MAIN')->and($this->jeddah->code)->toBe('JED')
        ->and(qinvOrder($this, [])->number)->toBe('PO-'.now()->format('Y').'-0001')
        ->and(qinvOrder($this, [])->number)->toBe('PO-'.now()->format('Y').'-0002');
});

it('places a purchase order, emails the supplier and receives it in parts', function () {
    $order = qinvOrder($this, [[$this->item, 10, 11.5]]);
    expect((float) $order->total)->toBe(115.0);

    Inventory::place($order);
    $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    expect($order->fresh()->status)->toBe('ordered')->and($mail->getTo()[0]->getAddress())->toBe('sales@example.com')
        ->and($mail->getTextBody())->toContain('كوب فخاري (MUG-1) × 10')->toContain('115.00 ر.س');

    $line = $order->lines()->sole();
    $announced = [];
    \App\Plugins\Hooks::action('qalam-inventory.received', function ($received, int $quantity, float $value) use (&$announced) {
        $announced[] = [$received->status, $quantity, $value];
    });
    expect(Inventory::receive($order->fresh(), [$line->id => 4]))->toBe(4);
    expect($order->fresh()->status)->toBe('partial')->and(Inventory::quantity($this->item, $this->main))->toBe(4)
        ->and((float) $this->item->fresh()->cost)->toBe(11.5);

    expect(Inventory::receive($order->fresh(), [$line->id => 50]))->toBe(6);
    expect($order->fresh())->status->toBe('received')->received_at->not->toBeNull()
        ->and(Inventory::quantity($this->item, $this->main))->toBe(10)
        ->and(Movement::query()->where('kind', 'receive')->sum('change'))->toBe(10)
        ->and($announced)->toBe([['partial', 4, 46.0], ['received', 6, 69.0]]);

    expect(fn () => Inventory::receive($order->fresh(), [$line->id => 1]))->toThrow(RuntimeException::class);
});

it('adjusts, counts and transfers stock without going below zero', function () {
    Inventory::move($this->item, $this->main, 8, 'adjust');
    expect(fn () => Inventory::move($this->item, $this->main, -9, 'adjust'))->toThrow(RuntimeException::class, 'الكمية غير كافية. المتوفر: 8.');

    Inventory::transfer($this->item, $this->main, $this->jeddah, 3, 'لمعرض جدة');
    expect(Inventory::quantity($this->item, $this->main))->toBe(5)->and(Inventory::quantity($this->item, $this->jeddah))->toBe(3)
        ->and($this->item->total())->toBe(8);

    Inventory::count($this->item, $this->jeddah, 1, 'جرد آخر الشهر');
    expect(Inventory::quantity($this->item, $this->jeddah))->toBe(1)->and(Movement::query()->latest('id')->first())->kind->toBe('count')->change->toBe(-2)->balance->toBe(1);
    expect(Inventory::count($this->item, $this->jeddah, 1))->toBeNull();
    expect(fn () => Inventory::transfer($this->item, $this->main, $this->main, 1))->toThrow(RuntimeException::class);
});

it('flags items at their reorder level', function () {
    Inventory::move($this->item, $this->main, 6, 'adjust');
    expect(Inventory::low())->toHaveCount(0);

    Inventory::move($this->item, $this->main, -1, 'adjust');
    expect(Inventory::low()->pluck('id')->all())->toBe([$this->item->id]);

    $metric = collect(Hooks::applyFilters('dashboard.metrics', []))->firstWhere('key', 'qalam-inventory.stock');
    expect($metric)->toBeNull();
    $this->actingAs(User::factory()->role('admin')->create());
    $metric = collect(Hooks::applyFilters('dashboard.metrics', []))->firstWhere('key', 'qalam-inventory.stock');
    expect($metric['attention']['count'])->toBe(1)->and($metric['attention']['tone'])->toBe('warning');
});

it('uses the Store stock for linked items in the online warehouse and records sales', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $product = \QalamStore\Models\Product::query()->create(['name' => 'كوب فخاري', 'price' => 3000]);
    $this->main->update(['is_online' => true]);
    $this->jeddah->update(['is_online' => true]);
    $this->main = $this->main->fresh();
    expect($this->main->is_online)->toBeFalse();
    $online = $this->jeddah->fresh();
    $this->item->update(['store_link' => $product->id.':0']);
    $item = $this->item->fresh();

    expect($item->store_product_id)->toBe($product->id)->and($item->store_variant_id)->toBeNull()->and($item->store_link)->toBe($product->id.':0')
        ->and($product->fresh()->stock)->toBeNull();

    Inventory::move($item, $online, 12, 'receive');
    Inventory::move($item, $this->main, 4, 'adjust');
    expect($product->fresh()->stock)->toBe(12)->and(Inventory::quantity($item, $online))->toBe(12)->and($item->total())->toBe(16);

    $order = \QalamStore\Models\Order::query()->create(['status' => 'pending', 'payment_method' => 'bank', 'customer_name' => 'سارة', 'phone' => '0551234567', 'address' => [], 'subtotal' => 6000, 'total' => 6000]);
    $order->items()->create(['product_id' => $product->id, 'name' => 'كوب فخاري', 'unit_price' => 3000, 'quantity' => 2, 'total' => 6000]);
    \QalamStore\Models\Product::moveStock($product->id, null, -2);
    Hooks::doAction('qalam-store.order_placed', $order);

    $sale = Movement::query()->where('kind', 'sale')->sole();
    expect($sale)->change->toBe(-2)->balance->toBe(10)->reference->toBe($order->fresh()->number)->warehouse_id->toBe($online->id);

    $order->update(['status' => 'cancelled']);
    expect(Movement::query()->where('kind', 'return')->sole()->change)->toBe(2);
});

it('ties warehouses to branches when Branches is active', function () {
    expect(app(PluginManager::class)->activate('qalam-branches'))->toBe([]);
    $branch = \QalamBranches\Models\Branch::query()->create(['name' => 'فرع الرياض', 'city' => 'الرياض', 'slug' => 'riyadh']);
    $this->jeddah->update(['branch_id' => $branch->id]);

    expect(Inventory::branchOptions())->toBe([$branch->id => 'فرع الرياض'])->and($this->jeddah->fresh()->branchName())->toBe('فرع الرياض');
});

it('runs the admin screens for sales staff only', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Inventory::move($this->item, $this->main, 3, 'adjust');
    $order = qinvOrder($this, [[$this->item, 5, 10]]);

    foreach (['/admin/qalam-inventory', '/admin/qalam-inventory/create', '/admin/qalam-inventory/'.$this->item->id, '/admin/qalam-inventory-orders', '/admin/qalam-inventory-orders/create', '/admin/qalam-inventory-orders/'.$order->id, '/admin/qalam-inventory-suppliers', '/admin/qalam-inventory-warehouses', '/admin/qalam-inventory-movements'] as $url) {
        $this->get($url)->assertOk();
    }

    $this->get(ItemResource::getUrl('view', ['record' => $this->item]))->assertSee('مستودع جدة')->assertSee('كوب فخاري');

    Livewire::test(ViewItem::class, ['record' => $this->item->getRouteKey()])
        ->callAction('adjust', ['warehouse' => $this->jeddah->id, 'mode' => 'add', 'quantity' => 7, 'note' => 'رصيد افتتاحي'])->assertHasNoActionErrors();
    expect(Inventory::quantity($this->item, $this->jeddah))->toBe(7);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])->callAction('place');
    $line = $order->lines()->sole();
    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])->callAction('receive', ['lines' => [$line->id => 5]]);
    expect($order->fresh()->status)->toBe('received')->and(Inventory::quantity($this->item, $this->main))->toBe(8);
    $this->get(PurchaseOrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();

    $this->actingAs(User::factory()->role('editor')->create());
    expect(ItemResource::canViewAny())->toBeFalse();
});

it('has every message in both languages', function () {
    $ar = require dirname(__DIR__).'/lang/ar/messages.php';
    $en = require dirname(__DIR__).'/lang/en/messages.php';

    expect(array_keys($ar))->toEqualCanonicalizing(array_keys($en));
});
