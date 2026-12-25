<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

/**
 * What something costs or may cost: money in one currency, tokens, pages read outside, calls and seconds. Null is
 * not known, or not limited where it says what is left. Nothing of it is nought unless it was counted.
 */
final readonly class Amounts
{
    public function __construct(
        public ?string $money = null,
        public ?string $currency = null,
        public ?int $tokens = null,
        public ?int $pages = null,
        public ?int $calls = null,
        public ?int $seconds = null,
    ) {
        if ($money !== null && ($currency === null || ! is_numeric($money))) {
            throw new InvalidArgumentException('An amount of money has a currency.');
        }
    }

    /** Work that asks no model and reads no page outside. */
    public static function nothing(): self
    {
        return new self(null, null, 0, 0, 0);
    }

    /** Whether it is known that nothing is paid for it. Time alone costs nothing. */
    public function isFree(): bool
    {
        return ($this->money === null || BigDecimal::of($this->money)->isZero()) && $this->tokens === 0 && $this->pages === 0 && $this->calls === 0;
    }
}
