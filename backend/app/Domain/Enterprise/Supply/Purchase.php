<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** One order to a supplier, out of the books or told by a source. */
final readonly class Purchase
{
    /**
     * @param  string  $supplier  one for all origins where a link says so
     * @param  ?string  $promisedOn  the day the supplier named; the store has a day of its own
     * @param  ?string  $receivedOn  the day the last of it came, once all of it is here
     * @param  list<array{article: string, name: string, ordered: string, received: ?string, refused: ?string, price: ?string}>  $lines  a price for one piece, less what was taken off, without tax
     * @param  list<array{article: ?string, name: string, total: ?string, came: ?string}>  $uncounted  lines whose pieces nobody can tell, with what they come to and what of that came
     */
    public function __construct(
        public int $company, public string $origin, public string $key, public string $number, public string $supplier, public string $supplierName, public string $state,
        public string $orderedOn, public ?string $promisedOn, public ?string $receivedOn, public ?string $currency, public ?int $termsDays, public array $lines, public ?string $link, public array $uncounted = [],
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

    /**
     * Every article of it once: several lines of one order were bought at one time, at what all their pieces came to
     * together. What has no price is not among them.
     *
     * @return list<array{article: string, name: string, ordered: string, price: string}>
     */
    public function articles(): array
    {
        $by = [];

        foreach ($this->lines as $line) {
            if ($line['price'] === null || ! BigDecimal::of($line['price'])->isPositive() || ! BigDecimal::of($line['ordered'])->isPositive()) {
                continue;
            }

            $was = $by[$line['article']] ?? ['article' => $line['article'], 'name' => $line['name'], 'ordered' => '0', 'price' => $line['price']];
            $pieces = $was['ordered'] === '0' ? $line['ordered'] : (string) BigDecimal::of($was['ordered'])->plus($line['ordered']);
            $by[$line['article']] = ['ordered' => $pieces, 'price' => BigDecimal::of($was['price'])->isEqualTo($line['price']) ? $was['price']
                : (string) BigDecimal::of($was['price'])->multipliedBy($was['ordered'])->plus(BigDecimal::of($line['price'])->multipliedBy($line['ordered']))->dividedBy($pieces, 6, RoundingMode::HalfUp)->strippedOfTrailingZeros()] + $was;
        }

        return array_values($by);
    }

    /** @param  'ordered'|'received'|'refused'  $what  null where no line says it */
    public function pieces(string $what): ?BigDecimal
    {
        $told = array_filter(array_column($this->lines, $what), static fn (?string $one): bool => $one !== null);

        return $told === [] ? null : array_reduce($told, static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero());
    }

    /** What its lines come to, in its own currency; null where one of them has no price. Pieces nobody can tell have one. */
    public function worth(): ?BigDecimal
    {
        if (($this->lines === [] && $this->uncounted === []) || in_array(null, [...array_column($this->lines, 'price'), ...array_column($this->uncounted, 'total')], true)) {
            return null;
        }

        return array_reduce($this->lines, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus(BigDecimal::of((string) $one['price'])->multipliedBy($one['ordered'])), BigDecimal::sum('0', ...array_column($this->uncounted, 'total')));
    }
}
