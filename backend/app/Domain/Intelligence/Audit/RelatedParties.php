<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Who a company is recorded as related to.
 *
 * A port, because the register belongs to the legal module and the ledger is read here. Nothing on
 * this side ever proposes a relationship: a shared surname, address or bank account is not one.
 */
interface RelatedParties
{
    /**
     * Null where nobody has recorded any for this company, which is not the same as there being
     * none. A party on record that no contact in Odoo could be matched to comes back without
     * contacts, so that it is counted and not lost.
     *
     * @return ?list<RelatedParty>
     */
    public function of(int $companyId, string $from, string $to): ?array;
}
