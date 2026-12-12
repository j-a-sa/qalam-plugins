<?php

namespace QalamInvoice;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamInvoice\Filament\Resources\Invoices\InvoiceResource;
use QalamInvoice\Filament\SettingsPage;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['invoices' => true]);
        Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, self::customerRows()));
        Hooks::filter('dashboard.actions', fn (mixed $actions) => Dashboard::actions($actions));
    }

    public function boot(): void
    {
        StoreBridge::boot();

        if (app()->runningInConsole()) {
            $command = \Illuminate\Support\Facades\Artisan::command('qalam-invoice:fatoora-test {--otp=123345}', function () {
                $passed = SandboxTest::run((string) $this->option('otp'), function (string $step, bool $ok, string $detail) {
                    $this->line(($ok ? '<info>PASS</info> ' : '<error>FAIL</error> ').$step.'  '.$detail);
                });
                $this->newLine();
                $passed ? $this->info('Fatoora sandbox: all checks passed.') : $this->error('Fatoora sandbox: failed.');

                return $passed ? 0 : 1;
            })->purpose('Run the ZATCA Fatoora sandbox compliance checks with Qalam Invoice');
            $kernel = app(\Illuminate\Contracts\Console\Kernel::class);

            if ((fn () => property_exists($this, 'artisan') && $this->artisan !== null)->call($kernel)) {
                $kernel->registerCommand($command);
            }
        }
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Submitter::retryPending())->everyFiveMinutes()->name('qalam-invoice:submit')->withoutOverlapping();
        $schedule->call(fn () => self::pruneTempFiles())->daily()->name('qalam-invoice:prune');
    }

    public static function pruneTempFiles(): int
    {
        $removed = 0;
        $before = time() - 86400;
        $dir = storage_path('framework/cache/qalam-invoice');

        foreach ([...(glob($dir.'/qr-*.svg') ?: []), ...(glob($dir.'/xml-*.xml') ?: [])] as $file) {
            if (is_file($file) && filemtime($file) < $before && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    public function adminPages(): array
    {
        return [SettingsPage::class];
    }

    public function adminResources(): array
    {
        return [InvoiceResource::class];
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamInvoice\Models\Invoice::query()->toBase()->where('status', 'issued')->where('kind', 'invoice')->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)
            ->get(['customer_name', 'customer_email', 'customer_phone', 'created_at', 'total', 'rounding', 'store_order_id'])
            ->map(fn ($i) => ['name' => $i->customer_name, 'email' => $i->customer_email, 'phone' => $i->customer_phone, 'at' => strtotime((string) $i->created_at), 'amount' => $i->store_order_id ? 0 : (int) $i->total + (int) $i->rounding])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.invoices')])->all();
    }
}
