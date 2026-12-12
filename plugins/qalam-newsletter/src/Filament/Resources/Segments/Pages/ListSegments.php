<?php

namespace QalamNewsletter\Filament\Resources\Segments\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamNewsletter\Filament\Resources\Segments\SegmentResource;

class ListSegments extends ListRecords
{
    protected static string $resource = SegmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
