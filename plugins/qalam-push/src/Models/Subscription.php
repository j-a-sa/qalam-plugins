<?php

namespace QalamPush\Models;

use Illuminate\Database\Eloquent\Model;
use QalamPush\Vapid;

class Subscription extends Model
{
    public const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];

    public const HOST_SUFFIXES = ['.push.apple.com', '.notify.windows.com', '.push.services.mozilla.com'];

    protected $table = 'qalam_push_subscriptions';

    protected $guarded = ['id'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return ['failures' => 'integer'];
    }

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public static function validEndpoint(string $endpoint): bool
    {
        if (strlen($endpoint) > 1000 || ! filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        return in_array($host, self::HOSTS, true) || collect(self::HOST_SUFFIXES)->contains(fn (string $suffix) => str_ends_with($host, $suffix));
    }

    public static function validKeys(string $p256dh, string $auth): bool
    {
        $point = Vapid::unb64($p256dh);

        return preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $p256dh.$auth) === 1 && strlen($point) === 65 && $point[0] === "\x04" && strlen(Vapid::unb64($auth)) === 16;
    }
}
