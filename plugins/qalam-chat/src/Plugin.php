<?php

namespace QalamChat;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use QalamChat\Filament\ChatSettingsPage;
use QalamChat\Filament\Resources\Conversations\ConversationResource;
use QalamChat\Models\Conversation;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-chat' => [
                'label' => fn () => __('qalam-chat::messages.privacy_label'),
                'model' => Conversation::class,
                'email' => 'contact',
                'export' => ['name', 'contact', 'page', 'created_at', 'messages'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('ai.in_use', fn () => true);
        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['chat' => [
            'label' => __('qalam-chat::messages.hub'),
            'icon' => 'heroicon-o-chat-bubble-left-right',
            'group' => __('admin.nav.content'),
            'sort' => 29,
            'items' => [
                ['page' => ConversationResource::class],
                ['page' => ChatSettingsPage::class],
                ['page' => \QalamChat\Filament\WhatsappPage::class],
            ],
        ]]);
        Hooks::filter('theme.body_end', fn (string $html) => $html.$this->widget(), 45);
    }

    public function adminPages(): array
    {
        return [ChatSettingsPage::class, \QalamChat\Filament\WhatsappPage::class];
    }

    public function uninstall(): void
    {
        app(\App\Core\Settings\Settings::class)->set(WhatsappConfig::KEY, null);
    }

    public function adminResources(): array
    {
        return [ConversationResource::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => Conversation::query()->where('status', 'bot')->where('last_message_at', '<', now()->subDays(90))->delete())->daily()->name('qalam-chat:prune');
    }

    /**
     * One contact button: the chat panel lists the WhatsApp agents above the conversation. With the
     * chat switched off, WhatsApp keeps its own button.
     */
    public function widget(): string
    {
        $whatsapp = WhatsappConfig::widgetData();

        if (! $this->setting('enabled', true)) {
            return $whatsapp === null ? '' : view('qalam-chat::whatsapp', $whatsapp)->render();
        }

        $locale = app()->getLocale();
        $suggestions = rescue(
            fn () => DB::table('qalam_faq_items')->where('is_active', true)->where('locale', $locale)->orderBy('sort')->limit(3)->pluck('question')->all(),
            [],
            false,
        );

        $title = qalam_setting('general.site_title', config('app.name'));
        $config = Config::get();

        return view('qalam-chat::widget', [
            'position' => $this->setting('position', 'left') === 'right' ? 'right' : 'left',
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $this->setting('color')) ? $this->setting('color') : '#0f3d3e',
            'name' => Config::text($config, 'bot_name', $locale) ?? __('qalam-chat::messages.assistant'),
            'greeting' => Config::text($config, 'greeting', $locale) ?? __('qalam-chat::messages.greeting', ['site' => is_array($title) ? reset($title) : $title]),
            'suggestions' => $suggestions,
            'locale' => $locale,
            'dir' => qalam_dir($locale),
            'endpoints' => ['send' => url('/qalam-chat/send'), 'poll' => url('/qalam-chat/poll'), 'handoff' => url('/qalam-chat/handoff')],
            'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'chat'),
            'whatsapp' => $whatsapp,
            'labels' => collect(['open', 'close', 'placeholder', 'send', 'sources', 'talk_to_team', 'your_name', 'your_contact', 'submit', 'typing', 'network', 'waiting'])
                ->mapWithKeys(fn ($k) => [$k => __('qalam-chat::messages.'.$k)])->all(),
        ])->render();
    }
}
