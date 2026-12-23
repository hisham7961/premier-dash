<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxPosition;

/**
 * What this platform can compute about a legal entity, and over which windows — declared once.
 *
 * {@see RuleInputs} has four sources, and `derived` was the one nothing
 * answered: {@see FactEvidence} reported `nothing_computed_it_yet`
 * for every one of them, so a registration-threshold rule — the thing §10 asks the platform to
 * monitor — read `unknown` for ever. This is the catalogue that closes it.
 *
 * ## Why a derived input has to name its figure
 *
 * A declared input carries a name the pack author chose: `turnover_12m`, `revenue`, `sales`. None
 * of those tells an engine what to add up. A `fact` input names a `LegalFactKey` and a `sale`
 * input names a `SaleAttribute`; a `derived` input names a `derived_key` here, for the same
 * reason — matching on the author's variable name would make a pack's figures depend on its
 * spelling, and the first pack to call its input `revenue` meaning something else would be
 * measured against the wrong number.
 *
 * `derived_key` is **optional**, deliberately. Rules were storable before this catalogue existed,
 * and a validator that newly rejects what it previously stored makes those rows throw rather than
 * answer — which {@see RuleEvaluator} documents as meaning "changed
 * outside the registry". One without a key is answered with a named gap instead: the rule reads
 * `unknown` and a curator is told the rule does not say which figure it means.
 *
 * ## What is here, and what is deliberately not
 *
 * Four figures, each a sum of amounts Odoo posted, each in the entity's own functional currency
 * over companies linked to it with a **verified** link. They are the two sides of trade, each in
 * two readings:
 *
 * | Figure | What it adds | Why both readings exist |
 * |---|---|---|
 * | `turnover` | the untaxed value of posted customer documents | what the business sold |
 * | `taxable_turnover` | the base Odoo's own tax rows were computed on, customer side | only where a tax applied |
 * | `purchases` | the untaxed value of posted supplier documents | what it bought |
 * | `taxable_purchases` | the same base, supplier side | only where a tax applied |
 *
 * The two readings of each side are **not** the same figure and a threshold rule has to say which
 * it means. A VAT registration threshold is usually written against taxable supplies and not
 * against every sale; a different jurisdiction writes it against total turnover. Collapsing them
 * into one "revenue" would decide that question on every pack's behalf, which is exactly the kind
 * of assumption §7 forbids. {@see TaxPosition} publishes the same pair for
 * the same reason, under the names `sales_base` and `taxable_base`.
 *
 * **No profit, no margin, no cost.** Those need a cost basis, and a statutory threshold decided
 * by an inventory valuation this platform estimated is a figure nobody could defend.
 *
 * **No forecast among the figures a rule may read.** R10.13 does project a crossing — against a
 * monthly series of these same figures, folded into each rule's own window — but a projected
 * month is never itself a `DerivedFigure`, so no rule can be written against one. §10 asks for
 * the forecast "only with appropriate assumptions and coverage", and a rule that could read a
 * projection would be deciding a registration obligation from an extrapolation. The projection
 * answers *when might this happen*; a rule answers *what is the case*, and only measurements are
 * admissible there.
 *
 * ## The window is part of the figure
 *
 * "Turnover" is meaningless without one, so a derived input's `period` is read from
 * {@see RuleOutcome::PERIODS} and only the windows that have an unambiguous meaning *on a date*
 * are computed. A rule asking for a window this platform cannot place gets a named gap rather
 * than the nearest window that happens to be implemented.
 */
final class DerivedFigure
{
    /** The untaxed value of posted customer documents: what the business sold. */
    public const TURNOVER = 'turnover';

    /** The base Odoo's own tax rows were computed on, customer side. */
    public const TAXABLE_TURNOVER = 'taxable_turnover';

    /** The untaxed value of posted supplier documents: what the business bought. */
    public const PURCHASES = 'purchases';

    /** The base Odoo's own tax rows were computed on, supplier side. */
    public const TAXABLE_PURCHASES = 'taxable_purchases';

    /**
     * Every figure, with the side of trade it reads and whether it is read from the tax rows.
     *
     * `from_tax_rows` is the whole difference between the two readings of a side: the tax rows
     * exist only where a tax applied, so a sale nobody charged tax on is in `turnover` and not in
     * `taxable_turnover`. A pack choosing between them is choosing what its threshold measures.
     *
     * @return array<string, array{customer: bool, from_tax_rows: bool, label: string, label_ar: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::TURNOVER => [
                'customer' => true,
                'from_tax_rows' => false,
                'label' => 'Turnover',
                'label_ar' => 'إجمالي المبيعات',
            ],
            self::TAXABLE_TURNOVER => [
                'customer' => true,
                'from_tax_rows' => true,
                'label' => 'Taxable turnover',
                'label_ar' => 'المبيعات الخاضعة للضريبة',
            ],
            self::PURCHASES => [
                'customer' => false,
                'from_tax_rows' => false,
                'label' => 'Purchases',
                'label_ar' => 'إجمالي المشتريات',
            ],
            self::TAXABLE_PURCHASES => [
                'customer' => false,
                'from_tax_rows' => true,
                'label' => 'Taxable purchases',
                'label_ar' => 'المشتريات الخاضعة للضريبة',
            ],
        ];
    }

    /**
     * The windows a figure can be measured over, and what each means **on a date**.
     *
     * `RuleOutcome::PERIODS` is the whole vocabulary a pack may write; this is the part of it that
     * has an unambiguous meaning at a point in time. `day` and `half_year` are absent because
     * neither names a window without saying which one, and `per_transaction` is not a window at
     * all. A rule naming one of those is answered with a gap rather than with the nearest window
     * that happens to be implemented. A rolling window of any other length than twelve months is
     * placed the same way and needs no entry of its own.
     *
     * @var list<string>
     */
    public const WINDOWS = [
        'rolling_12_months',
        'calendar_year',
        'fiscal_year',
        'fiscal_half_year',
        'fiscal_quarter',
        'quarter',
        'month',
        'since_inception',
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::catalogue());
    }

    public static function isWindow(string $period): bool
    {
        return in_array($period, self::WINDOWS, true) || RuleOutcome::rollingMonths($period) !== null;
    }

    /**
     * Whether every window this computes is one the rule vocabulary actually offers.
     *
     * A window named here and absent from {@see RuleOutcome::PERIODS} could never appear on a
     * stored rule, so the code computing it would be unreachable — which looks like support and
     * is not. Asserted by `DerivedFigureCoverageTest`.
     */
    public static function windowsAreDeclared(): bool
    {
        return array_diff(self::WINDOWS, RuleOutcome::PERIODS) === [];
    }
}
