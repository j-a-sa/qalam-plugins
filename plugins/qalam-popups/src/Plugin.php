<?php

namespace QalamPopups;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamPopups\Filament\Resources\Leads\LeadResource;
use QalamPopups\Filament\Resources\Popups\PopupResource;
use QalamPopups\Models\Lead;
use QalamPopups\Models\Popup;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-popups' => [
                'label' => fn () => __('qalam-popups::messages.privacy_label'),
                'model' => Lead::class,
                'email' => 'email',
                'export' => ['email', 'name', 'page', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('theme.body_end', fn (string $html) => $html.$this->runtime(), 70);
    }

    public function adminResources(): array
    {
        return [PopupResource::class, LeadResource::class];
    }

    public function runtime(): string
    {
        $locale = app()->getLocale();
        $popups = Popup::query()->live()->where(fn ($q) => $q->whereNull('locale')->orWhere('locale', $locale))->orderByDesc('id')->get();

        if ($popups->isEmpty()) {
            return '';
        }

        return view('qalam-popups::runtime', [
            'popups' => $popups->map(fn (Popup $p) => $p->payload($locale))->all(),
            'locale' => $locale,
            'dir' => qalam_dir($locale),
            'endpoints' => ['event' => url('/qalam-popups/event'), 'lead' => url('/qalam-popups/lead')],
            'captcha' => $popups->contains(fn (Popup $p) => $p->goal === 'email') ? (string) \App\Plugins\Hooks::applyFilters('captcha.widget', '', 'popups') : '',
            'labels' => [
                'close' => __('qalam-popups::messages.close'),
                'email' => __('qalam-popups::messages.email_placeholder'),
                'subscribe' => __('qalam-popups::messages.subscribe'),
                'copy' => __('qalam-popups::messages.copy'),
                'copied' => __('qalam-popups::messages.copied'),
                'error' => __('qalam-popups::messages.network'),
                'go' => __('qalam-popups::messages.go'),
            ],
        ])->render();
    }
}
