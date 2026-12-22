<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

/** The reports whose figures come from approved rules, answered by whatever knows the rules. */
interface RuleReports extends LegalReports
{
    public const VAT_RETURN = 'vat_return';

    public const SALES_TAX = 'sales_tax';

    public const CORPORATE_TAX = 'corporate_tax';

    public const WITHHOLDING_TAX = 'withholding_tax';

    /** @var list<string> */
    public const ALL = [self::VAT_RETURN, self::SALES_TAX, self::CORPORATE_TAX, self::WITHHOLDING_TAX];
}
