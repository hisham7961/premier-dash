<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

/** What one source may take by a verified term of a contract, for the days it speaks for. */
final readonly class AgreedRate
{
    /**
     * @param  int  $source  the marketplace or payment company that takes it
     * @param  'order'|'payment'|'parcel'|'month'  $per
     * @param  bool  $isNet  taken of the price before tax
     * @param  ?string  $until  null where no last day is known
     * @param  string  $where  the contract, as a reader knows it
     */
    public function __construct(public int $term, public int $source, public string $per, public Tariff $tariff, public bool $isNet, public string $from, public ?string $until, public string $where, public string $link) {}

    public function speaksFor(string $from, string $to): bool
    {
        return $this->from <= $from && ($this->until === null || $this->until >= $to);
    }
}
