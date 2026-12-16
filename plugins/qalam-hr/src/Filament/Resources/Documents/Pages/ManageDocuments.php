<?php

namespace QalamHr\Filament\Resources\Documents\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use QalamHr\Filament\Resources\Documents\DocumentResource;

class ManageDocuments extends ManageRecords
{
    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(DocumentResource::t('add_document'))];
    }

    public function getSubheading(): ?string
    {
        return DocumentResource::t('documents_intro');
    }
}
