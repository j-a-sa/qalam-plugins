<?php

namespace QalamHelpdesk;

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use QalamHelpdesk\Models\Message;
use QalamHelpdesk\Models\Ticket;
use Throwable;

final class Desk
{
    public const FILE_TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
    ];

    public const FILE_MAX_KB = 5120;

    public const FILES_PER_DAY = 300;

    public const BODY_MAX = 10000;

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-helpdesk');
    }

    /** @return list<string> */
    public static function categories(): array
    {
        $lines = preg_split('/\R/u', (string) self::plugin()?->setting('categories', '')) ?: [];

        return array_values(array_unique(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 80), $lines))));
    }

    public static function attachmentsAllowed(): bool
    {
        return (bool) self::plugin()?->setting('attachments', true);
    }

    public static function open(array $data, ?UploadedFile $file = null): Ticket
    {
        $ticket = DB::transaction(function () use ($data, $file) {
            $ticket = Ticket::query()->create([
                'subject' => $data['subject'], 'name' => $data['name'], 'email' => $data['email'],
                'category' => $data['category'] ?? null, 'priority' => 'normal', 'status' => 'open',
                'locale' => app()->getLocale(), 'ip_hash' => $data['ip_hash'] ?? null,
            ]);
            self::addMessage($ticket, 'customer', $data['body'], $file);

            return $ticket;
        });

        self::mail([$ticket->email], __('qalam-helpdesk::messages.mail_opened_subject', ['reference' => $ticket->reference, 'subject' => $ticket->subject]),
            __('qalam-helpdesk::messages.mail_opened_body', ['name' => $ticket->name, 'reference' => $ticket->reference, 'link' => $ticket->link()]));
        self::alertStaff($ticket, __('qalam-helpdesk::messages.mail_staff_new', ['reference' => $ticket->reference, 'subject' => $ticket->subject]), $data['body']);
        Hooks::doAction('qalam-helpdesk.opened', $ticket);

        return $ticket;
    }

    public static function customerReply(Ticket $ticket, string $body, ?UploadedFile $file = null): Message
    {
        $message = self::addMessage($ticket, 'customer', $body, $file);
        $ticket->forceFill(['status' => 'open', 'last_reply_at' => now()])->save();
        self::alertStaff($ticket, __('qalam-helpdesk::messages.mail_staff_reply', ['reference' => $ticket->reference, 'subject' => $ticket->subject]), $body);
        Hooks::doAction('qalam-helpdesk.customer_replied', $ticket, $message);

        return $message;
    }

    public static function staffReply(Ticket $ticket, User $user, string $body, bool $internal = false, string $status = 'answered', ?string $file = null, ?string $fileName = null): Message
    {
        $message = Message::query()->create([
            'ticket_id' => $ticket->id, 'author' => 'staff', 'user_id' => $user->id, 'body' => mb_substr($body, 0, self::BODY_MAX),
            'internal' => $internal, 'file_path' => $file, 'file_name' => $fileName, 'created_at' => now(),
        ]);

        if ($internal) {
            return $message;
        }

        $ticket->forceFill(['status' => in_array($status, Ticket::STATUSES, true) ? $status : 'answered', 'last_reply_at' => now()])->save();
        $visitor = app()->getLocale();
        app()->setLocale($ticket->locale && Locales::isEnabled($ticket->locale) ? $ticket->locale : Locales::default());

        try {
            self::mail([$ticket->email], __('qalam-helpdesk::messages.mail_reply_subject', ['reference' => $ticket->reference, 'subject' => $ticket->subject]),
                __('qalam-helpdesk::messages.mail_reply_body', ['name' => $ticket->name, 'body' => $body, 'link' => $ticket->link()]));
        } finally {
            app()->setLocale($visitor);
        }

        Hooks::doAction('qalam-helpdesk.staff_replied', $ticket, $message);

        return $message;
    }

    private static function addMessage(Ticket $ticket, string $author, string $body, ?UploadedFile $file): Message
    {
        $path = null;
        $name = null;

        if ($file) {
            $path = $file->storeAs('qalam-helpdesk/'.now()->format('Y/m'), Str::random(40).'.'.strtolower($file->getClientOriginalExtension()), Message::DISK);
            $name = self::fileName($file);
        }

        return Message::query()->create(['ticket_id' => $ticket->id, 'author' => $author, 'body' => mb_substr($body, 0, self::BODY_MAX), 'file_path' => $path, 'file_name' => $name, 'created_at' => now()]);
    }

    public static function acceptableFile(UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! $file->isValid() || ! isset(self::FILE_TYPES[$extension]) || $file->getSize() === 0 || $file->getSize() > self::FILE_MAX_KB * 1024) {
            return false;
        }

        return in_array((string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()), self::FILE_TYPES[$extension], true);
    }

    /** At most FILES_PER_DAY attachments a day from visitors in all, so nobody can fill the disk. */
    public static function roomForFile(): bool
    {
        $day = 'qalam-helpdesk-files:'.now()->format('Ymd');
        Cache::add($day, 0, 86400);

        if ((int) Cache::increment($day) > self::FILES_PER_DAY) {
            Cache::decrement($day);

            return false;
        }

        return true;
    }

    public static function fileName(UploadedFile $file): string
    {
        $name = preg_replace('/[^\pL\pN ._()\-]+/u', '_', basename($file->getClientOriginalName())) ?? 'file';

        return mb_substr(trim($name, ' ._') ?: 'file', 0, 150);
    }

    /** Closes answered tickets that waited too long for the customer. */
    public static function autoClose(): int
    {
        $days = (int) self::plugin()?->setting('auto_close_days', 7);

        if ($days <= 0) {
            return 0;
        }

        return Ticket::query()->where('status', 'answered')->where('last_reply_at', '<', now()->subDays($days))->update(['status' => 'closed', 'updated_at' => now()]);
    }

    /** Emails the private links of someone's recent tickets, whatever they typed, so the form tells nobody whether an address has tickets. */
    public static function sendLinks(string $email): void
    {
        $tickets = Ticket::query()->where('email', $email)->latest('id')->limit(10)->get();

        if ($tickets->isEmpty()) {
            return;
        }

        $lines = $tickets->map(fn (Ticket $t) => $t->reference.' · '.$t->subject."\n".$t->link())->implode("\n\n");
        self::mail([$email], __('qalam-helpdesk::messages.mail_links_subject'), __('qalam-helpdesk::messages.mail_links_body', ['links' => $lines]));
    }

    private static function alertStaff(Ticket $ticket, string $subject, string $body): void
    {
        $visitor = app()->getLocale();
        app()->setLocale(Locales::default());

        try {
            $to = self::staff((string) self::plugin()?->setting('notify_email'));

            if ($ticket->assigned_to && $ticket->assignee?->email) {
                $to = [$ticket->assignee->email];
            }

            if ($to !== []) {
                self::mail($to, $subject, $ticket->name.' <'.$ticket->email.">\n\n".$body."\n\n".url('/admin/qalam-helpdesk/'.$ticket->id), $ticket->email);
            }
        } finally {
            app()->setLocale($visitor);
        }
    }

    /** @return list<string> */
    public static function staff(string $setting): array
    {
        $emails = array_values(array_filter(array_map('trim', explode(',', $setting)), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        if ($emails !== []) {
            return $emails;
        }

        try {
            return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->pluck('email')->filter()->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    private static function mail(array $to, string $subject, string $body, ?string $replyTo = null): void
    {
        try {
            Mail::raw($body, function ($message) use ($to, $subject, $replyTo) {
                $message->to($to)->subject(str_replace(["\r", "\n"], ' ', $subject));

                if ($replyTo) {
                    $message->replyTo($replyTo);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
