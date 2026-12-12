<?php

namespace QalamNotify;

use App\Models\Post;
use App\Themes\ViewData;

final class Triggers
{
    public const ALL = [
        'form_submitted' => ['form', 'fields', 'name', 'email', 'phone'],
        'booking_created' => ['name', 'title', 'when', 'phone', 'email', 'status', 'url'],
        'booking_confirmed' => ['name', 'title', 'when', 'phone', 'email', 'status', 'url'],
        'booking_cancelled' => ['name', 'title', 'when', 'phone', 'email', 'status', 'url'],
        'booking_reminder' => ['name', 'title', 'when', 'phone', 'email', 'status', 'url'],
        'member_joined' => ['name', 'email', 'phone', 'plan'],
        'member_activated' => ['name', 'email', 'phone', 'plan'],
        'post_published' => ['title', 'url', 'excerpt'],
        'order_placed' => ['number', 'name', 'total', 'status', 'phone', 'email', 'url'],
        'order_paid' => ['number', 'name', 'total', 'status', 'phone', 'email', 'url'],
        'order_shipped' => ['number', 'name', 'total', 'status', 'phone', 'email', 'url', 'tracking', 'tracking_url'],
        'order_completed' => ['number', 'name', 'total', 'status', 'phone', 'email', 'url'],
        'order_cancelled' => ['number', 'name', 'total', 'status', 'phone', 'email', 'url'],
        'subscription_started' => ['name', 'title', 'total', 'when', 'status', 'phone', 'email', 'url', 'number'],
        'subscription_renewal_due' => ['name', 'title', 'total', 'when', 'status', 'phone', 'email', 'url', 'number'],
        'subscription_renewed' => ['name', 'title', 'total', 'when', 'status', 'phone', 'email', 'url', 'number'],
        'subscription_payment_failed' => ['name', 'title', 'total', 'when', 'status', 'phone', 'email', 'url', 'number'],
        'subscription_cancelled' => ['name', 'title', 'total', 'when', 'status', 'phone', 'email', 'url'],
        'subscription_expired' => ['name', 'title', 'total', 'when', 'status', 'phone', 'email', 'url'],
    ];

    public const CUSTOMERLESS = ['post_published'];

    public static function options(): array
    {
        return collect(array_keys(self::ALL))->mapWithKeys(fn ($k) => [$k => __('qalam-notify::messages.triggers.'.$k)])->all();
    }

    public static function placeholders(string $trigger): string
    {
        return collect(self::ALL[$trigger] ?? [])->map(fn ($p) => '{'.$p.'}')->push('{site}')->implode(' ');
    }

    public static function form(object $form, array $data): array
    {
        $types = collect((array) $form->fields)->mapWithKeys(fn ($f) => [$f['name'] => $f['type'] ?? 'text'])->all();
        $vars = [];
        $lines = [];
        $phone = $email = $name = null;

        foreach ($data as $key => $field) {
            $value = $field['value'] ?? null;
            $value = is_bool($value) ? __('qalam-notify::messages.'.($value ? 'yes' : 'no')) : (is_array($value) ? implode('، ', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : ''));
            $vars[$key] = $value;
            $lines[] = ($field['label'] ?? $key).': '.$value;
            $type = $types[$key] ?? 'text';
            $lower = mb_strtolower((string) $key);

            if ($email === null && ($type === 'email' || filter_var($value, FILTER_VALIDATE_EMAIL))) {
                $email = filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
            }

            if ($phone === null && ($type === 'tel' || preg_match('/phone|mobile|tel|whatsapp|jawal|جوال|هاتف|واتس/u', $lower))) {
                $phone = Config::phone($value);
            }

            if ($name === null && preg_match('/name|اسم/u', $lower) && $type !== 'email') {
                $name = $value;
            }
        }

        // The normalized values win over raw fields that happen to share their key (a field
        // called "phone" or "form" must not replace the checked value).
        $vars = array_merge($vars, ['form' => (string) $form->name, 'fields' => implode("\n", $lines), 'name' => (string) $name, 'email' => (string) $email, 'phone' => (string) $phone]);

        return ['vars' => $vars, 'phone' => $phone, 'email' => $email, 'locale' => null, 'form' => (string) $form->slug];
    }

