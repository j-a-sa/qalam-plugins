<?php

namespace QalamSections\Faq\Resources\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamSections\Faq\Resources\FaqResource;

class CreateFaq extends CreateRecord
{
    protected static string $resource = FaqResource::class;
}
