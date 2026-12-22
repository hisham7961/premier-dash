<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

/**
 * What came of trying one address on one channel, once.
 *
 * `accepted` is as much as a provider can tell us, and it is not called "delivered" for that
 * reason: it took the message and gave a receipt. Nothing after that is known here.
 */
final readonly class DeliveryAttempt
{
    public const ACCEPTED = 'accepted';

    public const QUIET_HOURS = 'quiet_hours';

    public const DEAD_ADDRESS = 'dead_address';

    public const NO_ADDRESS = 'no_address';

    public const NOT_CONFIGURED = 'not_configured';

    public const NOT_PERMITTED = 'not_permitted';

    public const FAILED = 'failed';

    private function __construct(
        public string $outcome,
        public ?string $receipt = null,
        public ?string $detail = null,
        public bool $retryable = false,
    ) {}

    public static function accepted(?string $receipt = null): self
    {
        return new self(self::ACCEPTED, receipt: $receipt === '' ? null : $receipt);
    }

    /** Held back because the person asked not to be disturbed at this hour. Not a delivery. */
    public static function quietHours(): self
    {
        return new self(self::QUIET_HOURS);
    }

    public static function deadAddress(?string $detail = null): self
    {
        return new self(self::DEAD_ADDRESS, detail: $detail);
    }

    public static function noAddress(): self
    {
        return new self(self::NO_ADDRESS);
    }

    public static function notConfigured(): self
    {
        return new self(self::NOT_CONFIGURED);
    }

    public static function notPermitted(): self
    {
        return new self(self::NOT_PERMITTED);
    }

    public static function failed(?string $detail = null, bool $retryable = false): self
    {
        return new self(self::FAILED, detail: $detail, retryable: $retryable);
    }

    public function wasAccepted(): bool
    {
        return $this->outcome === self::ACCEPTED;
    }
}
