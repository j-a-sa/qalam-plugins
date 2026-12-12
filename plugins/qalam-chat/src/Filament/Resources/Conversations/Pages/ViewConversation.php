<?php

namespace QalamChat\Filament\Resources\Conversations\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Mail;
use QalamChat\Filament\Resources\Conversations\ConversationResource;
use QalamChat\Models\Conversation;
use Throwable;

class ViewConversation extends ViewRecord
{
    protected static string $resource = ConversationResource::class;

    protected string $view = 'qalam-chat::conversation';

    public function messages(): array
    {
        return $this->record->messages()->get()->map(fn ($m) => ['role' => $m->role, 'body' => $m->body, 'sources' => (array) $m->sources, 'time' => qalam_admin_date($m->created_at)])->all();
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-chat::messages.'.$key);

        return [
            Action::make('reply')->label($t('reply'))->icon('heroicon-o-paper-airplane')
                ->schema([Textarea::make('body')->label($t('reply'))->required()->rows(4)->maxLength(2000)])
                ->action(function (array $data) use ($t) {
                    /** @var Conversation $conversation */
                    $conversation = $this->record;
                    $conversation->add('staff', trim($data['body']), [], auth()->id());
                    $conversation->forceFill(['status' => 'answered'])->save();

                    if (filter_var($conversation->contact, FILTER_VALIDATE_EMAIL)) {
                        try {
                            Mail::raw(trim($data['body']), fn ($m) => $m->to($conversation->contact)->subject(__('qalam-chat::messages.reply_subject', [], $conversation->locale)));
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }

                    Notification::make()->title($t('sent'))->success()->send();
                }),
            Action::make('whatsapp')->label($t('whatsapp'))->icon('heroicon-o-chat-bubble-oval-left')->color('gray')
                ->visible(fn () => preg_match('/^\+?[0-9\s\-]{9,20}$/', (string) $this->record->contact) === 1)
                ->url(function () {
                    $digits = preg_replace('/\D/', '', (string) $this->record->contact);
                    $digits = str_starts_with($digits, '00') ? substr($digits, 2) : (str_starts_with($digits, '0') ? '966'.substr($digits, 1) : $digits);

                    return 'https://wa.me/'.$digits;
                }, shouldOpenInNewTab: true),
            Action::make('close')->label($t('close_conversation'))->icon('heroicon-o-check')->color('gray')
                ->visible(fn () => $this->record->status !== 'closed')
                ->action(fn () => $this->record->forceFill(['status' => 'closed'])->save()),
        ];
    }
}
