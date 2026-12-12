<?php

namespace QalamPayments;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use Illuminate\Console\Scheduling\Schedule;
use QalamPayments\Providers\Geidea;
use QalamPayments\Providers\HyperPay;
use QalamPayments\Providers\Moyasar;
use QalamPayments\Providers\Provider;
use QalamPayments\Providers\Tap;

class Plugin extends BasePlugin
{
    public static function instance(): self
    {
        $plugin = app(PluginManager::class)->instance('qalam-payments');
        abort_unless($plugin instanceof self, 404);

        return $plugin;
    }

    public function register(): void
    {
        Hooks::filter('qalam-store.gateways', fn (mixed $gateways) => array_merge((array) $gateways, array_values(array_map(fn (Provider $p) => new StoreGateway($p), $this->providers()))));
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Reconcile::run())->everyFiveMinutes()->name('qalam-payments:reconcile')->withoutOverlapping(10);
    }

    /** @return array<string, Provider> */
    public function providers(): array
    {
        return ['moyasar' => new Moyasar($this), 'hyperpay' => new HyperPay($this), 'tap' => new Tap($this), 'geidea' => new Geidea($this)];
    }

    /** The gateway the store owner picked; only that one is offered at checkout. */
    public function active(): string
    {
        return (string) $this->setting('gateway', 'none');
    }

    /** A gateway whose details are filled in. Orders placed with it can still be paid after the owner switches gateway. */
    public function provider(string $id): ?Provider
    {
        $provider = $this->providers()[$id] ?? null;

        return $provider?->configured() ? $provider : null;
    }
}
