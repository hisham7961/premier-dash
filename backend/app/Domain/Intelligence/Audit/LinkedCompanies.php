<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Which companies may be set beside one another, and which of their documents are one transaction.
 *
 * A port, because the legal module holds both answers and the ledger is read here. Two companies are
 * not compared because they share an Odoo account, an owner or a name. They are compared because they
 * keep the books of one legal entity, or because somebody approved a link between the two entities
 * they belong to.
 */
interface LinkedCompanies
{
    /**
     * Those of these companies that may be set beside this one now.
     *
     * Asked at every reading and not only when something is written, so that a link taken back closes
     * at once what was found through it.
     *
     * @param  list<int>  $others
     * @return list<int>
     */
    public function joinedTo(int $companyId, array $others): array;

    /**
     * The documents somebody has said are the two ends of one transaction between two companies.
     *
     * @return array<int, int> an invoice of the first company => the other's
     */
    public function paired(int $companyId, int $otherId): array;

    /**
     * Which of their documents answers each of ours, by the rules the two ledgers are compared by
     * wherever else they are set side by side. It reads nothing.
     *
     * @param  array<int, object{record_id: int, name: ?string, ref: ?string, on_date: string, type: string, state: string, currency: string, total: string, untaxed: ?string}>  $ours
     * @param  array<int, object{record_id: int, name: ?string, ref: ?string, on_date: string, type: string, state: string, currency: string, total: string, untaxed: ?string}>  $theirs
     * @param  array<int, int>  $paired  as {@see self::paired()} gives them
     * @return array<int, ?int> our record => theirs, or null where several could be it. One that nothing answers is not in the list
     */
    public function answers(array $ours, array $theirs, array $paired): array;
}
