<?php

namespace QalamInventory;

use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use QalamInventory\Models\Item;
use QalamInventory\Models\Movement;
use QalamInventory\Models\PurchaseOrder;
use QalamInventory\Models\Stock;
use QalamInventory\Models\Warehouse;
use RuntimeException;
use Throwable;

final class Inventory
{
    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-inventory');
    }

    public static function storeActive(): bool
    {
        return app(PluginManager::class)->isActive('qalam-store');
    }

    public static function branchesActive(): bool
    {
        return app(PluginManager::class)->isActive('qalam-branches');
    }

    public static function mirrors(Item $item, Warehouse $warehouse): bool
    {
        return $warehouse->is_online && $item->linked();
    }

    public static function storeStock(Item $item): ?int
    {
        $value = $item->store_variant_id
            ? \QalamStore\Models\Variant::query()->whereKey($item->store_variant_id)->value('stock')
            : \QalamStore\Models\Product::query()->whereKey($item->store_product_id)->value('stock');

        return $value === null ? null : (int) $value;
    }

    public static function quantity(Item $item, Warehouse $warehouse): int
    {
        if (self::mirrors($item, $warehouse)) {
            return (int) self::storeStock($item);
        }

        return (int) Stock::query()->where('item_id', $item->id)->where('warehouse_id', $warehouse->id)->value('quantity');
    }

    public static function levels(Item $item): Collection
    {
        return Warehouse::query()->where('is_active', true)->orderByDesc('is_online')->orderBy('name')->get()
            ->map(fn (Warehouse $w) => ['warehouse' => $w, 'quantity' => self::quantity($item, $w)]);
    }

    public static function total(Item $item): int
    {
        $total = (int) Stock::query()->where('item_id', $item->id)
            ->whereHas('warehouse', fn ($q) => $q->where('is_active', true)->when($item->linked(), fn ($w) => $w->where('is_online', false)))
            ->sum('quantity');

        if ($item->linked() && ($online = Warehouse::online()) && $online->is_active) {
            $total += (int) self::storeStock($item);
        }

        return $total;
    }

    public static function move(Item $item, Warehouse $warehouse, int $change, string $kind, ?string $note = null, ?PurchaseOrder $order = null, ?string $reference = null, ?int $userId = null): Movement
    {
        if ($change === 0) {
            throw new RuntimeException('Nothing to move.');
        }

        return DB::transaction(function () use ($item, $warehouse, $change, $kind, $note, $order, $reference, $userId) {
            $negativeAllowed = (bool) self::plugin()?->setting('allow_negative', false) || in_array($kind, ['receive', 'return'], true);

            if (self::mirrors($item, $warehouse)) {
                $model = $item->store_variant_id ? \QalamStore\Models\Variant::query()->whereKey($item->store_variant_id) : \QalamStore\Models\Product::query()->whereKey($item->store_product_id);
                $current = $model->clone()->lockForUpdate()->value('stock');

                if (! $negativeAllowed && (int) $current + $change < 0) {
                    throw new RuntimeException(__('qalam-inventory::messages.not_enough', ['available' => (int) $current]));
                }

                if ($current === null) {
                    $model->clone()->update(['stock' => 0]);
                }

                \QalamStore\Models\Product::moveStock((int) $item->store_product_id, $item->store_variant_id ? (int) $item->store_variant_id : null, $change);
                $balance = (int) self::storeStock($item);
            } else {
                $row = Stock::query()->where('item_id', $item->id)->where('warehouse_id', $warehouse->id)->lockForUpdate()->first()
                    ?? Stock::query()->create(['item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 0]);

                if (! $negativeAllowed && $row->quantity + $change < 0) {
                    throw new RuntimeException(__('qalam-inventory::messages.not_enough', ['available' => $row->quantity]));
                }

                $row->increment('quantity', $change);
                $balance = (int) $row->fresh()->quantity;
            }

            return Movement::query()->create([
                'item_id' => $item->id,
                'warehouse_id' => $warehouse->id,
                'change' => $change,
                'balance' => $balance,
                'kind' => $kind,
                'reference' => $reference ?? $order?->number,
                'purchase_order_id' => $order?->id,
                'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 300) : null,
                'user_id' => $userId ?? auth()->id(),
            ]);
        });
    }

    public static function count(Item $item, Warehouse $warehouse, int $counted, ?string $note = null): ?Movement
    {
        $difference = $counted - self::quantity($item, $warehouse);

        return $difference === 0 ? null : self::move($item, $warehouse, $difference, 'count', $note);
    }

    public static function transfer(Item $item, Warehouse $from, Warehouse $to, int $quantity, ?string $note = null): void
    {
        if ($quantity <= 0 || $from->is($to)) {
            throw new RuntimeException(__('qalam-inventory::messages.bad_transfer'));
        }

        DB::transaction(function () use ($item, $from, $to, $quantity, $note) {
            $reference = 'TR-'.now()->format('ymdHis');
            self::move($item, $from, -$quantity, 'transfer_out', $note, null, $reference);
            self::move($item, $to, $quantity, 'transfer_in', $note, null, $reference);
        });
    }

    public static function place(PurchaseOrder $order): void
    {
        if (! $order->isEditable() || $order->lines()->count() === 0) {
            throw new RuntimeException(__('qalam-inventory::messages.cannot_place'));
        }

        $order->recalculate();
        $order->forceFill(['status' => 'ordered', 'ordered_at' => now()])->save();

        if ((bool) self::plugin()?->setting('email_supplier', true) && filter_var($order->supplier?->email, FILTER_VALIDATE_EMAIL)) {
            try {
                $lines = $order->lines()->with('item')->get()->map(fn ($l) => '- '.$l->item->name.($l->item->sku ? ' ('.$l->item->sku.')' : '').' × '.$l->quantity.' @ '.number_format((float) $l->unit_cost, 2))->implode("\n");
                $body = __('qalam-inventory::messages.mail_po_body', [
                    'supplier' => $order->supplier->contact_name ?: $order->supplier->name,
                    'number' => $order->number,
                    'lines' => $lines,
                    'total' => number_format((float) $order->total, 2).' '.__('qalam-inventory::messages.currency'),
                    'warehouse' => $order->warehouse->name.($order->warehouse->address ? ' — '.$order->warehouse->address : ''),
                    'date' => $order->expected_date ? qalam_date($order->expected_date) : '—',
                    'site' => self::siteTitle(),
                ]);
                Mail::raw($body, fn ($m) => $m->to($order->supplier->email)->subject(__('qalam-inventory::messages.mail_po_subject', ['number' => $order->number, 'site' => self::siteTitle()])));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public static function receive(PurchaseOrder $order, array $quantities, ?string $note = null): int
    {
        if (! $order->canReceive()) {
            throw new RuntimeException(__('qalam-inventory::messages.cannot_receive'));
        }

        $value = 0.0;
        $received = DB::transaction(function () use ($order, $quantities, $note, &$value) {
            $received = 0;

            foreach ($order->lines()->with('item')->lockForUpdate()->get() as $line) {
                $quantity = min($line->remaining(), max(0, (int) ($quantities[$line->id] ?? 0)));

                if ($quantity === 0) {
                    continue;
                }

                self::move($line->item, $order->warehouse, $quantity, 'receive', $note, $order);
                $line->increment('received', $quantity);

                if ((float) $line->unit_cost > 0) {
                    $line->item->forceFill(['cost' => $line->unit_cost])->save();
                }

                $received += $quantity;
                $value += $quantity * (float) $line->unit_cost;
            }

            if ($received === 0) {
                throw new RuntimeException(__('qalam-inventory::messages.nothing_received'));
            }

            $complete = $order->lines()->get()->every(fn ($l) => $l->remaining() === 0);
            $order->forceFill(['status' => $complete ? 'received' : 'partial', 'received_at' => $complete ? now() : null])->save();

            return $received;
        });

        try {
            Hooks::doAction('qalam-inventory.received', $order->fresh(), $received, round($value, 2));
        } catch (Throwable $e) {
            report($e);
        }

        return $received;
    }

    public static function low(): Collection
    {
        return Item::query()->where('is_active', true)->where('reorder_level', '>', 0)->get()->filter(fn (Item $i) => $i->isLow())->values();
    }

    public static function fromOrder(object $order, int $sign, string $kind): void
    {
        $online = Warehouse::online();

        if (! $online || ! self::storeActive()) {
            return;
        }

        foreach ($order->items()->get() as $line) {
            if (! $line->product_id) {
                continue;
            }

            $items = Item::query()->where('store_product_id', $line->product_id)
                ->when($line->variant_id, fn ($q) => $q->where('store_variant_id', $line->variant_id), fn ($q) => $q->whereNull('store_variant_id'))->get();

            foreach ($items as $item) {
                Movement::query()->create([
                    'item_id' => $item->id,
                    'warehouse_id' => $online->id,
                    'change' => $sign * (int) $line->quantity,
                    'balance' => (int) self::storeStock($item),
                    'kind' => $kind,
                    'reference' => (string) $order->number,
                    'user_id' => null,
                ]);
            }
        }
    }

    public static function storeOptions(?string $search = null): array
    {
        if (! self::storeActive()) {
            return [];
        }

        $options = [];
        $products = \QalamStore\Models\Product::query()->when($search, fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%'))
            ->orderBy('name')->limit(200)->get(['id', 'name', 'sku']);
        $variants = \QalamStore\Models\Variant::query()->whereIn('product_id', $products->pluck('id'))->orderBy('sort')->get(['id', 'product_id', 'name'])->groupBy('product_id');

        foreach ($products as $product) {
            $options[Item::linkKey($product->id, null)] = $product->name.($product->sku ? ' · '.$product->sku : '');

            foreach ($variants->get($product->id, collect()) as $variant) {
                $options[Item::linkKey($product->id, $variant->id)] = $product->name.' — '.$variant->name;
            }
        }

        return $options;
    }

    public static function branchOptions(): array
    {
        return self::branchesActive() ? \QalamBranches\Models\Branch::query()->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    public static function siteTitle(?string $locale = null): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));

        return is_array($title) ? (string) ($title[$locale ?? app()->getLocale()] ?? reset($title)) : (string) $title;
    }

    public static function money(float $value): string
    {
        return number_format($value, 2).' '.__('qalam-inventory::messages.currency');
    }
}
