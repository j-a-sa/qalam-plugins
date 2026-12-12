<?php

namespace QalamNotify;

use Illuminate\Support\Facades\Cache;
use QalamNotify\Channels\Email;
use QalamNotify\Channels\Result;
use QalamNotify\Channels\Sms;
use QalamNotify\Channels\WhatsApp;
use QalamNotify\Models\Automation;
use QalamNotify\Models\LogEntry;
use Throwable;

final class Sender
{
    public static function fire(string $trigger, array $context): void
    {
        try {
            $automations = Automation::query()->where('trigger', $trigger)->where('is_active', true)->get();
        } catch (Throwable $e) {
            report($e);

            return;
        }

        foreach ($automations as $automation) {
            if ($trigger === 'form_submitted' && filled($automation->form_slug) && $automation->form_slug !== ($context['form'] ?? null)) {
                continue;
            }

            \Illuminate\Support\defer(fn () => self::run($automation, $context));
        }
    }

    /** Variables a customer-facing message may contain; everything else the visitor typed is dropped. */
    public const CUSTOMER_SAFE = ['name', 'title', 'when', 'status', 'url', 'plan', 'form', 'email', 'phone', 'site', 'number', 'total', 'tracking', 'tracking_url'];

    /**
     * For messages to the "customer", the recipient address and most values come from whoever
     * filled the form, so free text ({fields}, custom form fields, notes) is never substituted
     * and the name is shortened and stripped of links. Otherwise anyone could make the site
     * send their own text to any number.
     */
    public static function customerVars(array $vars): array
    {
        $safe = [];

        foreach ($vars as $key => $value) {
            $value = is_scalar($value) ? (string) $value : '';

            $safe[$key] = match ($key) {
                'name' => self::plainText($value, 30),
                'title', 'form' => self::plainText($value, 100),
                'plan', 'when' => self::plainText($value, 60),
                'status' => self::plainText($value, 40),
                // Entered by staff on the order, not by the visitor: a carrier name and number, and an https link.
                'tracking' => self::plainText($value, 80),
                'tracking_url' => str_starts_with(strtolower($value), 'https://') && filter_var($value, FILTER_VALIDATE_URL) ? mb_substr($value, 0, 500) : '',
                'number' => preg_match('/^[A-Z]{1,4}-\d{4}-\d{1,10}$/', $value) ? $value : '',
                'total' => preg_match('/^[\p{L}\p{Sc}.\s]{0,6}[\d٠-٩][\d٠-٩,٬.٫]{0,15}[\p{L}\p{Sc}.\s]{0,6}$/u', $value) ? trim($value) : '',
                'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? mb_substr(strtolower($value), 0, 160) : '',
                'phone' => (string) Config::phone($value),
                'url' => self::siteUrl($value),
                default => '',
            };
        }

        // {site} is always the real site title, filled in by render().
        unset($safe['site']);

        return $safe;
    }

