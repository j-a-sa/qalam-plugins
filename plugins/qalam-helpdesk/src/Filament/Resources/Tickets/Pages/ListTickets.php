<?php

namespace QalamHelpdesk\Filament\Resources\Tickets\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use QalamHelpdesk\Filament\Resources\Tickets\TicketResource;

class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')->label(__('qalam-helpdesk::messages.open_page'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => \App\Support\Locales::url('/support'), shouldOpenInNewTab: true),
        ];
    }
}
