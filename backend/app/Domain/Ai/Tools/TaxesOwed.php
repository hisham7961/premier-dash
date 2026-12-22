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
     * Only from the books this reader holds, and each row says whose books it is from.
     *
     * @return list<array{
     *     book: string, book_id: int, tax: string, label: string, label_ar: string, place: string, place_ar: string,
     *     from: string, to: string, due_on: ?string, duty_id: ?int, filing_id: ?int,
     *     basis: 'filed'|'worked_out'|'not_known', due: Metric, paid: Metric, outstanding: Metric,
     * }>
     */
    public function of(LegalEntity $entity, string $from, string $to, User $reader): array;
}
