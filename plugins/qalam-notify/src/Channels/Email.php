<?php

namespace QalamNotify\Channels;

use Illuminate\Support\Facades\Mail;
use Throwable;

final class Email
{
    public static function send(string $to, string $subject, string $body): Result
    {
        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject($subject));

            return Result::ok();
        } catch (Throwable $e) {
            return Result::fail($e->getMessage());
        }
    }
}
