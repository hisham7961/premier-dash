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
     * @param  BigDecimal|null  $ownership  the group's share of it at the end of the period, as a percentage
     * @param  BigDecimal  $share  how much of each of its figures is taken in then, as a percentage
     * @param  string  $from  the first day its result is the group's: that of the period, or the day it joined
     * @param  string|null  $joined  the day it joined, in this period or before it. What it had by then was bought, and not earned by the group.
     * @param  list<array{from: string, to: string, ownership: BigDecimal|null, share: BigDecimal}>  $stretches  where the share changed within the period, one after the other
     */
    public function __construct(
        public int $company,
        public string $method,
        public ?BigDecimal $ownership,
        public BigDecimal $share,
        public string $currency,
        public string $from,
        public ?string $joined = null,
        public array $stretches = [],
    ) {}

    /** How much of a company is taken in, by how it is taken in. */
    public static function shareBy(string $method, ?string $ownership): string
    {
        return match ($method) {
            ConsolidationMember::EXCLUDED => '0',
            ConsolidationMember::PROPORTIONATE, ConsolidationMember::EQUITY => (string) $ownership,
            default => '100',
        };
    }

    /** Whether its accounts stand in the lines of the report, and a dealing with it can be taken out of them. */
    public function isInTheLines(): bool
    {
        return in_array($this->method, [ConsolidationMember::FULL, ConsolidationMember::PROPORTIONATE], true);
    }

    /**
     * The days of the report by what was held on them: one stretch, or several where the share changed.
     *
     * @return non-empty-list<array{from: string, to: string, ownership: BigDecimal|null, share: BigDecimal}>
     */
    public function held(string $to): array
    {
        return $this->stretches ?: [['from' => $this->from, 'to' => $to, 'ownership' => $this->ownership, 'share' => $this->share]];
    }

    /** Whether some of what is taken in belongs to somebody else, or did on some day of the period. */
    public function hasOutsideOwners(): bool
    {
        if ($this->method !== ConsolidationMember::FULL) {
            return false;
        }

        foreach ([$this->ownership, ...array_column($this->stretches, 'ownership')] as $ownership) {
            if ($ownership !== null && $ownership->isLessThan(100)) {
                return true;
            }
        }

        return false;
    }

    /** How much of it is taken in on a day of the period, or at the end of it. */
    public function shareOn(?string $day): BigDecimal
    {
        return $this->on($day)['share'] ?? $this->share;
    }

    /** How much of it was the group's on a day of the period. */
    public function ownershipOn(string $day): ?BigDecimal
    {
        return $this->on($day)['ownership'] ?? $this->ownership;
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

    /** @return array{from: string, to: string, ownership: BigDecimal|null, share: BigDecimal}|null */
    private function on(?string $day): ?array
    {
        foreach ($day === null ? [] : $this->stretches as $one) {
            if ($day >= $one['from'] && $day <= $one['to']) {
                return $one;
            }
        }

        return null;
    }
}
