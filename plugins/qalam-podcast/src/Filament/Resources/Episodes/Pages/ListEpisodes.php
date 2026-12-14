<?php

namespace QalamPodcast\Filament\Resources\Episodes\Pages;

use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamPodcast\Filament\Resources\Episodes\EpisodeResource;

class ListEpisodes extends ListRecords
{
    protected static string $resource = EpisodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('feed')->label(__('qalam-podcast::messages.feed_link'))->icon('heroicon-o-rss')->color('gray')
                ->modalHeading(__('qalam-podcast::messages.feed_link'))->modalDescription(__('qalam-podcast::messages.feed_help'))
                ->modalContent(fn () => new \Illuminate\Support\HtmlString('<input readonly dir="ltr" value="'.e(route('qalam-podcast.feed')).'" style="width:100%;padding:.5rem;border:1px solid #d1d5db;border-radius:.5rem">'))
                ->modalSubmitAction(false)->modalCancelActionLabel(__('qalam-podcast::messages.close')),
            Action::make('page')->label(__('qalam-podcast::messages.open_page'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => Locales::url('/podcast'), shouldOpenInNewTab: true),
            CreateAction::make(),
        ];
    }
}
