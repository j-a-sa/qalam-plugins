<?php

namespace QalamKnowledgeBase\Filament\Resources\Articles\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamKnowledgeBase\Filament\Resources\Articles\ArticleResource;
use QalamKnowledgeBase\KnowledgeBase;

class ListArticles extends ListRecords
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('site')->label(ArticleResource::t('open_help'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->url(fn () => KnowledgeBase::home())->openUrlInNewTab(),
            CreateAction::make(),
        ];
    }
}
