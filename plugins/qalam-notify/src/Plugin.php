<?php

namespace QalamNotify;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamNotify\Filament\NotifyPage;
use QalamNotify\Filament\Resources\Automations\AutomationResource;
use QalamNotify\Filament\Resources\Logs\LogResource;
use QalamNotify\Models\LogEntry;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['notify' => [
            'label' => __('qalam-notify::messages.hub'),
            'icon' => 'heroicon-o-bell-alert',
            'group' => __('admin.nav.system'),
            'sort' => 73,
            'items' => [
                ['page' => AutomationResource::class],
                ['page' => LogResource::class],
                ['page' => NotifyPage::class],
            ],
        ]]);
        Hooks::action('qalam-forms.submitted', fn ($form, array $data) => Sender::fire('form_submitted', Triggers::form($form, $data)));
        Hooks::action('qalam-bookings.created', fn ($booking) => Sender::fire('booking_created', Triggers::booking($booking)));
        Hooks::action('qalam-bookings.reminder', fn ($booking) => Sender::fire('booking_reminder', Triggers::booking($booking)));
        Hooks::action('qalam-bookings.status', function ($booking, string $to) {
            if (in_array($to, ['confirmed', 'cancelled'], true)) {
                Sender::fire('booking_'.$to, Triggers::booking($booking));
            }
        });
        Hooks::action('qalam-memberships.joined', fn ($member) => Sender::fire('member_joined', Triggers::member($member)));
        Hooks::action('qalam-memberships.activated', fn ($member) => Sender::fire('member_activated', Triggers::member($member)));
        Hooks::action('post.published', fn (Post $post) => Sender::fire('post_published', Triggers::post($post)));
        Hooks::action('qalam-store.order_placed', fn ($order) => Sender::fire('order_placed', Triggers::order($order)));
        Hooks::action('qalam-store.order_paid', fn ($order) => Sender::fire('order_paid', Triggers::order($order)));
        Hooks::action('qalam-store.order_status', function ($order, string $to) {
            if (in_array($to, ['shipped', 'completed', 'cancelled'], true)) {
                Sender::fire('order_'.$to, Triggers::order($order));
            }
        });

        foreach (['subscription_started', 'subscription_renewal_due', 'subscription_renewed', 'subscription_payment_failed', 'subscription_cancelled', 'subscription_expired'] as $event) {
            Hooks::action('qalam-store.'.$event, fn ($subscription, $order = null) => Sender::fire($event, Triggers::subscription($subscription, $order)));
        }
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => LogEntry::query()->where('created_at', '<', now()->subDays(90))->delete())->daily()->name('qalam-notify:prune');
    }

    public function adminPages(): array
    {
        return [NotifyPage::class];
    }

    public function adminResources(): array
    {
        return [AutomationResource::class, LogResource::class];
    }
}
