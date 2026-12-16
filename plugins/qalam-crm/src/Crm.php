<?php

namespace QalamCrm;

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use QalamCrm\Models\Activity;
use QalamCrm\Models\Contact;
use QalamCrm\Models\Task;
use Throwable;

final class Crm
{
    public const BODY_MAX = 5000;

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-crm');
    }

    public static function on(string $key): bool
    {
        return (bool) self::plugin()?->setting($key, true);
    }

    public static function log(int $contactId, string $kind, string $body, ?string $link = null, ?int $dealId = null, ?int $userId = null): Activity
    {
        $activity = Activity::query()->create([
            'contact_id' => $contactId, 'deal_id' => $dealId, 'kind' => in_array($kind, Activity::KINDS, true) ? $kind : 'note',
            'body' => mb_substr(trim($body), 0, self::BODY_MAX), 'link' => $link ? mb_substr($link, 0, 500) : null, 'user_id' => $userId, 'created_at' => now(),
        ]);
        Contact::query()->whereKey($contactId)->update(['last_activity_at' => now()]);

        return $activity;
    }

    public static function capture(array $person, string $source, string $kind, string $body, ?string $link = null): ?Contact
    {
        $email = filter_var(trim((string) ($person['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null;
        $phone = Contact::normalizePhone((string) ($person['phone'] ?? ''));
        $phone = preg_match('/^\+?[0-9]{7,20}$/', $phone) ? $phone : null;

        if (! $email && ! $phone) {
            return null;
        }

        $name = mb_substr(trim((string) ($person['name'] ?? '')), 0, 160);
        $created = false;

        $contact = DB::transaction(function () use ($email, $phone, $name, $source, &$created) {
            $contact = Contact::query()->matching($email, $phone)->orderBy('id')->lockForUpdate()->first();

            if (! $contact) {
                $created = true;

                return Contact::query()->create([
                    'name' => $name !== '' ? $name : (string) ($email ?? $phone), 'email' => $email, 'phone' => $phone,
                    'stage' => 'lead', 'source' => in_array($source, Contact::SOURCES, true) ? $source : 'manual',
                ]);
            }

            $contact->fill(array_filter(['email' => $contact->email ? null : $email, 'phone' => $contact->phone ? null : $phone]));

            if ($contact->isDirty()) {
                $contact->save();
            }

            return $contact;
        });

        self::log($contact->id, $kind, $body, $link);

        if ($created) {
            Hooks::doAction('qalam-crm.contact_created', $contact);
        }

        return $contact;
    }

    public static function fromForm(mixed $form, array $data): ?Contact
    {
        if (! self::on('capture_forms') || ! is_object($form)) {
            return null;
        }

        $person = ['name' => '', 'email' => '', 'phone' => ''];
        $lines = [];

        foreach ((array) ($form->fields ?? []) as $field) {
            if (! is_array($field) || ! isset($field['name']) || ! is_array($data[$field['name']] ?? null)) {
                continue;
            }

            $value = $data[$field['name']]['value'] ?? '';
            $value = is_array($value) ? implode('، ', array_map('strval', $value)) : (string) $value;
            $type = (string) ($field['type'] ?? 'text');

            if ($type === 'email' && $person['email'] === '') {
                $person['email'] = $value;
            } elseif ($type === 'tel' && $person['phone'] === '') {
                $person['phone'] = $value;
            } elseif ($type === 'text' && $person['name'] === '' && preg_match('/name|اسم/iu', $field['name'].' '.($data[$field['name']]['label'] ?? ''))) {
                $person['name'] = $value;
            }

            if ($value !== '' && $type !== 'file') {
                $lines[] = $data[$field['name']]['label'].': '.$value;
            }
        }

        $title = __('qalam-crm::messages.log_form', ['form' => (string) ($form->name ?? '')]);

        return self::capture($person, 'forms', 'form', $title."\n".implode("\n", $lines));
    }

    public static function fromChat(mixed $conversation): ?Contact
    {
        if (! self::on('capture_chat') || ! is_object($conversation)) {
            return null;
        }

        $contact = (string) ($conversation->contact ?? '');
        $person = ['name' => (string) ($conversation->name ?? ''), 'email' => str_contains($contact, '@') ? $contact : '', 'phone' => str_contains($contact, '@') ? '' : $contact];
        $last = method_exists($conversation, 'messages') ? (string) $conversation->messages()->where('role', 'visitor')->latest('id')->value('body') : '';

        return self::capture($person, 'chat', 'chat', __('qalam-crm::messages.log_chat')."\n".$last, url('/admin/qalam-chat/'.(int) $conversation->id));
    }

    public static function fromTicket(mixed $ticket): ?Contact
    {
        if (! self::on('capture_helpdesk') || ! is_object($ticket)) {
            return null;
        }

        return self::capture(['name' => (string) $ticket->name, 'email' => (string) $ticket->email], 'helpdesk', 'ticket',
            __('qalam-crm::messages.log_ticket', ['reference' => (string) $ticket->reference, 'subject' => (string) $ticket->subject]), url('/admin/qalam-helpdesk/'.(int) $ticket->id));
    }

    public static function documents(Contact $contact): array
    {
        $rows = [];
        $email = $contact->email;

        if ($email && app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations') && \QalamQuotations\Access::allowed()) {
            foreach (\QalamQuotations\Models\Quotation::query()->whereRaw('lower(customer_email) = ?', [$email])->latest('id')->limit(50)->get() as $q) {
                $rows[] = [
                    'type' => __('qalam-crm::messages.doc_quotation'), 'number' => (string) $q->number, 'date' => $q->issue_date,
                    'status' => __('qalam-quotations::messages.status_'.$q->status), 'total' => self::money(((int) $q->total) / 100),
                    'url' => \QalamQuotations\Filament\Resources\Quotations\QuotationResource::getUrl('edit', ['record' => $q]),
                ];
            }
        }

        if ($email && app(\App\Plugins\PluginManager::class)->isActive('qalam-invoice') && \QalamInvoice\Access::allowed()) {
            foreach (\QalamInvoice\Models\Invoice::query()->whereRaw('lower(customer_email) = ?', [$email])->latest('id')->limit(50)->get() as $i) {
                $rows[] = [
                    'type' => __('qalam-crm::messages.doc_invoice'), 'number' => $i->displayNumber(), 'date' => $i->issue_date,
                    'status' => __('qalam-invoice::messages.status_'.$i->status), 'total' => self::money(((int) $i->total) / 100),
                    'url' => \QalamInvoice\Filament\Resources\Invoices\InvoiceResource::getUrl($i->isDraft() ? 'edit' : 'view', ['record' => $i]),
                ];
            }
        }

        $rows = Hooks::applyFilters('qalam-crm.documents', $rows, $contact);

        return array_values(array_filter(is_array($rows) ? $rows : [], fn ($row) => is_array($row) && isset($row['type'], $row['number'])));
    }

    public static function money(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2).' '.__('qalam-crm::messages.currency');
    }

    public static function digest(): int
    {
        if (! self::on('task_digest')) {
            return 0;
        }

        $tasks = Task::query()->open()->whereNotNull('assigned_to')->where('due_at', '<=', now()->endOfDay())->with(['contact:id,name', 'assignee:id,name,email'])->orderBy('due_at')->get();
        $sent = 0;
        $visitor = app()->getLocale();
        app()->setLocale(Locales::default());

        try {
            foreach ($tasks->groupBy('assigned_to') as $group) {
                $user = $group->first()->assignee;

                if (! $user instanceof User || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }

                $lines = $group->map(fn (Task $t) => '- '.$t->title.($t->contact ? ' · '.$t->contact->name : '').' · '.qalam_admin_date($t->due_at).($t->isOverdue() ? ' ('.__('qalam-crm::messages.overdue').')' : ''))->implode("\n");

                try {
                    Mail::raw(__('qalam-crm::messages.digest_body', ['name' => $user->name, 'tasks' => $lines, 'url' => url('/admin/qalam-crm-tasks')]), fn ($m) => $m->to($user->email)->subject(__('qalam-crm::messages.digest_subject', ['count' => $group->count()])));
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        } finally {
            app()->setLocale($visitor);
        }

        return $sent;
    }

    public static function team(): array
    {
        return User::query()->orderBy('name')->get(['id', 'name'])->filter(fn (User $u) => $u->can('customers.manage'))->pluck('name', 'id')->all();
    }
}
