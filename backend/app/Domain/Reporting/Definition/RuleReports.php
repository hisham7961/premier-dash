<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

/**
 * The reports whose figures come from approved rules, answered by whatever knows the rules.
 *
 * This module writes, exports and authorises them like any other report, and may not read a rule
 * itself. The binding is made where the two meet.
 */
interface RuleReports
{
    public const VAT_RETURN = 'vat_return';

    public const SALES_TAX = 'sales_tax';

    public const CORPORATE_TAX = 'corporate_tax';

    public const WITHHOLDING_TAX = 'withholding_tax';

    /** @var list<string> */
    public const ALL = [self::VAT_RETURN, self::SALES_TAX, self::CORPORATE_TAX, self::WITHHOLDING_TAX];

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
     * What a file made from it has to name: whose figures they are and which rules they came from.
     *
     * @return array{entity: ?string, rules: ?string}
     */
    public function about(string $report, string $from, string $to, bool $arabic): array;
}
