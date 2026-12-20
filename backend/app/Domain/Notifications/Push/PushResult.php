<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/**
 * What became of one push.
 *
 * `tokenIsDead` is the important one: a push service tells you when a token belongs to an
 * app that has been uninstalled or whose registration has been replaced. Keeping such a
 * token means sending to nothing forever, so the device row is revoked rather than retried.
 */
final readonly class PushResult
{
    private function __construct(
        public string $status,
        public ?string $detail = null,
        public bool $tokenIsDead = false,
        public bool $retryable = false,
    ) {}

    public static function sent(?string $detail = null): self
    {
        return new self('sent', $detail);
    }

    /** No transport is configured, so nothing was sent and nothing is wrong. */
    public static function notConfigured(string $detail): self
    {
        return new self('no_transport', $detail);
    }

    public static function deadToken(string $detail): self
    {
        return new self('dead_token', $detail, tokenIsDead: true);
    }

    public static function failed(string $detail, bool $retryable = false): self
    {
        return new self('failed', $detail, retryable: $retryable);
    }

    public function wasSent(): bool
    {
        return $this->status === 'sent';
    }
}
