<?php

namespace QalamComments\Filament\Resources\Comments\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamComments\Filament\Resources\Comments\CommentResource;

class EditComment extends EditRecord
{
    protected static string $resource = CommentResource::class;
}
