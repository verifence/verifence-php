<?php

namespace Verifence;

/** Thrown for any non-2xx response (bad request, auth, quota) or transport error. */
class VerifenceException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly ?array $body = null,
    ) {
        parent::__construct($message);
    }
}
