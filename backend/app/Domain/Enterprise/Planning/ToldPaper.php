<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Money\Money;

/** Something that may stand for a commitment told of elsewhere: a bill, an order of the books, a cost that came this month. */
final class ToldPaper
{
    /** What of it stands for nothing yet. */
    public Money $left;

    /** @var list<string> */
    public readonly array $who;

    /**
     * @param  list<?string>  $who  by which names the other side is called
     * @param  ?Money  $withoutTax  the same without tax, where it says so
     * @param  list<string>  $numbers  which orders it names, in small letters
     * @param  ?string  $thing  the supplier, where somebody linked the names of it
     */
    public function __construct(public readonly string $kind, array $who, public readonly string $on, public readonly Money $whole, public readonly ?Money $withoutTax = null, public readonly array $numbers = [], public readonly ?string $thing = null)
    {
        $this->left = $whole;
        $this->who = self::names($who);
    }

    /**
     * @param  list<?string>  $some
     * @return list<string>
     */
    public static function names(array $some): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (?string $one): string => mb_strtolower(trim((string) $one)), $some), static fn (string $one): bool => $one !== '' && $one !== '-')));
    }

    /** @param  list<string>  $names */
    public function isFrom(array $names): bool
    {
        return array_intersect($this->who, $names) !== [];
    }

    public function isOfTheMonth(string $day): bool
    {
        return substr($this->on, 0, 7) === substr($day, 0, 7);
    }

    /** Whether it comes to one of these amounts, with tax or without. */
    public function comesTo(Money ...$some): bool
    {
        return array_any($some, fn (Money $one): bool => array_any(array_filter([$this->whole, $this->withoutTax]), static fn (Money $its): bool => $its->currency === $one->currency && $its->compareTo($one) === 0));
    }
}
