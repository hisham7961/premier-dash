<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Comparable;

use App\Domain\Money\Money;
use JsonSerializable;

/**
 * Two prices on one basis, or why there is none. What speaks against the comparison without preventing it
 * stands beside it as a limit.
 */
final readonly class PricePair implements JsonSerializable
{
    /**
     * @param  string|null  $basis  `per_100_ml, per_100_g, per_m, per_gb, per_seat, per_piece, per_pack, per_month`, and `per_seat.per_month` where both hold
     * @param  string|null  $percent  how far theirs stands from ours; above nought theirs is dearer
     * @param  list<string>  $why  codes of what prevents it
     * @param  list<string>  $limits  codes of what weakens it
     */
    public function __construct(
        public ?string $basis = null,
        public ?Money $ours = null,
        public ?Money $theirs = null,
        public ?string $percent = null,
        public array $why = [],
        public array $limits = [],
    ) {}

    public function compares(): bool
    {
        return $this->why === [];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}
