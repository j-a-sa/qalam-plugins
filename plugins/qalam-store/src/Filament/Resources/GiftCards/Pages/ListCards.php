<?php

namespace QalamStore\Filament\Resources\GiftCards\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamStore\Filament\Resources\GiftCards\CardResource;

class ListCards extends ListRecords
{
    protected static string $resource = CardResource::class;

    public function getSubheading(): ?string
    {
        return __('qalam-store::giftcards.list_help');
    }

    protected function getHeaderActions(): array
    {
        return [CardResource::issueAction()];
    }
}
