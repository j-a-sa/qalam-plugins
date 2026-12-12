<?php

namespace QalamStore\Subscriptions;

use App\Core\Documents\Text;
use Illuminate\Support\Facades\DB;

/**
 * One free trial per product for each email address and each phone number. Both are normalised (case, plus
 * tags, Gmail dots, phone prefixes and digits) and kept only as keyed hashes. A trial whose order was
 * cancelled unpaid does not count, so a customer whose first payment failed can order again.
 */
final class Trials
{
    public static function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $at = strrpos($email, '@');
        $local = explode('+', substr($email, 0, $at), 2)[0];
        $domain = substr($email, $at + 1);

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local !== '' ? $local.'@'.$domain : null;
    }

    /** The last nine digits: 0551234567, +966551234567 and ٠٥٥١٢٣٤٥٦٧ are one number. */
    public static function phone(?string $phone): ?string
    {
        $digits = Text::digits($phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    public static function used(int $productId, ?string $email, ?string $phone): bool
    {
        $hashes = self::hashes($email, $phone);

        return $hashes !== [] && DB::table('qalam_store_trials as t')
            ->join('qalam_store_orders as o', 'o.id', '=', 't.order_id')
            ->where('t.product_id', $productId)->where('o.status', '!=', 'cancelled')
            ->where(function ($q) use ($hashes) {
                foreach ($hashes as $kind => $hash) {
                    $q->orWhere(fn ($w) => $w->where('t.kind', $kind)->where('t.hash', $hash));
                }
            })
            ->exists();
    }

    public static function claim(int $productId, int $orderId, ?string $email, ?string $phone): void
    {
        $now = now();
        $rows = [];

        foreach (self::hashes($email, $phone) as $kind => $hash) {
            $rows[] = ['product_id' => $productId, 'order_id' => $orderId, 'kind' => $kind, 'hash' => $hash, 'created_at' => $now, 'updated_at' => $now];
        }

        if ($rows !== []) {
            DB::table('qalam_store_trials')->insert($rows);
        }
    }

    private static function hashes(?string $email, ?string $phone): array
    {
        $key = (string) config('app.key');

        return array_map(fn (string $value) => hash_hmac('sha256', $value, $key), array_filter(['email' => self::email($email), 'phone' => self::phone($phone)]));
    }
}
