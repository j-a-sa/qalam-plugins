<?php

namespace QalamStore\Subscriptions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use QalamStore\Mailer;
use QalamStore\Models\Order;
use QalamStore\Models\Subscription;
use QalamStore\Support\Money;
use Throwable;

/**
 * The customer emails of a subscription: renewal due, renewal paid, payment failed or overdue, cancelled and
 * expired. They share the store's hourly cap on customer emails (Mailer); a reminder held back by the cap is
 * sent by a later run instead.
 */
final class Notices
{
    public const KINDS = ['due', 'paid', 'failed', 'overdue', 'cancelled', 'expired'];

    /** True the first time it is called with this key for the subscription, so a reminder is sent once however often the job runs. */
    public static function once(Subscription $subscription, string $key): bool
    {
        return DB::transaction(function () use ($subscription, $key) {
            $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();
            $sent = array_values((array) ($locked?->notices ?? []));

            if (! $locked || in_array($key, $sent, true)) {
                return false;
            }

            $sent[] = $key;
            $locked->forceFill(['notices' => array_slice($sent, -20)])->save();
            $subscription->notices = $locked->notices;

            return true;
        });
    }

    /** Sends the reminder once for this key; when the hourly cap holds it back, a later run tries again. */
    public static function deliver(Subscription $subscription, string $key, string $kind, ?Order $order = null, array $extra = []): void
    {
        if (! self::once($subscription, $key)) {
            return;
        }

        if (! self::send($kind, $subscription->fresh() ?? $subscription, $order?->fresh() ?? $order, $extra)) {
            self::release($subscription, $key);
        }
    }

    private static function release(Subscription $subscription, string $key): void
    {
        DB::transaction(function () use ($subscription, $key) {
            $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();

            if ($locked) {
                $locked->forceFill(['notices' => array_values(array_diff((array) ($locked->notices ?? []), [$key]))])->save();
                $subscription->notices = $locked->notices;
            }
        });
    }

    /** False only when the hourly cap held the email back; an email that cannot go out for another reason is not retried. */
    public static function send(string $kind, Subscription $subscription, ?Order $order = null, array $extra = []): bool
    {
        if (! in_array($kind, self::KINDS, true) || ! filter_var($subscription->email, FILTER_VALIDATE_EMAIL)) {
            return true;
        }

        if (! Mailer::underHourlyLimit()) {
            return false;
        }

        $locale = $subscription->locale ?: app()->getLocale();
        $t = fn (string $key, array $replace = []) => __('qalam-store::subscriptions.'.$key, $replace, $locale);
        $date = $subscription->next_payment_at ? qalam_date($subscription->next_payment_at) : '';
        $replace = [
            'name' => Mailer::plainName((string) $subscription->customer_name),
            'product' => $subscription->name,
            'date' => $date,
            'amount' => $order ? Money::format((int) $order->total, $locale) : Money::format($subscription->price, $locale),
            'number' => $order ? (string) $order->number : $subscription->number(),
        ];
        $body = match ($kind) {
            'cancelled' => $t(! empty($extra['at_period_end']) ? 'mail_cancelled_body_later' : 'mail_cancelled_body', $replace),
            'expired' => $t(($extra['reason'] ?? '') === 'completed' ? 'mail_expired_body_completed' : 'mail_expired_body', $replace),
            default => $t('mail_'.$kind.'_body', $replace),
        };

        $html = view('qalam-store::subscription-mail', [
            'dir' => qalam_dir($locale),
            'title' => $t('mail_'.$kind.'_title', $replace),
            'greeting' => $t('mail_greeting', $replace),
            'body' => $body,
            'button' => $t(in_array($kind, ['due', 'failed', 'overdue'], true) ? 'pay_now' : 'view_subscription'),
            'url' => $subscription->url(),
        ])->render();

        try {
            Mail::html($html, fn ($m) => $m->to([$subscription->email])->subject($t('mail_'.$kind.'_subject', $replace)));
        } catch (Throwable $e) {
            report($e);
        }

        return true;
    }
}
