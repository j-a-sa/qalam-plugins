<?php

namespace QalamInvoice;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use QalamInvoice\Http\InvoiceController;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Support\Calculator;

final class Mailer
{
    public static function vars(Invoice $invoice): array
    {
        return [
            '{number}' => $invoice->displayNumber(),
            '{customer}' => (string) $invoice->customer_name,
            '{total}' => Calculator::money((int) $invoice->payable()).' '.\App\Core\Business\Currency::code(),
            '{due_date}' => $invoice->due_date?->format('Y/m/d') ?? '',
        ];
    }

    public static function subject(Invoice $invoice): string
    {
        return strtr((string) Config::get()['email_subject'], self::vars($invoice));
    }

    public static function body(Invoice $invoice): string
    {
        return strtr((string) Config::get()['email_body'], self::vars($invoice));
    }

    public static function shareable(Invoice $invoice): bool
    {
        if (! $invoice->isIssued()) {
            return false;
        }

        return ! ($invoice->mode === 'phase2' && $invoice->scope === 'standard' && $invoice->zatca_status !== 'cleared');
    }

    public static function send(Invoice $invoice, string $to, string $subject, string $body): void
    {
        if (! self::shareable($invoice)) {
            throw new IssueException(['err_not_cleared']);
        }

        $pdf = InvoiceController::binary($invoice);
        $xml = $invoice->mode === 'phase2' && filled($invoice->xml) ? (string) $invoice->xml : null;

        Mail::raw($body, function (Message $message) use ($invoice, $to, $subject, $pdf, $xml) {
            $message->to($to)->subject($subject)->attachData($pdf, $invoice->filename(), ['mime' => 'application/pdf']);

            if ($xml !== null) {
                $message->attachData($xml, $invoice->filename('xml'), ['mime' => 'application/xml']);
            }
        });

        $invoice->forceFill(['sent_at' => now()])->save();

        \App\Plugins\Hooks::doAction('qalam-invoice.sent', $invoice, $to);
    }
}
