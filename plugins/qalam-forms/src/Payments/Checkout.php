<?php

namespace QalamForms\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use QalamForms\Alerts;
use QalamForms\Models\Submission;
use QalamPayments\Verified;
use Throwable;

/**
 * Applies what the gateway itself reports to a form submission. The submission becomes paid only when
 * the gateway reports the checkout paid for exactly the amount and currency it asked for, and that
 * amount is still the submission's amount. The "paid" alerts, webhook and hook run once, when the
 * submission first becomes paid, however many times the gateway or the visitor come back.
 */
final class Checkout
{
    public static function verify(FormAttempt $attempt, array $hint = []): string
    {
        if (in_array($attempt->status, ['paid', 'refunding', 'refunded', 'mismatch'], true)) {
            return $attempt->status === 'mismatch' ? 'mismatch' : 'paid';
        }

        $provider = Payments::provider($attempt->gateway);

        if (! $provider || $attempt->remote_id === null) {
            return 'failed';
        }

        try {
            return self::apply($attempt, $provider->verify($attempt, $hint));
        } catch (Throwable $e) {
            report($e);

            return 'error';
        }
    }

    public static function apply(FormAttempt $attempt, Verified $result): string
    {
        if (in_array($attempt->status, ['paid', 'refunding', 'refunded', 'mismatch'], true)) {
            return $attempt->status === 'mismatch' ? 'mismatch' : 'paid';
        }

        if ($result->status !== 'paid') {
            $status = $result->status === 'failed' ? 'failed' : 'pending';
            FormAttempt::query()->whereKey($attempt->id)->whereIn('status', ['created', 'pending'])->update(['status' => $status]);

            if ($status === 'failed') {
                Submission::query()->whereKey($attempt->submission_id)->where('payment_status', 'pending')
                    ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['created', 'pending'])->whereKeyNot($attempt->id)->where('created_at', '>', now()->subMinutes(30)))
                    ->update(['payment_status' => 'failed']);
            }

            return $status;
        }

        $paid = DB::transaction(function () use ($attempt, $result) {
            $attempt = FormAttempt::query()->whereKey($attempt->id)->lockForUpdate()->first();
            $submission = Submission::query()->whereKey($attempt?->submission_id)->lockForUpdate()->first();

            if (! $attempt || ! $submission) {
                return 'failed';
            }

            if (in_array($attempt->status, ['paid', 'refunding', 'refunded', 'mismatch'], true)) {
                return $attempt->status === 'mismatch' ? 'mismatch' : 'paid';
            }

            if ($result->amount !== (int) $attempt->amount || strtoupper($result->currency) !== $attempt->currency || (int) $attempt->amount !== (int) $submission->amount || $attempt->currency !== $submission->currency) {
                $attempt->update(['status' => 'mismatch']);
                Log::warning('Form payment amount or currency does not match the submission', ['submission' => $submission->id, 'gateway' => $attempt->gateway]);

                return 'mismatch';
            }

            $attempt->update(['status' => 'paid', 'payment_id' => filled($result->paymentId) ? mb_substr((string) $result->paymentId, 0, 120) : $attempt->payment_id]);

            if ($submission->payment_status === 'paid' || $submission->payment_status === 'refunded') {
                Log::warning('A second payment arrived for a paid form submission', ['submission' => $submission->id, 'reference' => $result->reference]);

                return 'paid';
            }

            $submission->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => mb_substr($result->reference, 0, 120)]);

            return $submission;
        });

        if ($paid instanceof Submission) {
            Alerts::paid($paid);

            return 'paid';
        }

        return $paid;
    }

    /**
     * Asks the gateway about checkouts that never reported back (a closed page; the gateway webhooks
     * only reach the store's own checkouts). Runs from the scheduler every five minutes.
     */
    public static function reconcile(int $limit = 50): int
    {
        if (! class_exists(\QalamPayments\Attempt::class)) {
            return 0;
        }

        $settled = 0;
        $attempts = FormAttempt::query()->whereIn('status', ['created', 'pending'])->whereNotNull('remote_id')
            ->where('created_at', '>', now()->subDays(3))->where('created_at', '<', now()->subMinutes(2))
            ->whereIn('submission_id', Submission::query()->whereIn('payment_status', ['pending', 'failed'])->select('id'))
            ->orderBy('id')->limit($limit)->get();

        foreach ($attempts as $attempt) {
            if (Cache::add('qalam-forms:sweep:'.$attempt->id, 1, 600)) {
                $settled += self::verify($attempt) === 'paid' ? 1 : 0;
            }
        }

        return $settled;
    }

    /** The submission's newest open checkouts, each at most every 20 seconds, while the visitor waits on the payment page. */
    public static function check(Submission $submission): void
    {
        $attempts = FormAttempt::query()->where('submission_id', $submission->id)->whereIn('status', ['created', 'pending'])
            ->whereNotNull('remote_id')->where('created_at', '>', now()->subDays(3))->latest('id')->limit(2)->get();

        foreach ($attempts as $attempt) {
            if (Cache::add('qalam-forms:check:'.$attempt->id, 1, 20) && self::verify($attempt) === 'paid') {
                return;
            }
        }
    }

    public static function paidAttempt(Submission $submission): ?FormAttempt
    {
        return FormAttempt::query()->where('submission_id', $submission->id)->where('status', 'paid')->latest('id')->first();
    }

    /** Whether staff can send the money back through the gateway (Moyasar, Tap and HyperPay; Geidea refunds stay in its dashboard). */
    public static function canRefund(Submission $submission): bool
    {
        if ($submission->payment_status !== 'paid' || ! class_exists(\QalamPayments\Attempt::class)) {
            return false;
        }

        $attempt = self::paidAttempt($submission);

        return $attempt !== null && (Payments::provider($attempt->gateway)?->refunds() ?? false);
    }

    /** Refunds the whole payment; true, or the reason the gateway gave. */
    public static function refund(Submission $submission): true|string
    {
        $attempt = self::canRefund($submission) ? self::paidAttempt($submission) : null;
        $provider = $attempt ? Payments::provider($attempt->gateway) : null;

        if (! $attempt || ! $provider || FormAttempt::query()->whereKey($attempt->id)->where('status', 'paid')->update(['status' => 'refunding']) !== 1) {
            return 'unsupported';
        }

        try {
            $error = $provider->refund($attempt);
        } catch (Throwable $e) {
            report($e);
            $error = 'connection';
        }

        if ($error !== null) {
            FormAttempt::query()->whereKey($attempt->id)->update(['status' => 'paid']);

            return $error;
        }

        $attempt->update(['status' => 'refunded']);
        $submission->update(['payment_status' => 'refunded']);

        return true;
    }
}
