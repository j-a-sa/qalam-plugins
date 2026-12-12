<?php

namespace QalamImport;

use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamImport\Filament\ImportPage;

class Plugin extends BasePlugin
{
    public function adminPages(): array
    {
        return [ImportPage::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => MediaQueue::tick(10))->everyMinute()->name('qalam-import:media')->withoutOverlapping(10);
    }
}
