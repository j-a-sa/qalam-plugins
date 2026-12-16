<?php

namespace QalamExpenses;

use App\Plugins\PluginManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use QalamExpenses\Models\Category;
use QalamExpenses\Models\Entry;
use Throwable;

final class Expenses
{
    public const PERIODS = ['this_month', 'last_month', 'this_quarter', 'last_quarter', 'this_year', 'last_year'];

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-expenses');
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return self::plugin()?->setting($key, $default) ?? $default;
    }

    public static function active(string $slug): bool
    {
        return app(PluginManager::class)->isActive($slug);
    }

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can('sales.manage');
    }

    public static function vatRate(): float
    {
        return max(0.0, min(100.0, (float) self::setting('vat_rate', 15)));
    }

    public static function includedVat(float|int|string|null $amount): float
    {
        $rate = self::vatRate();

        return $rate > 0 ? round((float) $amount * $rate / (100 + $rate), 2) : 0.0;
    }

    public static function withVat(array $data): array
    {
        $mode = (string) ($data['vat_mode'] ?? 'none');
        unset($data['vat_mode']);

        $data['vat'] = match ($mode) {
            'included' => self::includedVat($data['amount'] ?? 0),
            'custom' => round(abs((float) ($data['vat'] ?? 0)), 2),
            default => 0,
        };

        return $data;
    }

    public static function vatMode(?Entry $entry): string
    {
        if (! $entry || (float) $entry->vat <= 0) {
            return 'none';
        }

        return abs((float) $entry->vat - self::includedVat($entry->amount)) < 0.011 ? 'included' : 'custom';
    }

    public static function repeatDue(?Carbon $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $made = 0;

        Entry::query()->where('repeat', '!=', 'none')->whereNotNull('next_repeat_on')->whereDate('next_repeat_on', '<=', $today->toDateString())
            ->orderBy('id')->get()->each(function (Entry $entry) use ($today, &$made) {
                DB::transaction(function () use ($entry, $today, &$made) {
                    $next = $entry->next_repeat_on->copy();

                    for ($i = 0; $next->lte($today) && $i < 36; $i++) {
                        Entry::query()->create([
                            'type' => $entry->type, 'entry_date' => $next->toDateString(), 'amount' => $entry->amount, 'vat' => $entry->vat,
                            'category_id' => $entry->category_id, 'account_id' => $entry->account_id, 'payee' => $entry->payee,
                            'notes' => $entry->notes, 'repeat' => 'none', 'repeated_from_id' => $entry->id, 'created_by' => $entry->created_by,
                        ]);
                        $made++;
                        $next = Entry::advance($next, $entry->repeat);
                    }

                    $entry->forceFill(['next_repeat_on' => $next->toDateString()])->save();
                });
            });

        return $made;
    }

    public static function fromPurchase(mixed $order, int $quantity = 0, float $value = 0.0): ?Entry
    {
        if (! is_object($order) || $value <= 0 || ! self::setting('record_purchases', true)) {
            return null;
        }

        return Entry::query()->create([
            'type' => 'expense',
            'entry_date' => now()->toDateString(),
            'amount' => $value,
            'vat' => 0,
            'category_id' => Category::keyed('purchases')->id,
            'payee' => mb_substr((string) ($order->supplier?->name ?? ''), 0, 160) ?: null,
            'reference' => mb_substr((string) ($order->number ?? ''), 0, 60) ?: null,
            'notes' => __('qalam-expenses::messages.purchase_note', ['number' => (string) ($order->number ?? ''), 'quantity' => $quantity]),
            'created_by' => auth()->id(),
        ]);
    }

    public static function period(string $key): array
    {
        $now = now();

        return match ($key) {
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$now->copy()->firstOfQuarter()->startOfDay(), $now->copy()->lastOfQuarter()->endOfDay()],
            'last_quarter' => [$now->copy()->subMonthsNoOverflow(3)->firstOfQuarter()->startOfDay(), $now->copy()->subMonthsNoOverflow(3)->lastOfQuarter()->endOfDay()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'last_year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
    }

    public static function periods(): array
    {
        return collect(self::PERIODS)->mapWithKeys(fn ($k) => [$k => __('qalam-expenses::messages.period_'.$k)])->all();
    }

    public static function report(Carbon $from, Carbon $to): array
    {
        $entries = Entry::query()->whereIn('type', ['expense', 'income'])
            ->whereDate('entry_date', '>=', $from->toDateString())->whereDate('entry_date', '<=', $to->toDateString())->with('category:id,name')->get();

        $group = fn (string $type) => $entries->where('type', $type)->groupBy(fn (Entry $e) => $e->category?->name ?? __('qalam-expenses::messages.uncategorised'))
            ->map(fn (Collection $rows, string $name) => ['name' => $name, 'amount' => round((float) $rows->sum('amount'), 2), 'vat' => round((float) $rows->sum('vat'), 2), 'count' => $rows->count()])
            ->sortByDesc('amount')->values()->all();

        $income = $group('income');
        $sources = [];

        foreach (self::outsideIncome($from, $to) as $line) {
            $sources[] = $line;
        }

        $expenses = $group('expense');
        $incomeTotal = round(array_sum(array_column($income, 'amount')) + array_sum(array_column($sources, 'amount')), 2);
        $expenseTotal = round(array_sum(array_column($expenses, 'amount')), 2);
        $vatOut = round(array_sum(array_column($income, 'vat')) + array_sum(array_column($sources, 'vat')), 2);
        $vatIn = round(array_sum(array_column($expenses, 'vat')), 2);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'income' => $income,
            'sources' => $sources,
            'expenses' => $expenses,
            'income_total' => $incomeTotal,
            'expense_total' => $expenseTotal,
            'profit' => round($incomeTotal - $expenseTotal, 2),
            'vat_out' => $vatOut,
            'vat_in' => $vatIn,
            'vat_due' => round($vatOut - $vatIn, 2),
        ];
    }

    public static function outsideIncome(Carbon $from, Carbon $to): array
    {
        $lines = [];

        try {
            if (self::active('qalam-store') && self::setting('store_income', true)) {
                $row = DB::table('qalam_store_orders')->where('payment_status', 'paid')->where('status', '!=', 'cancelled')
                    ->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                    ->selectRaw('count(*) as c, coalesce(sum(total), 0) as t, coalesce(sum(vat), 0) as v')->first();
                $lines[] = ['name' => __('qalam-expenses::messages.source_store'), 'amount' => round((int) $row->t / 100, 2), 'vat' => round((int) $row->v / 100, 2), 'count' => (int) $row->c];
            }

            if (self::active('qalam-invoice') && self::setting('invoice_income', true)) {
                $rows = DB::table('qalam_invoices')->where('status', 'issued')
                    ->whereBetween('issued_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                    ->groupBy('kind')->selectRaw('kind, count(*) as c, coalesce(sum(total), 0) as t, coalesce(sum(vat), 0) as v')->get();
                $sign = fn ($kind) => $kind === 'credit' ? -1 : 1;
                $lines[] = [
                    'name' => __('qalam-expenses::messages.source_invoices'),
                    'amount' => round($rows->sum(fn ($r) => $sign($r->kind) * (int) $r->t) / 100, 2),
                    'vat' => round($rows->sum(fn ($r) => $sign($r->kind) * (int) $r->v) / 100, 2),
                    'count' => (int) $rows->sum('c'),
                ];
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $lines;
    }

    public static function csv(Carbon $from, Carbon $to): string
    {
        $t = fn (string $key) => __('qalam-expenses::messages.'.$key);
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$t('entry_date'), $t('type'), $t('category'), $t('account'), $t('payee'), $t('reference'), $t('amount'), $t('vat'), $t('net'), $t('notes')], escape: '\\');

        Entry::query()->whereDate('entry_date', '>=', $from->toDateString())->whereDate('entry_date', '<=', $to->toDateString())->with(['category:id,name', 'account:id,name', 'toAccount:id,name'])
            ->orderBy('entry_date')->orderBy('id')->each(function (Entry $e) use ($out) {
                fputcsv($out, array_map(fn ($v) => self::cell($v), [
                    $e->entry_date->toDateString(), Entry::types()[$e->type] ?? $e->type, $e->category?->name,
                    $e->type === 'transfer' ? __('qalam-expenses::messages.transfer_value', ['from' => $e->account?->name ?? '—', 'to' => $e->toAccount?->name ?? '—']) : $e->account?->name,
                    $e->payee, $e->reference, number_format((float) $e->amount, 2, '.', ''), number_format((float) $e->vat, 2, '.', ''), number_format($e->net(), 2, '.', ''), $e->notes,
                ]), escape: '\\');
            });

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private static function cell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value) ? "'".$value : $value;
    }

    public static function money(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2).' '.__('qalam-expenses::messages.currency');
    }
}