    public static function booking(object $booking): array
    {
        return [
            'vars' => [
                'name' => (string) $booking->name,
                'title' => (string) $booking->title,
                'when' => method_exists($booking, 'whenText') ? $booking->whenText($booking->locale) : (string) $booking->starts_at,
                'phone' => (string) $booking->phone,
                'email' => (string) $booking->email,
                'status' => (string) __('qalam-bookings::messages.status_'.$booking->status, [], $booking->locale),
                'url' => method_exists($booking, 'url') ? $booking->url() : '',
            ],
            'phone' => Config::phone($booking->phone),
            'email' => filter_var($booking->email, FILTER_VALIDATE_EMAIL) ? $booking->email : null,
            'locale' => $booking->locale,
        ];
    }

    public static function member(object $member): array
    {
        return [
            'vars' => [
                'name' => (string) $member->name,
                'email' => (string) $member->email,
                'phone' => (string) $member->phone,
                'plan' => (string) ($member->plan?->name ?? ''),
            ],
            'phone' => Config::phone($member->phone),
            'email' => filter_var($member->email, FILTER_VALIDATE_EMAIL) ? $member->email : null,
            'locale' => $member->locale,
        ];
    }

    public static function order(object $order): array
    {
        $labels = method_exists($order, 'statusLabels') ? $order::statusLabels() : [];
        $money = '\\QalamStore\\Support\\Money';

        return [
            'vars' => [
                'number' => (string) $order->number,
                'name' => (string) $order->customer_name,
                'total' => class_exists($money) ? $money::format((int) $order->total, $order->locale) : number_format(((int) $order->total) / 100, 2),
                'status' => (string) ($labels[$order->status] ?? $order->status),
                'phone' => (string) $order->phone,
                'email' => (string) $order->email,
                'url' => method_exists($order, 'url') ? $order->url() : '',
                'tracking' => method_exists($order, 'trackingText') ? $order->trackingText() : '',
                'tracking_url' => method_exists($order, 'trackingUrl') ? (string) $order->trackingUrl() : '',
            ],
            'phone' => Config::phone($order->phone),
            'email' => filter_var($order->email, FILTER_VALIDATE_EMAIL) ? $order->email : null,
            'locale' => $order->locale,
        ];
    }

    /**
     * A store subscription: {title} is the product, {when} the next payment date, {url} the subscription's own
     * page, and {number} and {total} the renewal order's when there is one (else the subscription price).
     */
    public static function subscription(object $subscription, ?object $order = null): array
    {
        $subscription = method_exists($subscription, 'fresh') ? ($subscription->fresh() ?? $subscription) : $subscription;
        $locale = $subscription->locale;
        $labels = method_exists($subscription, 'statusLabels') ? $subscription::statusLabels($locale) : [];
        $money = '\\QalamStore\\Support\\Money';
        $amount = (int) ($order->total ?? $subscription->price);

        return [
            'vars' => [
                'name' => (string) $subscription->customer_name,
                'title' => (string) $subscription->name,
                'total' => class_exists($money) ? $money::format($amount, $locale) : number_format($amount / 100, 2),
                'when' => $subscription->next_payment_at && function_exists('qalam_date') ? (string) qalam_date($subscription->next_payment_at) : '',
                'status' => (string) ($labels[$subscription->status] ?? $subscription->status),
                'phone' => (string) $subscription->phone,
                'email' => (string) $subscription->email,
                'url' => method_exists($subscription, 'url') ? $subscription->url() : '',
                'number' => (string) ($order->number ?? ''),
            ],
            'phone' => Config::phone($subscription->phone),
            'email' => filter_var($subscription->email, FILTER_VALIDATE_EMAIL) ? $subscription->email : null,
            'locale' => $locale,
        ];
    }

    public static function post(Post $post): array
    {
        return [
            'vars' => [
                'title' => (string) $post->title,
                'url' => ViewData::postUrl($post),
                'excerpt' => (string) ($post->excerpt ?? ''),
            ],
            'phone' => null,
            'email' => null,
            'locale' => $post->locale,
        ];
    }
}
