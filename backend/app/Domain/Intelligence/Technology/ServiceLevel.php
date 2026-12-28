<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What was seen of a service against what was promised of it.
 *
 * Time nobody watched is neither up nor down. So a promise is called kept only where it would be even if all of that time
 * had been down, and broken only where it would be even if all of it had been up. Between the two nothing is said.
 */
final readonly class ServiceLevel
{
    public const string KEPT = 'kept';

    public const string BROKEN = 'broken';

    public const string NOT_KNOWN = 'not_known';

    public const string NOT_PROMISED = 'not_promised';

    /**
     * @param  ?BigDecimal  $seen  of a hundred seconds that were watched, how many it answered; null where nobody watched
     * @param  BigDecimal  $watched  of a hundred seconds there were, how many somebody watched
     * @param  ?int  $allowed  seconds it may be down by the promise
     */
    private function __construct(public string $state, public ?BigDecimal $seen, public BigDecimal $watched, public int $down, public int $unseen, public ?int $allowed) {}

    /**
     * @param  int  $whole  seconds the promise is about
     * @param  int  $watched  of them watched
     * @param  int  $down  of those watched, down
     * @param  ?string  $promised  of a hundred, as the contract says it
     * @param  int  $excused  seconds the contract leaves out, as announced maintenance
     * @param  int  $downExcused  of the seconds down, those that lie in time that is left out
     */
    public static function of(int $whole, int $watched, int $down, ?string $promised, int $excused = 0, int $downExcused = 0): self
    {
        $watched = min($watched, $whole);
        $counted = max(0, $whole - $excused);
        $seen = $watched === 0 ? null : self::share(BigDecimal::of($watched - min($watched, $down)), $watched);
        $down = max(0, $down - $downExcused);
        // Whether time nobody watched lies in what the contract leaves out is not known either, so none of it is taken off.
        $unseen = $whole - $watched;
        $allowed = $promised === null ? null : BigDecimal::of(100)->minus($promised)->multipliedBy($counted)->dividedBy(100, 0, RoundingMode::Down)->toInt();

        return new self(match (true) {
            $allowed === null => self::NOT_PROMISED,
            $whole === 0 => self::NOT_KNOWN,
            $down > $allowed => self::BROKEN,
            $down + $unseen <= $allowed => self::KEPT,
            default => self::NOT_KNOWN,
        }, $seen, self::share(BigDecimal::of($watched), $whole), $down, $unseen, $allowed);
    }

    private static function share(BigDecimal $part, int $whole): BigDecimal
    {
        return $whole === 0 ? BigDecimal::zero() : $part->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::Down);
    }
}
