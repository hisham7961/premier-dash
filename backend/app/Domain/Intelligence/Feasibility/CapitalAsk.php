<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;

/** One need for capital, as it is put into an order beside others. */
final readonly class CapitalAsk
{
    /**
     * @param  Metric  $need  in the currency it was planned in
     * @param  Metric|null  $most  the same where it goes worse, or null where nobody said
     * @param  int|null  $companyId  whose rates turn it into another currency
     * @param  string|null  $score  out of 100, the higher the sooner; one without comes after those with
     * @param  list<int>  $after  what has to be there before it
     * @param  list<int>  $notBeside  what it cannot stand beside
     * @param  list<int>  $sameAs  the same investment under another number
     */
    public function __construct(
        public int $key,
        public Metric $need,
        public ?Metric $most = null,
        public ?int $companyId = null,
        public ?string $score = null,
        public ?string $from = null,
        public array $after = [],
        public array $notBeside = [],
        public array $sameAs = [],
        public bool $isBlocked = false,
    ) {}
}
