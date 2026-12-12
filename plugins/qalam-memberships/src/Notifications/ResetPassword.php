<?php

namespace QalamMemberships\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use QalamMemberships\Plugin;

class ResetPassword extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable->locale ?: app()->getLocale();
        $url = Plugin::url('/reset/'.$this->token.'?email='.rawurlencode($notifiable->email), $locale);

        return (new MailMessage)
            ->subject(__('qalam-memberships::messages.reset_subject', [], $locale))
            ->line(__('qalam-memberships::messages.reset_line', [], $locale))
            ->action(__('qalam-memberships::messages.reset_button', [], $locale), $url)
            ->line(__('qalam-memberships::messages.reset_ignore', [], $locale));
    }
}
