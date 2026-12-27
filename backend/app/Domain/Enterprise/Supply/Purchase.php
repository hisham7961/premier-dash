<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use Brick\Math\BigDecimal;

/** One order to a supplier, out of the books or told by a source. */
final readonly class Purchase
{
    /**
     * @param  string  $supplier  one for all origins where a link says so
     * @param  ?string  $promisedOn  the day the supplier named; the store has a day of its own
     * @param  ?string  $receivedOn  the day the last of it came, once all of it is here
     * @param  list<array{article: string, name: string, ordered: string, received: ?string, refused: ?string, price: ?string}>  $lines  a price for one piece, less what was taken off, without tax
     */
    public function __construct(
        public int $company, public string $origin, public string $key, public string $number, public string $supplier, public string $supplierName, public string $state,
        public string $orderedOn, public ?string $promisedOn, public ?string $receivedOn, public ?string $currency, public ?int $termsDays, public array $lines, public ?string $link,
    ) {}

    public function isOpen(): bool
    {
        return in_array($this->state, ['ordered', 'partly_received'], true);
    }

    /** One order is late once, however many parts it came in. Null is that no day was promised, or nobody says when it came. */
    public function cameInTime(string $today): ?bool
    {
        return match (true) {
            $this->promisedOn === null || $this->state === 'cancelled' => null,
            $this->state === 'received' => $this->receivedOn === null ? null : $this->receivedOn <= $this->promisedOn,
            $this->isOpen() && $this->promisedOn < $today => false,
            default => null,
        };
    }

    /** @param  'ordered'|'received'|'refused'  $what  null where no line says it */
    public function pieces(string $what): ?BigDecimal
    {
        $told = array_filter(array_column($this->lines, $what), static fn (?string $one): bool => $one !== null);

        return $told === [] ? null : array_reduce($told, static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero());
    }

    /** What its lines come to, in its own currency; null where one of them has no price. */
    public function worth(): ?BigDecimal
    {
        return $this->lines === [] || array_any($this->lines, static fn (array $one): bool => $one['price'] === null) ? null
            : array_reduce($this->lines, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus(BigDecimal::of((string) $one['price'])->multipliedBy($one['ordered'])), BigDecimal::zero());
    }
}
