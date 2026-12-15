<?php

namespace QalamContracts;

use App\Core\Documents\Pdf;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use QalamContracts\Models\Contract;
use RuntimeException;
use Throwable;

final class Contracts
{
    public const SIGNATURE_MAX_BYTES = 150000;

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-contracts');
    }

    public static function drawingAllowed(): bool
    {
        return (bool) self::plugin()?->setting('drawn_signature', true);
    }

    public static function template(string $locale): string
    {
        $text = (string) self::plugin()?->setting('template_'.($locale === 'en' ? 'en' : 'ar'), '');

        return $text !== '' ? $text : __('qalam-contracts::messages.default_body', [], $locale === 'en' ? 'en' : 'ar');
    }

    public static function siteTitle(?string $locale = null): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));

        return is_array($title) ? (string) ($title[$locale ?? app()->getLocale()] ?? reset($title)) : (string) $title;
    }

    public static function fill(string $template, array $values): string
    {
        return strtr($template, [
            '{site}' => (string) ($values['site'] ?? self::siteTitle()),
            '{client}' => (string) ($values['client'] ?? ''),
            '{company}' => (string) ($values['company'] ?? ''),
            '{quotation}' => (string) ($values['quotation'] ?? ''),
            '{total}' => (string) ($values['total'] ?? ''),
            '{date}' => (string) ($values['date'] ?? qalam_date(now())),
        ]);
    }

    public static function fromQuotation(object $quotation, ?int $userId = null): Contract
    {
        $locale = Locales::isEnabled('ar') ? 'ar' : Locales::default();
        $total = number_format(((int) $quotation->total) / 100, 2).' '.__('qalam-contracts::messages.currency', [], $locale);
        $subject = (string) ($quotation->{'subject_'.$locale} ?? '') ?: (string) $quotation->number;

        return Contract::query()->create([
            'title' => mb_substr(__('qalam-contracts::messages.title_from_quotation', ['subject' => $subject], $locale), 0, 200),
            'client_name' => mb_substr((string) $quotation->customer_name, 0, 160),
            'client_email' => mb_strtolower((string) $quotation->customer_email),
            'client_company' => $quotation->customer_company ? mb_substr((string) $quotation->customer_company, 0, 200) : null,
            'client_phone' => $quotation->customer_phone ? mb_substr((string) $quotation->customer_phone, 0, 30) : null,
            'locale' => $locale,
            'valid_until' => $quotation->valid_until && $quotation->valid_until->isFuture() ? $quotation->valid_until : now()->addDays(30),
            'quotation_id' => (int) $quotation->id,
            'body' => self::fill(self::template($locale), ['site' => self::siteTitle($locale), 'client' => $quotation->customer_name, 'company' => $quotation->customer_company, 'quotation' => $quotation->number, 'total' => $total]),
            'created_by' => $userId,
        ]);
    }

    public static function send(Contract $contract): void
    {
        if (! $contract->isEditable()) {
            throw new RuntimeException('Only a draft or sent contract can be sent.');
        }

        $contract->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
        self::inLocale($contract->locale, fn () => self::mail([$contract->client_email],
            __('qalam-contracts::messages.mail_send_subject', ['title' => $contract->title]),
            __('qalam-contracts::messages.mail_send_body', ['name' => $contract->client_name, 'title' => $contract->title, 'number' => $contract->number, 'link' => $contract->link(), 'until' => $contract->valid_until ? qalam_date($contract->valid_until) : '—'])));
        Hooks::doAction('qalam-contracts.sent', $contract);
    }

    public static function signature(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $value, $m)) {
            return null;
        }

        $binary = base64_decode($m[1], true);

        if ($binary === false || strlen($binary) > self::SIGNATURE_MAX_BYTES || ! str_starts_with($binary, "\x89PNG\r\n\x1a\n")) {
            return null;
        }

        $size = @getimagesizefromstring($binary);

        if (! is_array($size) || $size[0] < 20 || $size[1] < 10 || $size[0] > 2000 || $size[1] > 1000) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($binary);
    }

    public static function sign(Contract $contract, string $name, ?string $signature, string $ip, string $agent): Contract
    {
        $signed = DB::transaction(function () use ($contract, $name, $signature, $ip, $agent) {
            $locked = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeSigned()) {
                throw new RuntimeException('This contract is not open for signing.');
            }

            $locked->forceFill([
                'signer_name' => mb_substr($name, 0, 160),
                'signer_email' => (string) $locked->client_email,
                'signer_ip' => mb_substr($ip, 0, 45),
                'signer_agent' => mb_substr($agent, 0, 300),
                'signature' => $signature,
                'signed_at' => now()->startOfSecond(),
            ]);
            $payload = $locked->payload();
            $locked->forceFill(['status' => 'signed', 'snapshot' => $payload, 'signed_hash' => Contract::hashOf($payload)])->save();

            return $locked;
        });

        self::afterSigning($signed);

        return $signed;
    }

    public static function decline(Contract $contract, string $reason): Contract
    {
        $declined = DB::transaction(function () use ($contract, $reason) {
            $locked = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeSigned()) {
                throw new RuntimeException('This contract is not open.');
            }

            $locked->forceFill(['status' => 'declined', 'declined_at' => now(), 'decline_reason' => $reason !== '' ? mb_substr($reason, 0, 1000) : null])->save();

            return $locked;
        });

        self::alertStaff(__('qalam-contracts::messages.mail_declined_subject', ['number' => $declined->number, 'name' => $declined->client_name]),
            __('qalam-contracts::messages.mail_declined_body', ['title' => $declined->title, 'name' => $declined->client_name, 'reason' => $declined->decline_reason ?: '—', 'url' => self::adminUrl($declined)]));
        Hooks::doAction('qalam-contracts.declined', $declined);

        return $declined;
    }

    private static function afterSigning(Contract $contract): void
    {
        self::inLocale($contract->locale, fn () => self::mail([$contract->client_email],
            __('qalam-contracts::messages.mail_signed_subject', ['title' => $contract->title]),
            __('qalam-contracts::messages.mail_signed_body', ['name' => $contract->signer_name, 'title' => $contract->title, 'number' => $contract->number, 'hash' => $contract->signed_hash, 'link' => $contract->link(), 'pdf' => $contract->pdfLink()])));
        self::alertStaff(__('qalam-contracts::messages.mail_staff_signed_subject', ['number' => $contract->number, 'name' => $contract->signer_name]),
            __('qalam-contracts::messages.mail_staff_signed_body', ['title' => $contract->title, 'name' => $contract->signer_name, 'ip' => $contract->signer_ip, 'hash' => $contract->signed_hash, 'url' => self::adminUrl($contract)]));

        if ($contract->quotation_id && app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations')) {
            try {
                \QalamQuotations\Models\Quotation::query()->whereKey($contract->quotation_id)->whereIn('status', ['draft', 'sent'])->first()?->update(['status' => 'accepted']);
            } catch (Throwable $e) {
                report($e);
            }
        }

        if (app(\App\Plugins\PluginManager::class)->isActive('qalam-crm')) {
            try {
                $contact = \QalamCrm\Models\Contact::query()->matching($contract->client_email, null)->orderBy('id')->first();

                if ($contact) {
                    \QalamCrm\Crm::log($contact->id, 'document', __('qalam-contracts::messages.crm_signed', ['number' => $contract->number, 'title' => $contract->title]), self::adminUrl($contract));
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        Hooks::doAction('qalam-contracts.signed', $contract);
    }

    public static function pdf(Contract $contract): string
    {
        $dir = storage_path('framework/cache/qalam-contracts');
        $mpdf = Pdf::make('A4', $dir);
        $locale = $contract->locale && Locales::isEnabled($contract->locale) ? $contract->locale : Locales::default();
        $mpdf->SetDirectionality(Locales::dir($locale));
        $mpdf->SetTitle($contract->number.' · '.$contract->title);
        $mpdf->SetCreator('Qalam Contracts');
        $signature = null;

        if ($contract->signature && ($binary = base64_decode(substr((string) $contract->signature, strlen('data:image/png;base64,')), true))) {
            $signature = $dir.'/sig-'.hash('sha256', $binary).'.png';
            is_file($signature) || file_put_contents($signature, $binary);
        }

        $html = self::inLocale($locale, fn () => view('qalam-contracts::document', ['contract' => $contract, 'signature' => $signature, 'locale' => $locale])->render());
        $mpdf->WriteHTML($html);

        return Pdf::output($mpdf);
    }

    public static function adminUrl(Contract $contract): string
    {
        return url('/admin/qalam-contracts/'.$contract->id);
    }

    public static function inLocale(?string $locale, callable $run): mixed
    {
        $visitor = app()->getLocale();
        app()->setLocale($locale && Locales::isEnabled($locale) ? $locale : Locales::default());

        try {
            return $run();
        } finally {
            app()->setLocale($visitor);
        }
    }

    private static function alertStaff(string $subject, string $body): void
    {
        self::inLocale(Locales::default(), function () use ($subject, $body) {
            $to = self::staff((string) self::plugin()?->setting('notify_email'));

            if ($to !== []) {
                self::mail($to, $subject, $body);
            }
        });
    }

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

    private static function mail(array $to, string $subject, string $body): void
    {
        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject(str_replace(["\r", "\n"], ' ', $subject)));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
