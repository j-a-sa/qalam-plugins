<?php

namespace QalamMemberships\Filament\Resources\Members\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamMemberships\Filament\Resources\Members\MemberResource;

class CreateMember extends CreateRecord
{
    protected static string $resource = MemberResource::class;
}
