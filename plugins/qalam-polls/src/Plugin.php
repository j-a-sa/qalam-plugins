<?php

namespace QalamPolls;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamPolls\Blocks\PollBlock;
use QalamPolls\Filament\Resources\Polls\PollResource;
use QalamPolls\Models\Poll;

class Plugin extends BasePlugin
{
    public const PLACEHOLDER = '~<div[^>]*data-qalam-poll="([^"]+)"[^>]*></div>~u';

    public function register(): void
    {
        Hooks::filter('content.blocks', fn (string $html) => $this->expand($html), 25);
    }

    public function adminResources(): array
    {
        return [PollResource::class];
    }

    public function editorBlocks(): array
    {
        return [PollBlock::class];
    }

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-poll=')) {
            return $html;
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) {
            $poll = Poll::query()->where('slug', html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))->where('is_active', true)->first();

            return $poll ? self::render($poll) : '';
        }, $html);
    }

    public static function render(Poll $poll): string
    {
        return view('qalam-polls::poll', [
            'poll' => $poll,
            'open' => $poll->isOpen(),
            'questions' => (array) $poll->questions,
            'resultsNow' => $poll->results === 'always' || ($poll->results !== 'never' && ! $poll->isOpen()),
            'resultsAfter' => $poll->showsResults(true),
            'action' => route('qalam-polls.answer', $poll->slug),
            'resultsUrl' => route('qalam-polls.results', $poll->slug),
            'token' => \App\Core\Security\AntiBot::token(),
            'locale' => app()->getLocale(),
            'dir' => qalam_dir(),
        ])->render();
    }
}
