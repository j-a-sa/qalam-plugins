<?php

namespace QalamCaptcha\Filament;

use App\Filament\Concerns\HasFeatureToggle;
use App\Filament\Support\AdminHubs;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Pages\Page;
use QalamCaptcha\Verdict;
use UnitEnum;

class SpamLog extends Page
{
    use HasFeatureToggle;

    protected static ?string $slug = 'qalam-captcha-spam';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?int $navigationSort = 74;

    protected string $view = 'qalam-captcha::spam-log';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-captcha::messages.spam_log');
    }

    public function getTitle(): string
    {
        return __('qalam-captcha::messages.spam_log');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    protected function getViewData(): array
    {
        $spam = app(PluginManager::class)->instance('qalam-captcha')->spam();
        $contexts = $spam->blockedCounts();
        $reasons = [];

        foreach ($spam->reasonCounts() as $reason => $count) {
            $reasons[Verdict::label($reason)] = $count;
        }

        return [
            'total' => array_sum($contexts),
            'contexts' => $contexts,
            'reasons' => $reasons,
            'settings' => AdminHubs::pluginSettingsUrl('qalam-captcha'),
        ];
    }

    public static function featureIsOn(): bool
    {
        return (bool) app(PluginManager::class)->instance('qalam-captcha')?->spam()->enabled();
    }

    public static function featureSettingsUrl(): ?string
    {
        return AdminHubs::pluginSettingsUrl('qalam-captcha');
    }
}
