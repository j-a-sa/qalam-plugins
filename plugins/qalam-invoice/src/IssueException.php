<?php

namespace QalamInvoice;

use RuntimeException;

class IssueException extends RuntimeException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(', ', $errors));
    }

    public function messages(): array
    {
        return array_map(fn (string $key) => str_starts_with($key, 'err_business:')
            ? \QalamInvoice\Support\Seller::missingMessage(explode(',', substr($key, 13)))
            : (string) __('qalam-invoice::messages.'.$key), $this->errors);
    }
}
