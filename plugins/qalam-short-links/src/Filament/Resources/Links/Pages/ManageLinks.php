<?php

namespace QalamShortLinks\Filament\Resources\Links\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use QalamShortLinks\Filament\Resources\Links\LinkResource;

class ManageLinks extends ManageRecords
{
    protected static string $resource = LinkResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()])];
    }

    public function getSubheading(): ?string
    {
        return LinkResource::t('intro');
    }
}
