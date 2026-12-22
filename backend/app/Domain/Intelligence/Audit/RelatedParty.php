<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Somebody recorded as related to a company, as they appear in its Odoo account.
 *
 * `basis` is the relationship somebody recorded, in the words they recorded it in, or in both
 * languages where the record has a word of its own for it. It is what justifies the transaction being
 * listed at all.
 */
final readonly class RelatedParty
{
    /**
     * @param  list<int>  $partnerOdooIds  the contacts it was matched to, in the company's own account
     * @param  string  $from  the first day the relationship is recorded for
     * @param  ?string  $basisAr  null where the relationship is in somebody's own words, which are shown as they are
     * @param  list<int>  $companyIds  the companies of the owner's in the same Odoo account that this party is, where
     *                                 somebody recorded that it is one of their entities
     */
    public function __construct(
        public array $partnerOdooIds,
        public ?string $basis,
        public string $from,
        public ?string $until = null,
        public ?string $basisAr = null,
        public array $companyIds = [],
    ) {}
}
