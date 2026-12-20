<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * An AI request that did not produce an answer, carrying which failure it was.
 *
 * The message is for a log; `failure` is what the application acts on and what a screen
 * translates. The gateway's own message is kept only after redaction, because it can quote
 * the request — and the request can quote the owner's business.
 */
final class AiGatewayException extends \RuntimeException
{
    public function __construct(
        public readonly string $failure,
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    /** @return array{en: string, ar: string} */
    public function describe(): array
    {
        return AiFailure::describe($this->failure);
    }

    public function worthRetrying(): bool
    {
        return AiFailure::worthRetrying($this->failure);
    }
}
