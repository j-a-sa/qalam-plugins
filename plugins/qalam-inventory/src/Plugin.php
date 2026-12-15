<?php

namespace QalamInventory;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamInventory\Filament\Resources\Items\ItemResource;
use QalamInventory\Filament\Resources\Movements\MovementResource;
use QalamInventory\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use QalamInventory\Filament\Resources\Suppliers\SupplierResource;
use QalamInventory\Filament\Resources\Warehouses\WarehouseResource;
use QalamInventory\Models\Warehouse;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::action('qalam-store.order_placed', fn ($order) => $this->quietly(fn () => Inventory::fromOrder($order, -1, 'sale')));
        Hooks::action('qalam-store.order_status', function ($order, $status) {
            if ($status === 'cancelled') {
                $this->quietly(fn () => Inventory::fromOrder($order, 1, 'return'));
            }
        });

        Hooks::filter('dashboard.metrics', function (array $metrics) {
            if (! ItemResource::canViewAny()) {
                return $metrics;
            }

            try {
                $low = Inventory::low()->count();
                $metrics[] = [
                    'key' => 'qalam-inventory.stock',
                    'label' => __('qalam-inventory::messages.dashboard_label'),
                    'icon' => 'heroicon-o-cube',
                    'sort' => 47,
                    'value' => \QalamInventory\Models\PurchaseOrder::query()->whereIn('status', ['ordered', 'partial'])->count(),
                    'url' => ItemResource::getUrl(),
                    'attention' => $low > 0 ? ['count' => $low, 'text' => trans_choice('qalam-inventory::messages.dashboard_low', $low, ['count' => $low]), 'tone' => 'warning'] : null,
                ];
            } catch (Throwable $e) {
                report($e);
            }

            return $metrics;
        });
    }

    public function activate(): void
    {
        if (Warehouse::query()->doesntExist()) {
            Warehouse::query()->create(['name' => \App\Support\Locales::default() === 'ar' ? 'المستودع الرئيسي' : 'Main warehouse', 'code' => 'MAIN', 'is_online' => true]);
        }
    }

    private function quietly(callable $run): void
    {
        try {
            $run();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function adminResources(): array
    {
        return [ItemResource::class, PurchaseOrderResource::class, SupplierResource::class, WarehouseResource::class, MovementResource::class];
    }
}
