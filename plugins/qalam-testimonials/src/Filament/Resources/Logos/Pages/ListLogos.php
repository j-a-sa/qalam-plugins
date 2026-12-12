<?php

namespace QalamTestimonials\Filament\Resources\Logos\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamTestimonials\Filament\Resources\Logos\LogoResource;

class ListLogos extends ListRecords
{
    protected static string $resource = LogoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
