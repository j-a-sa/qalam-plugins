<?php

namespace QalamShortLinks;

use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamShortLinks\Filament\Resources\Links\LinkResource;

class Plugin extends BasePlugin
{
    public function register(): void
    {
    }

    public function adminResources(): array
    {
        return [LinkResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => ShortLinks::expire())->everyFifteenMinutes()->name('qalam-short-links:expire')->withoutOverlapping();
    }
}
