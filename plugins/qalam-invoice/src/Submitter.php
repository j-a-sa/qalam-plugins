<?php

namespace QalamInvoice;

use QalamInvoice\Models\Egs;
use QalamInvoice\Models\Invoice;
use QalamInvoice\Models\Submission;
use QalamInvoice\Zatca\Client;
use QalamInvoice\Zatca\Signer;
use Throwable;

final class Submitter
{
    public const MAX_ATTEMPTS = 60;

    public static function submit(Invoice $invoice): Invoice
    {
        if (! $invoice->isIssued() || $invoice->mode !== 'phase2' || ! in_array($invoice->zatca_status, ['pending', 'failed'], true)) {
            return $invoice;
        }

        $egs = $invoice->egs_id ? Egs::query()->find($invoice->egs_id) : null;

        if (! $egs || blank($egs->production_token) || blank($egs->production_secret)) {
            return self::mark($invoice, 'failed', [['type' => 'ERROR', 'code' => 'egs', 'message' => __('qalam-invoice::messages.err_egs')]]);
        }

        $client = new Client((string) $invoice->environment);
        $auth = [(string) $egs->production_token, (string) $egs->production_secret];
        $standard = $invoice->scope === 'standard';
        $action = $standard ? 'clearance' : 'reporting';

        try {
            $response = $standard
                ? $client->clearance($auth, (string) $invoice->xml, (string) $invoice->hash, (string) $invoice->uuid)
                : $client->reporting($auth, (string) $invoice->xml, (string) $invoice->hash, (string) $invoice->uuid);

            if ($standard && $response['status'] === 303) {
                Submission::log($invoice->id, $egs->id, $action, 303, 'redirect', $response['json'] ?? $response['body']);
                $action = 'reporting';
                $response = $client->reporting($auth, (string) $invoice->xml, (string) $invoice->hash, (string) $invoice->uuid);
            }
        } catch (Throwable $e) {
            report($e);
            $response = ['status' => 0, 'json' => null, 'body' => $e->getMessage()];
        }

        return self::handle($invoice, $egs, $action, $response);
    }

    public static function retryPending(): int
    {
        $count = 0;

        Invoice::query()
            ->where('status', 'issued')
            ->where('mode', 'phase2')
            ->whereIn('zatca_status', ['pending', 'failed'])
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn ($q) => $q->where('attempts', '<', 6)->orWhere('updated_at', '<', now()->subMinutes(30)))
            ->orderBy('icv')
            ->limit(50)
            ->get()
            ->each(function (Invoice $invoice) use (&$count) {
                self::submit($invoice);
                $count++;
            });

        return $count;
    }

    private static function handle(Invoice $invoice, Egs $egs, string $action, array $response): Invoice
    {
        $status = (int) $response['status'];
        $json = is_array($response['json']) ? $response['json'] : [];
        $messages = self::messages($json, $response['body'] ?? '');
        $result = $json['clearanceStatus'] ?? $json['reportingStatus'] ?? null;

        Submission::log($invoice->id, $egs->id, $action, $status ?: null, $result ?? ($status ? (string) $status : 'network'), $json ?: ($response['body'] ?? ''));

        if (in_array($status, [200, 202], true) && $result === 'CLEARED') {
            $xml = isset($json['clearedInvoice']) ? base64_decode((string) $json['clearedInvoice'], true) : false;
            $values = ['zatca_status' => 'cleared', 'zatca_messages' => $messages, 'submitted_at' => now()];

            if (is_string($xml) && $xml !== '') {
                $values['xml'] = $xml;
                $values['qr'] = self::qr($xml) ?? $invoice->qr;
            }

            return self::update($invoice, $values);
        }

        if (in_array($status, [200, 202], true) && $result === 'REPORTED') {
            return self::update($invoice, ['zatca_status' => 'reported', 'zatca_messages' => $messages, 'submitted_at' => now()]);
        }

        if ($status === 400 || in_array($result, ['NOT_CLEARED', 'NOT_REPORTED'], true)) {
            return self::update($invoice, ['zatca_status' => 'rejected', 'zatca_messages' => $messages, 'submitted_at' => now()]);
        }

        if ($status === 409 && $action === 'reporting') {
            return self::update($invoice, ['zatca_status' => 'reported', 'zatca_messages' => $messages, 'submitted_at' => now()]);
        }

        if ($status === 409) {
            return self::update($invoice, ['zatca_status' => 'failed', 'zatca_messages' => $messages, 'attempts' => self::MAX_ATTEMPTS]);
        }

        return self::mark($invoice, $status === 401 ? 'failed' : 'pending', $messages ?: [['type' => 'ERROR', 'code' => (string) $status, 'message' => $status === 0 ? __('qalam-invoice::messages.network_error') : 'HTTP '.$status]]);
    }

    private static function mark(Invoice $invoice, string $status, array $messages): Invoice
    {
        return self::update($invoice, [
            'zatca_status' => $status,
            'zatca_messages' => $messages,
            'attempts' => (int) $invoice->attempts + 1,
        ]);
    }

    private static function update(Invoice $invoice, array $values): Invoice
    {
        $invoice->forceFill($values)->save();

        return $invoice;
    }

    public static function messages(array $json, string $body = ''): array
    {
        $out = [];
        $results = $json['validationResults'] ?? [];

        foreach (['errorMessages' => 'ERROR', 'warningMessages' => 'WARNING'] as $key => $type) {
            foreach ((array) ($results[$key] ?? []) as $m) {
                $out[] = ['type' => $type, 'code' => (string) ($m['code'] ?? ''), 'message' => (string) ($m['message'] ?? '')];
            }
        }

        foreach ((array) ($json['errors'] ?? []) as $m) {
            $out[] = ['type' => 'ERROR', 'code' => (string) (is_array($m) ? ($m['code'] ?? '') : ''), 'message' => is_array($m) ? (string) ($m['message'] ?? json_encode($m)) : (string) $m];
        }

        if ($out === [] && isset($json['message'])) {
            $out[] = ['type' => 'ERROR', 'code' => (string) ($json['code'] ?? ''), 'message' => (string) $json['message']];
        }

        if ($out === [] && $json === [] && trim($body) !== '' && ! str_starts_with(trim($body), '{')) {
            $out[] = ['type' => 'ERROR', 'code' => '', 'message' => mb_substr(strip_tags($body), 0, 500)];
        }

        return $out;
    }

    public static function qr(string $xml): ?string
    {
        try {
            $xpath = Signer::xpath(Signer::load($xml));
            $value = trim((string) $xpath->evaluate("string(/*/cac:AdditionalDocumentReference[cbc:ID='QR']/cac:Attachment/cbc:EmbeddedDocumentBinaryObject)"));

            return $value !== '' ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }
}
