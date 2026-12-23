<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

/**
 * The reports that are answered from the legal record.
 *
 * This module writes, exports and authorises them like any other report, and may not read what they
 * are made of. The binding is made where the two meet.
 */
interface LegalReports
{
    /** What was done with the parties somebody declared as related. */
    public const RELATED_PARTY = 'related_party';

    /** Why the prices of those dealings are ones a stranger would have paid. */
    public const TRANSFER_PRICING = 'transfer_pricing';

    /** The registers of the Legal Center, as they stand now. */
    public const DUTIES = 'legal_duties';

    public const LICENCES = 'legal_licences';

    public const FILINGS = 'legal_filings';

    public const CASES = 'legal_cases';

    /** The rule versions the open duties rest on. */
    public const RULES = 'legal_rules';

    /** Whether a report is one that is answered here. */
    public function answers(string $report): bool;

    /**
     * Why no company in scope can be answered for these days, or null where one can.
     *
     * One company that cannot is not this: the report answers for the others and says why on a line
     * of its own.
     *
     * @return array{available: false, missing: list<string>, reason: string, reason_ar: string}|null
     */
    public function unmet(string $report, string $from, string $to): ?array;

    /**
     * One company after another, each on its own. Nothing here is added across companies.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $report, string $from, string $to): array;

    /**
     * What a file made from it has to name, whose figures they are and which rules they came from,
     * and what is asked again of whoever opens that file later: that they still hold these legal
     * entities, the permissions some of its cells needed beyond the report's own, and that they may see
     * the tax numbers of the entities whose numbers are in it.
     *
     * @return array{entity: ?string, rules: ?string, legal_entity_ids: list<int>, relies_on: list<string>, tax_numbers_of?: list<int>}
     */
    public function about(string $report, string $from, string $to, bool $arabic): array;
}