    /** One line of text without tags or anything that looks like a link, capped in length. */
    public static function plainText(string $value, int $max): string
    {
        $value = strip_tags($value);
        $value = preg_replace('~(https?://|www\.)\S*|\S+\.[a-z]{2,}(/\S*)?~iu', '', $value) ?? '';
        $value = trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $value) ?? '');

        return mb_substr($value, 0, $max);
    }

    /** An http(s) URL on this site's own host, or ''. */
    public static function siteUrl(string $value): string
    {
        $value = trim($value);
        $parts = parse_url($value);
        $site = parse_url(url('/'), PHP_URL_HOST);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || ! is_string($site) || strcasecmp((string) ($parts['host'] ?? ''), $site) !== 0
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/\s/u', $value)) {
            return '';
        }

        return mb_substr($value, 0, 500);
    }

    public static function run(Automation $automation, array $context): int
    {
        $sent = 0;
        $customer = $automation->recipient === 'customer';
        $vars = $customer ? self::customerVars($context['vars'] ?? []) : ($context['vars'] ?? []);
        $limit = max(0, (int) Config::get()['customer_daily_limit']);

        foreach (self::recipients($automation, $context) as $to) {
            $capped = $customer && $limit > 0;

            $siteLimit = max(0, (int) (Config::get()['customer_site_daily_limit'] ?? 100));

            if ($customer && $siteLimit > 0 && ! self::reserve('__site__', $siteLimit)) {
                $result = Result::fail(__('qalam-notify::messages.daily_limit_reached'));
            } elseif ($capped && ! self::reserve($to, $limit)) {
                $result = Result::fail(__('qalam-notify::messages.daily_limit_reached'));
            } else {
                $result = self::deliver($automation, $to, $vars);

                if ($capped && ! $result->ok) {
                    self::release($to);
                }
            }

            try {
                LogEntry::query()->create([
                    'automation_id' => $automation->id,
                    'channel' => $automation->channel,
                    'to' => mb_substr($to, 0, 160),
                    'body' => mb_substr(self::body($automation, $vars), 0, 2000),
                    'ok' => $result->ok,
                    'error' => $result->error,
                    'created_at' => now(),
                ]);
            } catch (Throwable $e) {
                report($e);
            }

            $sent += $result->ok ? 1 : 0;
        }

        if ($sent > 0) {
            Automation::query()->whereKey($automation->id)->increment('sent', $sent);
        }

        return $sent;
    }

    private static function capKey(string $to): string
    {
        return 'qalam-notify:daily:'.sha1(mb_substr($to, 0, 160)).':'.now()->format('Ymd');
    }

    /**
     * Atomically reserves one of today's customer messages for $to before sending, so
     * parallel submissions cannot all pass the check at once. The counter starts from
     * the messages already logged in the last 24 hours.
     */
    public static function reserve(string $to, int $limit): bool
    {
        try {
            $key = self::capKey($to);
            Cache::add($key, self::sentToday($to), now()->addDay());
            $count = Cache::increment($key);
        } catch (Throwable $e) {
            report($e);

            return self::sentToday($to) < $limit;
        }

        if ($count === false || (int) $count > $limit) {
            return false;
        }

        return true;
    }

    /** Gives back a reservation whose message could not be delivered. */
    public static function release(string $to): void
    {
        try {
            Cache::decrement(self::capKey($to));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Successful messages sent to this number/email in the last 24 hours. */
    public static function sentToday(string $to): int
    {
        try {
            return LogEntry::query()->where('to', mb_substr($to, 0, 160))->where('ok', true)->where('created_at', '>=', now()->subDay())->count();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    public static function recipients(Automation $automation, array $context): array
    {
        $config = Config::get();
        $email = $automation->channel === 'email';

        $list = match ($automation->recipient) {
            'customer' => [$email ? ($context['email'] ?? null) : ($context['phone'] ?? null)],
            'admin' => $email ? Config::list($config['admin_emails']) : Config::list($config['admin_phones']),
            default => Config::list((string) $automation->custom_to),
        };

        $list = array_map(fn ($v) => $email ? (filter_var($v, FILTER_VALIDATE_EMAIL) ? strtolower((string) $v) : null) : Config::phone($v), $list);

        return array_values(array_unique(array_filter($list)));
    }

    public static function render(?string $text, array $vars): string
    {
        $site = qalam_setting('general.site_title', config('app.name'));
        $vars += ['site' => is_array($site) ? (string) reset($site) : (string) $site];

        return trim(preg_replace_callback('/\{([a-z0-9_\-]+)\}/i', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], (string) $text));
    }

    public static function body(Automation $automation, array $vars): string
    {
        if ($automation->channel === 'whatsapp' && filled($automation->template)) {
            return $automation->template.' ('.implode(' | ', self::params($automation, $vars)).')';
        }

        return self::render($automation->message, $vars);
    }

    public static function params(Automation $automation, array $vars): array
    {
        return array_map(fn ($p) => self::render($p, $vars), Config::list(str_replace(' ', '', (string) $automation->template_params)));
    }

    public static function deliver(Automation $automation, string $to, array $vars): Result
    {
        return match ($automation->channel) {
            'sms' => Sms::send($to, self::render($automation->message, $vars)),
            'whatsapp' => WhatsApp::send($to, $automation->template, $automation->template_language, self::params($automation, $vars), self::render($automation->message, $vars)),
            'email' => Email::send($to, self::render($automation->subject ?: '{site}', $vars), self::render($automation->message, $vars)),
            default => Result::fail('unknown channel'),
        };
    }
}
