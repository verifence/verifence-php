<?php

namespace Verifence;

/** Thrown on HTTP 429 — the plan's monthly check quota is spent. */
class QuotaExceededException extends VerifenceException
{
    /** ISO-8601 timestamp of when the quota resets, if provided. */
    public function resetsAt(): ?string
    {
        return $this->body['resets_at'] ?? null;
    }
}
