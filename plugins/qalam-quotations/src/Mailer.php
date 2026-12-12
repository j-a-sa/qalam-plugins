<?php

namespace QalamQuotations;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use QalamQuotations\Http\QuotationController;
use QalamQuotations\Models\Quotation;
use QalamQuotations\Support\Calculator;

final class Mailer
{
    public static function vars(Quotation $quotation): array
    {
        return [
            '{number}' => (string) $quotation->number,
            '{customer}' => (string) $quotation->customer_name,
            '{total}' => Calculator::money((int) $quotation->total).' '.\App\Core\Business\Currency::code(),
            '{valid_until}' => $quotation->valid_until?->format('Y/m/d') ?? '',
        ];
    }

    public static function subject(Quotation $quotation): string
    {
        return strtr((string) Config::get()['email_subject'], self::vars($quotation));
    }

    public static function body(Quotation $quotation): string
    {
        return strtr((string) Config::get()['email_body'], self::vars($quotation));
    }

    public static function send(Quotation $quotation, string $to, string $subject, string $body): void
    {
        $pdf = QuotationController::binary($quotation);

        Mail::raw($body, function (Message $message) use ($quotation, $to, $subject, $pdf) {
            $message->to($to)->subject($subject)->attachData($pdf, $quotation->filename(), ['mime' => 'application/pdf']);
        });

        $quotation->forceFill([
            'sent_at' => now(),
            'status' => $quotation->status === 'draft' ? 'sent' : $quotation->status,
        ])->save();

        \App\Plugins\Hooks::doAction('qalam-quotations.sent', $quotation, $to);
    }
}
