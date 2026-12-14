<?php

namespace QalamAccessibility;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamAccessibility\Filament\CheckerPage;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('theme.body_end', fn (string $html) => $html.$this->toolbar(), 40);
    }

    public function adminPages(): array
    {
        return [CheckerPage::class];
    }

    public function toolbar(): string
    {
        if (! $this->setting('toolbar', true)) {
            return '';
        }

        $color = (string) $this->setting('color', '#1d4ed8');

        return view('qalam-accessibility::toolbar', [
            'position' => $this->setting('position', 'start') === 'end' ? 'end' : 'start',
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#1d4ed8',
        ])->render();
    }
}
