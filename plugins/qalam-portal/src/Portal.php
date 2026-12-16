<?php

namespace QalamPortal;

use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use QalamMemberships\Access;
use QalamMemberships\Models\Member;
use QalamPortal\Models\PortalFile;
use Throwable;

final class Portal
{
    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-portal');
    }

    public static function url(?string $locale = null): string
    {
        return Locales::url('/portal', $locale);
    }

    public static function client(): ?Member
    {
        $member = Access::member();

        return $member && $member->email_verified_at !== null ? $member : null;
    }

    public static function email(Member $member): string
    {
        return mb_strtolower(trim((string) $member->email));
    }

    public static function money(int $halalas): string
    {
        return number_format($halalas / 100, 2).' '.__('qalam-portal::messages.currency');
    }

    public static function quotations(Member $member): array
    {
        if (! app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations')) {
            return [];
        }

        try {
            return \QalamQuotations\Models\Quotation::query()
                ->whereRaw('LOWER(customer_email) = ?', [self::email($member)])
                ->where('status', '!=', 'draft')
                ->latest('issue_date')->latest('id')->limit(100)->get()
                ->map(fn ($q) => [
                    'number' => (string) $q->number,
                    'date' => $q->issue_date ? qalam_date($q->issue_date) : '',
                    'title' => (string) ($q->{'subject_'.app()->getLocale()} ?: $q->subject_ar ?: ''),
                    'status' => __('qalam-quotations::messages.status_'.$q->status),
                    'status_key' => (string) $q->status,
                    'total' => self::money((int) $q->total),
                    'url' => route('qalam-portal.quotation', $q->id),
                ])->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    public static function invoices(Member $member): array
    {
        if (! app(\App\Plugins\PluginManager::class)->isActive('qalam-invoice')) {
            return [];
        }

        try {
            return \QalamInvoice\Models\Invoice::query()
                ->whereRaw('LOWER(customer_email) = ?', [self::email($member)])
                ->where('status', 'issued')
                ->latest('issue_date')->latest('id')->limit(100)->get()
                ->map(fn ($i) => [
                    'number' => $i->displayNumber(),
                    'date' => $i->issue_date ? qalam_date($i->issue_date) : '',
                    'title' => __('qalam-portal::messages.kind_'.($i->kind === 'credit' ? 'credit' : 'invoice')),
                    'status' => __('qalam-portal::messages.issued'),
                    'status_key' => 'issued',
                    'total' => self::money((int) $i->total),
                    'url' => route('qalam-portal.invoice', $i->id),
                ])->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    public static function contracts(Member $member): array
    {
        if (! app(\App\Plugins\PluginManager::class)->isActive('qalam-contracts')) {
            return [];
        }

        try {
            return \QalamContracts\Models\Contract::query()
                ->where('client_email', self::email($member))
                ->whereIn('status', ['sent', 'signed', 'declined'])
                ->latest('id')->limit(100)->get()
                ->map(fn ($c) => [
                    'number' => (string) $c->number,
                    'date' => qalam_date($c->signed_at ?? $c->sent_at ?? $c->created_at),
                    'title' => (string) $c->title,
                    'status' => __('qalam-contracts::messages.status_'.$c->status),
                    'status_key' => (string) $c->status,
                    'total' => null,
                    'url' => $c->link(),
                    'action' => $c->canBeSigned() ? __('qalam-portal::messages.sign_now') : null,
                ])->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    public static function files(Member $member): array
    {
        return PortalFile::query()->where('email', self::email($member))->latest('id')->limit(200)->get()
            ->map(fn (PortalFile $f) => [
                'title' => (string) $f->title,
                'note' => (string) $f->note,
                'name' => (string) $f->original_name,
                'size' => $f->humanSize(),
                'date' => qalam_date($f->created_at),
                'url' => route('qalam-portal.file', $f->id),
            ])->all();
    }

    public static function sections(Member $member): array
    {
        $sections = [];

        if (app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations')) {
            $sections['quotations'] = self::quotations($member);
        }

        if (app(\App\Plugins\PluginManager::class)->isActive('qalam-invoice')) {
            $sections['invoices'] = self::invoices($member);
        }

        if (app(\App\Plugins\PluginManager::class)->isActive('qalam-contracts')) {
            $sections['contracts'] = self::contracts($member);
        }

        $sections['files'] = self::files($member);

        return (array) Hooks::applyFilters('qalam-portal.sections', $sections, $member);
    }
}
