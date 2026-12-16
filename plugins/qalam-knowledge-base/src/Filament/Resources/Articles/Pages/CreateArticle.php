<?php

namespace QalamKnowledgeBase\Filament\Resources\Articles\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamKnowledgeBase\Filament\Resources\Articles\ArticleResource;

class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;

    protected function getRedirectUrl(): string
    {
        return ArticleResource::getUrl('edit', ['record' => $this->record]);
    }
}
