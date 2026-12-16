<?php

namespace QalamCrm\Filament\Resources\Deals\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Deals\DealResource;

class EditDeal extends EditRecord
{
    protected static string $resource = DealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('contact')->label(__('qalam-crm::messages.open_contact'))->icon('heroicon-o-user')->color('gray')
                ->visible(fn () => (bool) $this->record->contact_id)
                ->url(fn () => ContactResource::getUrl('view', ['record' => $this->record->contact_id])),
            DeleteAction::make(),
        ];
    }
}
