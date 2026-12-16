<?php

namespace QalamKnowledgeBase\Filament\Resources\Articles\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamKnowledgeBase\Filament\Resources\Articles\ArticleResource;
use QalamKnowledgeBase\KnowledgeBase;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label(ArticleResource::t('open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => KnowledgeBase::url($this->record))->openUrlInNewTab()->visible(fn () => $this->record->is_published),
            DeleteAction::make(),
        ];
    }
}
