<?php

namespace App\Services\WhatsApp;

use RuntimeException;

class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $metaCode = null, public readonly array $payload = [])
    {
        parent::__construct($message);
    }

    /** Meta error codes worth retrying (rate limits, temporary errors). */
    public function isRetryable(): bool
    {
        return in_array($this->metaCode, ['4', '80007', '130429', '131000', '131016', '133004'], true);
    }
}
