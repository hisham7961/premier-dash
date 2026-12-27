<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Money\Money;

/** What is known of one account in one currency: each kind of balance as the bank tells it, with its day, and what people marked as not to be used. */
final readonly class AccountTold
{
    /**
     * @param  array<string, array{amount: Money, day: string}>  $kinds  the last one told of each: booked, available, pending, reserved, restricted, credit_line
     * @param  list<Marked>  $marked  those that hold today
     * @param  list<Waiting>  $waiting  movements the bank tells as pending, by day and direction
     * @param  bool  $isWithAPayer  a payment company holds it, not a bank: it still has to be paid out
     * @param  ?Money  $availableBefore  what the bank called available on the day of its last booked balance, where it told a newer available since
     */
    public function __construct(public string $currency, public array $kinds, public array $marked = [], public array $waiting = [], public bool $isWithAPayer = false, public ?Money $availableBefore = null) {}

    /** The day the balance itself is of. A hold told on another day does not make it newer. */
    public function day(): ?string
    {
        $days = array_filter([$this->kinds['booked']['day'] ?? null, $this->kinds['available']['day'] ?? null]);

        return $days === [] ? null : max($days);
    }
}
