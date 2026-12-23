<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationMember;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** One company as it is taken into one report. */
final readonly class Taken
{
    /**
     * @param  BigDecimal  $share  how much of each of its figures is taken in, as a percentage
     * @param  string  $from  the first day its result is the group's: that of the period, or the day it joined
     */
    public function __construct(
        public int $company,
        public string $method,
        public ?BigDecimal $ownership,
        public BigDecimal $share,
        public string $currency,
        public string $from,
    ) {}

    /** Whether its accounts stand in the lines of the report, and a dealing with it can be taken out of them. */
    public function isInTheLines(): bool
    {
        return in_array($this->method, [ConsolidationMember::FULL, ConsolidationMember::PROPORTIONATE], true);
    }

    /** Whether some of what is taken in belongs to somebody else. */
    public function hasOutsideOwners(): bool
    {
        return $this->method === ConsolidationMember::FULL && $this->ownership !== null && $this->ownership->isLessThan(100);
    }

    /** The share as a number to multiply by. It has eight places and none are lost. */
    public function factor(): BigDecimal
    {
        return self::ofHundred($this->share);
    }

    public static function ofHundred(BigDecimal $percent): BigDecimal
    {
        return $percent->dividedBy(100, 8, RoundingMode::HalfUp);
    }
}
