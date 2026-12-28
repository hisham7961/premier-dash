<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

/**
 * What was agreed on purchases or sales, as it is counted: what of them counts, over which days together, and what
 * follows from how much. Everything the words of an agreement leave open is null here and told with the result.
 */
final readonly class Bargain
{
    public const string AMOUNT = 'amount';

    public const string PIECES = 'pieces';

    public const string WHOLE = 'whole';

    public const string ABOVE = 'above';

    public const string BY_ORDER = 'order';

    public const string BY_TERM = 'term';

    public const array BY = [self::BY_ORDER, 'month', 'quarter', 'year', self::BY_TERM];

    public const string NET = 'net';

    public const string GROSS = 'gross';

    /** @var list<Step> */
    public array $steps;

    /**
     * @param  list<Step>  $steps  none where only a least quantity was agreed
     * @param  'amount'|'pieces'  $measure  what a step and the least are counted in
     * @param  'whole'|'above'  $on  whether a step holds for everything, or only for what is above it
     * @param  string  $from  the first day it holds
     * @param  ?string  $to  the last one; null is that none was agreed
     * @param  bool  $yearOfAgreement  a year begins on the day of the agreement and not in January
     * @param  ?bool  $lessReturns  whether what went back is taken off; null where nothing says so
     * @param  ?list<string>  $articles  null is all of them
     * @param  list<string>  $notArticles
     * @param  ?list<string>  $countries
     * @param  ?list<string>  $channels
     */
    public function __construct(
        array $steps, public string $measure, public string $on, public string $by, public ?string $currency, public string $tax, public string $from, public ?string $to = null, public bool $yearOfAgreement = false,
        public ?bool $lessReturns = null, public ?array $articles = null, public array $notArticles = [], public ?array $countries = null, public ?array $channels = null, public ?string $least = null,
    ) {
        usort($steps, static fn (Step $one, Step $other): int => BigDecimal::of($one->from)->compareTo($other->from));
        $this->steps = $steps;
        $why = self::cannotBeWorkedOut($steps, $measure, $on, $by, $currency);
        $why === null || throw new InvalidArgumentException($why);
    }

    /**
     * Why something that was agreed like this has no one result, or null.
     *
     * @param  list<Step>  $steps
     */
    public static function cannotBeWorkedOut(array $steps, string $measure, string $on, string $by, ?string $currency): ?string
    {
        $has = static fn (string $what): bool => array_any($steps, static fn (Step $one): bool => $one->{$what} !== null);

        return match (true) {
            ! in_array($by, self::BY, true) => 'by_what',
            $currency === null && ($measure === self::AMOUNT || $steps !== []) => 'no_currency',
            // Which of the pieces are the ones above, and what those cost, nobody said.
            $on === self::ABOVE && $measure === self::PIECES && $has('percent') => 'percent_above_pieces',
            // So much for each piece from an amount on: the pieces above an amount are not known either.
            $on === self::ABOVE && $measure === self::AMOUNT && $has('each') => 'each_above_amount',
            $on === self::ABOVE && $has('sum') => 'sum_above',
            count(array_unique(array_map(static fn (Step $one): string => (string) BigDecimal::of($one->from)->strippedOfTrailingZeros(), $steps))) !== count($steps) => 'two_steps_alike',
            default => null,
        };
    }
}
