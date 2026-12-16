<?php

namespace QalamShortLinks;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use QalamSeo\Models\Redirect;
use QalamShortLinks\Models\Link;
use QalamShortLinks\Support\QrCode;

final class ShortLinks
{
    public const PREFIX = '/go';

    public const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public const CODE_RULE = '/^[a-z0-9][a-z0-9\-]{0,38}[a-z0-9]$|^[a-z0-9]$/';

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can('pages.manage');
    }

    public static function cleanCode(string $code): string
    {
        $code = mb_strtolower(trim($code, " /\t\n"));
        $code = (string) preg_replace('/[^a-z0-9\-]+/', '-', $code);

        return trim(mb_substr($code, 0, 40), '-');
    }

    public static function newCode(int $length = 6): string
    {
        do {
            $code = '';

            for ($i = 0; $i < $length; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (! self::available($code));

        return $code;
    }

    public static function available(string $code, ?int $ignore = null): bool
    {
        $code = self::cleanCode($code);

        if ($code === '' || Link::query()->where('code', $code)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            return false;
        }

        $own = $ignore ? Link::query()->whereKey($ignore)->value('redirect_id') : null;

        return ! Redirect::query()->where('is_regex', false)->where('from_path', self::PREFIX.'/'.$code)->when($own, fn ($q) => $q->whereKeyNot($own))->exists();
    }

    public static function validTarget(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || mb_strlen($url) > 2000) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\') && ! str_starts_with(Redirect::normalize($url), self::PREFIX.'/');
        }

        $ascii = (string) preg_replace_callback('/[^\x21-\x7e]/u', fn ($m) => rawurlencode($m[0]), $url);

        return (bool) filter_var($ascii, FILTER_VALIDATE_URL) && in_array(mb_strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    public static function sync(Link $link): void
    {
        if (! self::validTarget((string) $link->target_url)) {
            throw ValidationException::withMessages(['target_url' => __('qalam-short-links::messages.bad_target')]);
        }

        $redirect = $link->redirect_id ? Redirect::query()->find($link->redirect_id) : null;
        $redirect ??= new Redirect(['hits' => 0]);
        $redirect->fill([
            'from_path' => $link->path(),
            'to_url' => $link->target_url,
            'status' => 302,
            'is_active' => $link->isLive(),
            'is_regex' => false,
        ]);

        if ($redirect->isDirty() || ! $redirect->exists) {
            $redirect->save();
        }

        if ((int) $link->redirect_id !== (int) $redirect->id) {
            Link::withoutEvents(fn () => $link->forceFill(['redirect_id' => $redirect->id])->saveQuietly());
        }
    }

    public static function expire(): int
    {
        $count = 0;

        Link::query()->whereNotNull('expires_at')->where('expires_at', '<=', now())->whereNotNull('redirect_id')->each(function (Link $link) use (&$count) {
            $redirect = Redirect::query()->find($link->redirect_id);

            if ($redirect && $redirect->is_active) {
                $redirect->update(['is_active' => false]);
                $count++;
            }
        });

        return $count;
    }

    public static function svg(Link $link, int $scale = 8): string
    {
        return QrCode::svg($link->shortUrl(), $scale, 4, '#000');
    }

    public static function png(Link $link, int $scale = 12): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $matrix = QrCode::matrix($link->shortUrl());
        $quiet = 4;
        $size = (count($matrix) + $quiet * 2) * $scale;
        $image = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);

        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    imagefilledrectangle($image, ($x + $quiet) * $scale, ($y + $quiet) * $scale, ($x + $quiet + 1) * $scale - 1, ($y + $quiet + 1) * $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    public static function filename(Link $link, string $extension): string
    {
        return 'qr-'.Str::slug($link->code).'.'.$extension;
    }
}
