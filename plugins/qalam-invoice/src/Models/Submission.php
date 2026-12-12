<?php

namespace QalamInvoice\Models;

use Illuminate\Database\Eloquent\Model;

class Submission extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qalam_invoice_submissions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['response' => 'array', 'http_status' => 'integer'];
    }

    public static function log(?int $invoiceId, ?int $egsId, string $action, ?int $status, ?string $result, mixed $response): self
    {
        return static::query()->create([
            'invoice_id' => $invoiceId,
            'egs_id' => $egsId,
            'action' => $action,
            'http_status' => $status,
            'result' => $result,
            'response' => is_array($response) ? $response : ['body' => mb_substr((string) $response, 0, 4000)],
        ]);
    }
}
