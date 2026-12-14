<?php

namespace QalamPolls\Filament\Resources\Polls\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use QalamPolls\Exporter;
use QalamPolls\Filament\Resources\Polls\PollResource;
use QalamPolls\Models\Poll;

class PollResults extends Page
{
    use InteractsWithRecord;

    protected static string $resource = PollResource::class;

    protected string $view = 'qalam-polls::results';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return (string) $this->record->title;
    }

    public function tally(): array
    {
        return $this->poll()->tally();
    }

    /** The latest written answers per text question. */
    public function texts(): array
    {
        $texts = [];
        $ids = collect((array) $this->poll()->questions)->where('type', 'text')->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        foreach ($this->poll()->responses()->latest('id')->limit(300)->get(['answers', 'created_at']) as $response) {
            foreach ($ids as $id) {
                $value = $response->answers[$id] ?? null;

                if (is_string($value) && count($texts[$id] ?? []) < 50) {
                    $texts[$id][] = ['text' => $value, 'at' => qalam_admin_date($response->created_at)];
                }
            }
        }

        return $texts;
    }

    public function quizAverage(): ?float
    {
        $poll = $this->poll();

        return $poll->kind === 'quiz' && $poll->responses_count > 0 ? round((float) $poll->responses()->avg('score'), 1) : null;
    }

    public function poll(): Poll
    {
        /** @var Poll */
        return $this->record;
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-polls::messages.'.$key);

        return [
            Action::make('export')->label($t('export'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => Exporter::download($this->poll())),
            Action::make('reset')->label($t('reset'))->icon('heroicon-o-trash')->color('danger')
                ->requiresConfirmation()->modalDescription($t('reset_confirm'))
                ->action(function () use ($t) {
                    $poll = $this->poll();
                    $poll->responses()->delete();
                    $poll->forceFill(['responses_count' => 0])->save();
                    Notification::make()->title($t('reset_done'))->success()->send();
                }),
            Action::make('edit')->label($t('edit'))->icon('heroicon-o-pencil-square')
                ->url(fn () => PollResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
