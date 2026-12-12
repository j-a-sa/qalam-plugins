<?php

namespace QalamInvoice;

use Illuminate\Support\Facades\DB;

final class Numbering
{
    public static function next(string $kind, int $year): string
    {
        $table = DB::table('qalam_invoice_sequences');
        $row = (clone $table)->where('kind', $kind)->where('year', $year)->lockForUpdate()->first();

        if (! $row) {
            (clone $table)->insertOrIgnore(['kind' => $kind, 'year' => $year, 'last' => 0]);
            $row = (clone $table)->where('kind', $kind)->where('year', $year)->lockForUpdate()->first();
        }

        $next = (int) $row->last + 1;
        (clone $table)->where('id', $row->id)->update(['last' => $next]);

        return Config::prefix($kind).'-'.$year.'-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
