<?php

namespace QalamNewsletter\Filament\Resources\Subscribers\Pages;

use App\Plugins\PluginManager;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use QalamNewsletter\Sync;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListSubscribers extends ListRecords
{
    protected static string $resource = SubscriberResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => __('qalam-newsletter::messages.'.$key, $r);

        return [
            Action::make('import')->label($t('import'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->schema([
                    Textarea::make('emails')->label($t('import_emails'))->helperText($t('import_help'))->rows(10)->required()->maxLength(500000),
                    Select::make('tags')->label($t('import_tags'))->helperText($t('import_tags_help'))->options(fn () => Tag::options())->multiple()->native(false),
                ])
                ->action(function (array $data) use ($t) {
                    $added = 0;
                    $common = array_map('intval', (array) ($data['tags'] ?? []));
                    $known = [];

                    foreach (preg_split('/[\r\n]+/', $data['emails']) as $line) {
                        $parts = array_map('trim', str_getcsv($line));
                        $email = mb_strtolower($parts[0] ?? '');

                        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 160) {
                            continue;
                        }

                        $subscriber = Subscriber::query()->where('email', $email)->first();

                        if (! $subscriber) {
                            $subscriber = Subscriber::query()->create(['email' => $email, 'name' => mb_substr($parts[1] ?? '', 0, 120) ?: null, 'status' => Subscriber::ACTIVE, 'confirmed_at' => now(), 'source' => 'import']);
                            $added++;
                        }

                        $ids = $common;

                        foreach (array_filter(array_map('trim', explode('|', $parts[2] ?? ''))) as $name) {
                            $ids[] = $known[$name] ??= (int) (Tag::query()->where('slug', Tag::slugify($name))->orWhere('name', $name)->value('id') ?? Tag::query()->create(['name' => mb_substr($name, 0, 80)])->id);
                        }

                        if ($ids !== []) {
                            $subscriber->tags()->syncWithoutDetaching(array_unique($ids));
                        }
                    }

                    Notification::make()->title($t('imported', ['count' => $added]))->success()->send();
                }),
            Action::make('export')->label($t('export'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn (): StreamedResponse => response()->streamDownload(function () {
                    $out = fopen('php://output', 'w');
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['email', 'name', 'tags', 'status', 'locale', 'source', 'created_at']);

                    Subscriber::query()->with('tags')->orderBy('id')->chunk(500, function ($rows) use ($out) {
                        foreach ($rows as $s) {
                            fputcsv($out, \App\Core\Documents\Csv::row([$s->email, $s->name, $s->tags->pluck('name')->sort()->implode('|'), $s->status, $s->locale, $s->source, $s->created_at?->toDateTimeString()]));
                        }
                    });

                    fclose($out);
                }, 'subscribers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8'])),
            ActionGroup::make([
                Action::make('mailchimp_test')->label($t('mailchimp_test'))->icon('heroicon-o-signal')
                    ->action(function () {
                        $result = $this->sync()->testConnection();
                        $note = Notification::make()->title($result['message']);
                        $result['ok'] ? $note->success()->send() : $note->danger()->send();
                    }),
                Action::make('mailchimp_sync')->label($t('mailchimp_sync'))->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()->modalDescription($t('mailchimp_sync_confirm'))
                    ->action(function () use ($t) {
                        $sync = $this->sync();
                        $queued = $sync->queueAll();
                        $sync->run();
                        Notification::make()->title($t('mailchimp_synced', ['count' => $queued]))->success()->send();
                    }),
            ])->label('Mailchimp')->icon('heroicon-o-cloud-arrow-up')->color('gray')->button()
                ->visible(fn () => $this->sync()->mailchimpReady()),
            CreateAction::make(),
        ];
    }

    private function sync(): Sync
    {
        return new Sync(app(PluginManager::class)->instance('qalam-newsletter'));
    }
}
