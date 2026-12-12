<?php

namespace QalamMemberships\Notifications;

use App\Support\Locales;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyEmail extends Notification
{
    public const HOURS = 48;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function url(object $notifiable): string
    {
        $parameters = ['member' => $notifiable->getKey(), 'hash' => sha1((string) $notifiable->email)];
        $locale = (string) $notifiable->locale;

        if (in_array($locale, Locales::prefixed(), true)) {
            return URL::temporarySignedRoute('qalam-memberships.localized.verify', now()->addHours(self::HOURS), ['locale' => $locale] + $parameters);
        }

        return URL::temporarySignedRoute('qalam-memberships.verify', now()->addHours(self::HOURS), $parameters);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable->locale ?: app()->getLocale();

        return (new MailMessage)
            ->subject(__('qalam-memberships::messages.verify_subject', [], $locale))
            ->line(__('qalam-memberships::messages.verify_line', [], $locale))
            ->action(__('qalam-memberships::messages.verify_button', [], $locale), self::url($notifiable))
            ->line(__('qalam-memberships::messages.verify_ignore', [], $locale));
    }
}
