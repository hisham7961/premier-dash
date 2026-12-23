<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What one legal entity owes on each tax for each period, as the tax register states it.
 *
 * The register joins the law, the returns and the books, which no module may do by itself, so it is
 * composed outside and handed to the one tool that reads it.
 */
interface TaxesOwed
{
    /**
     * Only from the books this reader holds, and each row says whose books it is from: `book_id` is the
     * company's number, and null where the entity is not on Odoo and keeps its books itself. `kind` says
     * whether a record states that it is owed, or a rule estimates it, or nothing of it is left. A tax
     * whose register is turned off is among them like any other.
     *
     * @return list<array{
     *     book: string, book_ar: string, book_id: ?int, tax: string, label: string, label_ar: string, place: string, place_ar: string,
     *     from: string, to: string, due_on: ?string, duty_id: ?int, filing_id: ?int,
     *     kind: 'recorded_liability'|'estimated_obligation'|'settled_liability', kind_label: string, kind_label_ar: string,
     *     basis: 'assessed'|'filed'|'worked_out'|'not_known', due: Metric, charged: Metric, removed: Metric, paid: Metric, outstanding: Metric,
     * }>
     */
    public function of(LegalEntity $entity, string $from, string $to, User $reader): array;
}
