<?php

namespace QalamChat\Filament\Resources\Conversations\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamChat\Filament\Resources\Conversations\ConversationResource;

class ListConversations extends ListRecords
{
    protected static string $resource = ConversationResource::class;
}
