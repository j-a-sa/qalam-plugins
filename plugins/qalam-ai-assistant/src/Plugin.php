<?php

namespace QalamAiAssistant;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamAiAssistant\Filament\AgentPage;
use QalamAiAssistant\Filament\Resources\AltText\AltTextResource;
use QalamAiAssistant\Filament\Resources\Writing\WritingResource;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('ai.in_use', fn () => true);
    }

    public function adminPages(): array
    {
        return [AgentPage::class];
    }

    public function adminResources(): array
    {
        return [WritingResource::class, AltTextResource::class];
    }
}
