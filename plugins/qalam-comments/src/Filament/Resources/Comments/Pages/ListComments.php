<?php

namespace QalamComments\Filament\Resources\Comments\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use QalamComments\Filament\Resources\Comments\CommentResource;
use QalamComments\Models\Comment;

class ListComments extends ListRecords
{
    protected static string $resource = CommentResource::class;

    public function getTabs(): array
    {
        $tabs = [];

        foreach (Comment::statuses() as $status => $label) {
            $tabs[$status] = Tab::make($label)
                ->badge(Comment::query()->where('status', $status)->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return Comment::query()->where('status', Comment::PENDING)->exists() ? Comment::PENDING : Comment::APPROVED;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('emptySpam')
                ->label(__('qalam-comments::messages.empty_spam'))
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => Comment::query()->where('status', Comment::SPAM)->exists())
                ->action(function () {
                    Comment::query()->where('status', Comment::SPAM)->get()->each->delete();
                    Notification::make()->title(__('qalam-comments::messages.emptied'))->success()->send();
                }),
        ];
    }
}
