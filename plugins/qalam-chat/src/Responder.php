<?php

namespace QalamChat;

use App\Plugins\PluginManager;
use QalamChat\Models\Conversation;
use Throwable;

final class Responder
{
    public function __construct(private Plugin $plugin) {}

    public function key(): string
    {
        return \App\Core\Ai\Connection::key();
    }

    public function usesAi(): bool
    {
        return (bool) $this->plugin->setting('ai', false) && $this->key() !== '';
    }

    /** $allowAi = false (daily AI budget used up) answers from the FAQ/posts and offers the team. */
    public function answer(Conversation $conversation, string $question, bool $allowAi = true): array
    {
        $locale = $conversation->locale ?: app()->getLocale();
        $faq = Knowledge::faq($question, $locale);
        $posts = Knowledge::posts($question, $locale);
        $sources = array_map(fn ($p) => ['title' => $p['title'], 'url' => $p['url']], array_slice($posts, 0, 3));

        if (! $allowAi) {
            $fallback = $faq !== []
                ? ['body' => $faq[0]['answer'], 'sources' => $sources]
                : ['body' => __('qalam-chat::messages.ai_busy', [], $locale), 'sources' => $sources];

            return $fallback + ['handoff' => true];
        }

        if ($this->usesAi()) {
            try {
                return ['body' => $this->ai($conversation, $question, $faq, $posts, $locale), 'sources' => $sources];
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($faq !== []) {
            return ['body' => $faq[0]['answer'], 'sources' => $sources];
        }

        if ($posts !== []) {
            return ['body' => __('qalam-chat::messages.found_posts', [], $locale), 'sources' => $sources];
        }

        return ['body' => __('qalam-chat::messages.no_answer', [], $locale), 'sources' => [], 'handoff' => true];
    }

    private function ai(Conversation $conversation, string $question, array $faq, array $posts, string $locale): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));
        $title = is_array($title) ? (string) reset($title) : (string) $title;
        $context = [];

        foreach ($faq as $item) {
            $context[] = "FAQ\nQ: ".$item['question']."\nA: ".$item['answer'];
        }

        foreach ($posts as $post) {
            $context[] = 'PAGE: '.$post['title'].' ('.$post['url'].")\n".$post['text'];
        }

        $system = implode("\n\n", array_filter([
            'You are the website assistant for "'.$title.'". Reply in the visitor\'s language ('.($locale === 'ar' ? 'Arabic' : 'the language of the question').'), briefly and helpfully, in plain text without Markdown headings.',
            'Answer only from the CONTEXT below. If the context does not contain the answer, say so politely and suggest leaving contact details so the team can follow up. Never invent prices, dates, phone numbers or policies.',
            trim((string) $this->plugin->setting('instructions', '')),
            'CONTEXT:'."\n".($context !== [] ? implode("\n\n---\n\n", $context) : '(nothing relevant found)'),
        ]));

        $history = $conversation->messages()->latest('id')->limit(8)->get()->reverse()
            ->filter(fn ($m) => in_array($m->role, ['visitor', 'bot', 'staff'], true))
            ->map(fn ($m) => ['role' => $m->role === 'visitor' ? 'user' : 'assistant', 'content' => mb_substr($m->body, 0, 2000)])
            ->values()->all();

        $messages = [];

        foreach ($history as $message) {
            if ($messages !== [] && end($messages)['role'] === $message['role']) {
                $messages[count($messages) - 1]['content'] .= "\n".$message['content'];
            } else {
                $messages[] = $message;
            }
        }

        while ($messages !== [] && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        if ($messages === [] || end($messages)['role'] !== 'user') {
            $messages[] = ['role' => 'user', 'content' => $question];
        }

        return (new Claude($this->key(), trim((string) $this->plugin->setting('model', 'claude-haiku-5-5')) ?: 'claude-haiku-5-5'))->reply($system, $messages);
    }
}
