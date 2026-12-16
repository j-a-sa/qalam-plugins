<?php

namespace QalamAbTesting;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamAbTesting\Filament\Resources\Tests\AbTestResource;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('head.tags', function (string $tags) {
            try {
                return $tags.Ab::script();
            } catch (Throwable $e) {
                report($e);

                return $tags;
            }
        }, 30);

        Hooks::action('qalam-forms.submitted', fn () => Ab::goal('form'));
        Hooks::action('qalam-store.order_placed', fn () => Ab::goal('order'));
    }

    public function adminResources(): array
    {
        return [AbTestResource::class];
    }
}
