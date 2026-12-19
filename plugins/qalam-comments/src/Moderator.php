<?php

namespace QalamComments;

use QalamComments\Models\Comment;

class Moderator
{
    public function __construct(private Plugin $plugin) {}

    public function status(string $name, ?string $email, string $body, ?int $userId = null): string
    {
        $text = mb_strtolower($name.' '.$email.' '.$body);

        foreach (preg_split('/\r?\n/', (string) $this->plugin->setting('blocked_words', '')) as $word) {
            $word = mb_strtolower(trim($word));

            if ($word !== '' && str_contains($text, $word)) {
                return Comment::SPAM;
            }
        }

        $links = preg_match_all('~(https?://|www\.)~iu', $body);

        if ($links > max(0, (int) $this->plugin->setting('max_links', 1))) {
            return $links > 5 ? Comment::SPAM : Comment::PENDING;
        }

        return match ((string) $this->plugin->setting('moderation', 'known')) {
            'none' => Comment::APPROVED,
            'known' => $userId !== null
                ? (Comment::query()->approved()->where('user_id', $userId)->exists() ? Comment::APPROVED : Comment::PENDING)
                : ($email && Comment::query()->approved()->where('email', mb_strtolower($email))->where('is_staff', false)->whereNull('user_id')->exists()
                    && ! \App\Models\User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->exists() ? Comment::APPROVED : Comment::PENDING),
            default => Comment::PENDING,
        };
    }
}
