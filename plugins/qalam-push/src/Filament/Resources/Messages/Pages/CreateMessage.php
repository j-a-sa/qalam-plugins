<?php

namespace QalamPush\Filament\Resources\Messages\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use QalamPush\Filament\Resources\Messages\MessageResource;
use QalamPush\Sender;

class CreateMessage extends CreateRecord
{
    protected static string $resource = MessageResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('qalam-push::messages.send_new');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return Sender::queue((string) $data['title'], $data['body'] ?? null, $data['url'] ?? null, $data['locale'] ?? null);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('qalam-push::messages.queued');
    }

    protected function getRedirectUrl(): string
    {
        return MessageResource::getUrl('index');
    }
}
