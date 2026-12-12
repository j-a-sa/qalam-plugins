<?php

namespace QalamTestimonials\Filament\Resources\Testimonials\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamTestimonials\Filament\Resources\Testimonials\TestimonialResource;

class ListTestimonials extends ListRecords
{
    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
