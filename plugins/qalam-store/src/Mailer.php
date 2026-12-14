<?php

namespace QalamStore;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use QalamStore\Models\Order;
use QalamStore\Payments\Gateways;
use QalamStore\Support\Money;
use Throwable;

final class Mailer
{
    public function __construct(private Plugin $plugin) {}

    public function placed(Order $order): void
    {
        $gateway = Gateways::find($this->plugin, $order->payment_method);
        $data = [
            'order' => $order,
            'items' => $order->items->map(fn ($i) => ['name' => $i->name, 'quantity' => $i->quantity, 'total' => Money::format($i->total, $order->locale)])->all(),
            'total' => Money::format($order->total, $order->locale),
            'discount' => (int) $order->discount > 0 ? '− '.Money::format((int) $order->discount, $order->locale) : null,
            'tenders' => array_map(fn (array $row) => ['label' => (string) ($row['label'] ?? ''), 'amount' => '− '.Money::format((int) ($row['amount'] ?? 0), $order->locale)], $order->adjustmentRows('tender')),
            'amount_due' => (int) $order->prepaid > 0 ? Money::format($order->due(), $order->locale) : null,
            'method' => $gateway?->label() ?? __($order->payment_method === 'balance' ? 'qalam-store::messages.method_balance' : 'qalam-store::messages.method_other'),
            'instructions' => $gateway?->instructions($order) ?? '',
            'url' => $order->url(),
            'dir' => qalam_dir($order->locale),
        ];

        if ($order->email && self::underHourlyLimit()) {
            $this->send([$order->email], __('qalam-store::messages.mail_customer_subject', ['number' => $order->number], $order->locale), view('qalam-store::mail', $data + ['admin' => false])->render());
        }

        $custom = trim((string) $this->plugin->setting('notify_email'));
        $admins = filter_var($custom, FILTER_VALIDATE_EMAIL)
            ? [$custom]
            : User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();

        if ($admins !== []) {
            $this->send($admins, __('qalam-store::messages.mail_admin_subject', ['number' => $order->number, 'total' => $data['total']]), view('qalam-store::mail', $data + ['admin' => true])->render());
        }
    }

    /** The customer's name as one short line without anything that looks like a link, for the order email. */
    public static function plainName(string $name): string
    {
        $name = preg_replace('~(https?://|www\.)\S*|\S+\.[a-z]{2,}(/\S*)?~iu', '', strip_tags($name)) ?? '';

        return mb_substr(trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $name) ?? ''), 0, 30);
    }

    /**
     * The email address at checkout is not verified, so customer emails are capped per hour for the whole
     * site: the store cannot be used to send many order emails to addresses of someone else's choosing.
     */
    public static function underHourlyLimit(): bool
    {
        $key = 'qalam-store:customer-mails:'.now()->format('YmdH');
        \Illuminate\Support\Facades\Cache::add($key, 0, now()->addHours(2));

        return (int) \Illuminate\Support\Facades\Cache::increment($key) <= self::HOURLY_LIMIT;
    }

    public const HOURLY_LIMIT = 60;

    private function send(array $to, string $subject, string $html): void
    {
        try {
            Mail::html($html, fn ($m) => $m->to($to)->subject($subject));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
