<?php

namespace QalamMemberships\Filament\Resources\Members\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamMemberships\Filament\Resources\Members\MemberResource;

class EditMember extends EditRecord
{
    protected static string $resource = MemberResource::class;
}
