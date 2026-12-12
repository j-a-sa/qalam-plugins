<?php

namespace QalamForms\Http;

use App\Http\Controllers\FrontendController;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use QalamForms\Locales;
use QalamForms\Models\Submission;
use QalamForms\Payments\Checkout;
use QalamForms\Payments\FormAttempt;
use QalamForms\Payments\PayOrder;
use QalamForms\Payments\Payments;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The visitor's side of a paid form: the link to the gateway, the address the gateway sends the visitor
 * back to, and the page that confirms the payment or offers to try again.
 */
class PaymentController
{
    private const MAX_ATTEMPTS_PER_HOUR = 10;

    public function pay(Request $request, int $submission): Response
    {
        $record = $this->find($request, $submission);

        if (! $record) {
            return app(FrontendController::class)->notFound();
        }

        $result = self::resultUrl($record);
        $provider = Payments::provider();

        if (in_array($record->payment_status, ['paid', 'refunded'], true) || ! $provider || (int) $record->amount < $provider->minimum()) {
            return redirect()->to($result);
        }

        $order = PayOrder::for($record, $result);
        $brands = $provider->brands();
        $brand = null;

        if ($brands !== []) {
            $asked = $request->query('brand');
            $brand = is_string($asked) && isset($brands[$asked]) ? $asked : (count($brands) === 1 ? (string) array_key_first($brands) : null);

            if ($brand === null) {
                return response(view('qalam-payments::choose', [
                    'order' => $order,
                    'amount' => Payments::format((int) $record->amount),
                    'choices' => array_map(fn (string $key) => ['label' => __('qalam-payments::messages.brand_'.$key), 'url' => $request->fullUrlWithQuery(['brand' => $key])], array_keys($brands)),
                ]));
            }
        }

        try {
            $attempt = Cache::lock('qalam-forms:pay:'.$record->id, 30)->block(20, fn () => $this->attempt($record, $order, $provider, $brand));
        } catch (LockTimeoutException) {
            $attempt = null;
        }

        if (! $attempt instanceof FormAttempt) {
            return response(view('qalam-payments::error', ['order' => $order]), $attempt === 'busy' ? 429 : 502);
        }

        $page = $provider->page($attempt, $order);

        return $page !== null ? response($page) : redirect()->away((string) $attempt->url);
    }

    /** An open checkout from the last few minutes, or a new one. Returns 'busy' after too many tries for one submission. */
    private function attempt(Submission $record, PayOrder $order, object $provider, ?string $brand): FormAttempt|string|null
    {
        $open = FormAttempt::query()->where('submission_id', $record->id)->where('gateway', $provider->id())->where('brand', $brand)->whereIn('status', ['created', 'pending'])
            ->where('amount', (int) $record->amount)->whereNotNull('remote_id')->where('created_at', '>', now()->subMinutes($provider->lifetime()))->latest('id')->first();

        if ($open) {
            return $open;
        }

        if (FormAttempt::query()->where('submission_id', $record->id)->where('created_at', '>', now()->subHour())->count() >= self::MAX_ATTEMPTS_PER_HOUR) {
            return 'busy';
        }

        $attempt = FormAttempt::query()->create([
            'uuid' => (string) Str::uuid(),
            'submission_id' => $record->id,
            'gateway' => $provider->id(),
            'brand' => $brand,
            'amount' => (int) $record->amount,
            'currency' => (string) $record->currency,
        ]);

        Submission::query()->whereKey($record->id)->where('payment_status', 'failed')->update(['payment_status' => 'pending']);

        try {
            $provider->create($attempt, $order);
        } catch (Throwable $e) {
            $attempt->update(['status' => 'failed']);
            Log::warning('Form payment could not start', ['gateway' => $provider->id(), 'submission' => $record->id, 'error' => $e->getMessage()]);

            return null;
        }

        return $attempt;
    }

    /** Where the gateway sends the visitor back. The state always comes from the gateway itself, never from the address. */
    public function back(Request $request, string $uuid): Response
    {
        $attempt = class_exists(\QalamPayments\Attempt::class) ? FormAttempt::query()->where('uuid', $uuid)->first() : null;
        $record = $attempt ? Submission::query()->find($attempt->submission_id) : null;

        if (! $attempt || ! $record) {
            FrontendController::bootLocale();

            return app(FrontendController::class)->notFound();
        }

        $hint = $request->query('order');
        Checkout::verify($attempt, ['order' => is_string($hint) ? $hint : '']);

        return redirect()->to(self::resultUrl($record));
    }

    /** The confirmation after payment, or the reason it did not go through with a link to try again. */
    public function result(Request $request, int $submission): Response
    {
        $record = $this->find($request, $submission);

        if (! $record) {
            return app(FrontendController::class)->notFound();
        }

        if ($record->payment_status === 'pending' && class_exists(\QalamPayments\Attempt::class)) {
            Checkout::check($record);
            $record->refresh();
        }

        $form = $record->form;
        $paid = in_array($record->payment_status, ['paid', 'refunded'], true);
        $redirect = $paid ? SubmitController::safeTarget((string) $form?->redirect_url) : null;

        if ($redirect !== null) {
            return redirect()->to($redirect);
        }

        return response(view('qalam-forms::payment', [
            'form' => $form,
            'submission' => $record,
            'paid' => $paid,
            'message' => $paid ? (string) $form?->successMessage() : __('qalam-forms::messages.payment_'.($record->payment_status === 'failed' ? 'failed' : 'pending')),
            'amount' => Payments::format((int) $record->amount),
            'retry' => $paid || ! Payments::available() ? null : route('qalam-forms.pay', ['submission' => $record->id, 't' => $record->token]),
            'back' => SubmitController::safeTarget((string) $record->page_url) ?? url('/'),
            'dir' => qalam_dir(),
        ]));
    }

    public static function resultUrl(Submission $submission): string
    {
        return route('qalam-forms.payment', ['submission' => $submission->id, 't' => $submission->token]);
    }

    private function find(Request $request, int $id): ?Submission
    {
        FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $record = Submission::query()->find($id);
        $token = $request->query('t');

        if (! $record || $record->payment_status === null || ! is_string($token) || ! hash_equals((string) $record->token, $token)) {
            return null;
        }

        if (is_string($record->locale) && Locales::exists($record->locale)) {
            app()->setLocale($record->locale);
        }

        return $record;
    }
}
