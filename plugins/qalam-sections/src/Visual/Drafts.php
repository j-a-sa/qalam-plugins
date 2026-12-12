<?php

namespace QalamSections\Visual;

use Illuminate\Support\Facades\Cache;

/**
 * Unsaved visual-editor work kept on the server between requests: the document the preview frame
 * renders, and the undo and redo history. Keys include the user's id, so a draft token is useless
 * to anyone else.
 */
final class Drafts
{
    public const HISTORY = 50;

    private const TTL_HOURS = 12;

    public static function token(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** A new draft token for the user and post; the draft of the previous one is dropped, so reloading the editor does not pile up drafts. */
    public static function start(int $userId, int $postId): string
    {
        $current = self::currentKey($userId, $postId);
        $previous = Cache::get($current);

        if (self::valid($previous)) {
            self::forget($userId, $postId, $previous);
        }

        $token = self::token();
        Cache::put($current, $token, now()->addHours(self::TTL_HOURS));

        return $token;
    }

    public static function valid(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) === 1;
    }

    public static function put(int $userId, int $postId, string $token, array $document): void
    {
        Cache::put(self::key($userId, $postId, $token, 'doc'), $document, now()->addHours(self::TTL_HOURS));
    }

    public static function get(int $userId, int $postId, mixed $token): ?array
    {
        if (! self::valid($token)) {
            return null;
        }

        $document = Cache::get(self::key($userId, $postId, $token, 'doc'));

        return is_array($document) ? $document : null;
    }

    /** @return array{undo: list<array>, redo: list<array>} */
    public static function history(int $userId, int $postId, string $token): array
    {
        $history = Cache::get(self::key($userId, $postId, $token, 'history'));

        return [
            'undo' => array_values((array) ($history['undo'] ?? [])),
            'redo' => array_values((array) ($history['redo'] ?? [])),
        ];
    }

    public static function putHistory(int $userId, int $postId, string $token, array $undo, array $redo): void
    {
        Cache::put(self::key($userId, $postId, $token, 'history'), [
            'undo' => array_slice(array_values($undo), -self::HISTORY),
            'redo' => array_slice(array_values($redo), -self::HISTORY),
        ], now()->addHours(self::TTL_HOURS));
    }

    public static function forget(int $userId, int $postId, string $token): void
    {
        Cache::forget(self::key($userId, $postId, $token, 'doc'));
        Cache::forget(self::key($userId, $postId, $token, 'history'));
    }

    private static function currentKey(int $userId, int $postId): string
    {
        return 'qalam-sections.visual.current.'.hash('sha256', $userId.'|'.$postId);
    }

    private static function key(int $userId, int $postId, string $token, string $part): string
    {
        return 'qalam-sections.visual.'.hash('sha256', $userId.'|'.$postId.'|'.$token).'.'.$part;
    }
}
