<?php

namespace QalamCompanyProfile;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamCompanyProfile\Filament\ProfilePage;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('sitemap.urls', fn (array $urls) => Config::get()['access'] === 'public'
            ? [...$urls, ['loc' => url('/company-profile'), 'lastmod' => null]]
            : $urls);

        Hooks::filter('theme.footer', fn (string $html) => $html.$this->footerLink(), 70);
    }

    public function adminPages(): array
    {
        return [ProfilePage::class];
    }

    public function footerLink(): string
    {
        $config = Config::get();

        if (! $config['footer_link'] || $config['access'] !== 'public') {
            return '';
        }

        return '<p class="qcp-footer-link" style="text-align:center;margin:.75rem 0;font-size:.9em"><a href="'.e(url('/company-profile')).'">'
            .e(__('qalam-company-profile::messages.footer_link')).'</a></p>';
    }
}
