<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Somebody recorded as related to a company, as they appear in its Odoo account.
 *
 * `basis` is the relationship somebody recorded, in the words they recorded it in. It is what
 * justifies the transaction being listed at all, so there is no related party without one.
 */
final readonly class RelatedParty
{
    /**
     * @param  list<int>  $partnerOdooIds  the contacts it was matched to, in the company's own account
     * @param  string  $from  the first day the relationship is recorded for
     */
    public function __construct(
        public array $partnerOdooIds,
        public ?string $basis,
        public string $from,
        public ?string $until = null,
    ) {}
}
