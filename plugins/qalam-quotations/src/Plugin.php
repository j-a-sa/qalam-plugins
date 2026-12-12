<?php

namespace QalamQuotations;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamQuotations\Filament\Resources\Products\ProductResource;
use QalamQuotations\Filament\Resources\Quotations\QuotationResource;
use QalamQuotations\Filament\SettingsPage;
use QalamQuotations\Models\Quotation;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['quotations' => true]);
        Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, self::customerRows()));
        Hooks::action('qalam-store.product_saved', fn (object $product) => \QalamQuotations\Models\Product::syncFromStore($product));
        Hooks::action('qalam-store.product_deleted', fn (object $product) => \QalamQuotations\Models\Product::query()->where('store_product_id', $product->id)->delete());
        Hooks::filter('dashboard.metrics', fn (mixed $metrics) => Dashboard::metrics($metrics));
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => self::expire())->dailyAt('00:30')->name('qalam-quotations:expire')->withoutOverlapping();
    }

    public function adminPages(): array
    {
        return [SettingsPage::class];
    }

    public function adminResources(): array
    {
        return [QuotationResource::class, ProductResource::class];
    }

    public static function expire(): int
    {
        return Quotation::query()
            ->whereIn('status', ['draft', 'sent'])
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamQuotations\Models\Quotation::query()->toBase()->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)
            ->get(['customer_name', 'customer_email', 'customer_phone', 'created_at'])
            ->map(fn ($q) => ['name' => $q->customer_name, 'email' => $q->customer_email, 'phone' => $q->customer_phone, 'at' => strtotime((string) $q->created_at)])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.quotations')])->all();
    }
}
