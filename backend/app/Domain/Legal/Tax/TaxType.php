<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/**
 * Which tax a rate rule states a rate for — V4 §10.
 *
 * ## The latent defect this exists to close
 *
 * `TaxPosition::ratesInForce()` asks `RulesInForce` for every rule of
 * kind `rate` in force in the jurisdiction, and treats each one whose outcome is a percentage as a
 * rate on sales. That was correct while sales tax was the only tax modelled, and it becomes wrong
 * the moment this file exists: the first withholding rate a curator approves would be swept into
 * the sales-tax estimate and applied to the sale base, producing an estimate that is simply
 * larger than the law asks for, with every rule version cited correctly underneath it.
 *
 * Nobody would have caught it from the figure. A sales-tax estimate 5% too high over a quarter is
 * not an obviously wrong number — it is a number somebody reconciles for an afternoon.
 *
 * So a rate rule now says which tax it is about, and every reader asks for the one it means.
 *
 * ## Where the answer comes from
 *
 * The rule version's own `outcome.tax`, falling back to the rule key's second segment — a pack
 * written before this field existed keys its rules `tax.vat.standard_rate`, and reading `vat` out
 * of that is recovering what the curator already said rather than guessing. A rule that says
 * neither is `UNKNOWN`, and an unknown tax is **excluded from every estimate** rather than
 * assumed to be the sales tax: a wrong exclusion understates by a rule, and a wrong inclusion
 * overstates by a whole tax.
 *
 * ## What each tax is measured on, and whether this platform can see it
 *
 * This is the part that decides what {@see OtherTaxPosition} can honestly answer. The Odoo mirror
 * holds invoices, invoice lines, invoice taxes, partners, purchase orders and inventory
 * movements. It holds no employees, no payroll runs, no landed costs and no tariff codes.
 *
 * | Tax | Measured on | In the mirror? |
 * |---|---|---|
 * | `vat` | sales, and the tax rows against them | yes — {@see TaxPosition} |
 * | `sales_tax` | sales, by the place each was made to | yes, where the customer's place is recorded — {@see SalesTaxByPlace} |
 * | `gst` | as `vat`, where the law calls it that | yes |
 * | `digital_services` | services supplied over a network, where the customer is | only for sales somebody has classified and placed — {@see DigitalServices} |
 * | `withholding` | amounts payable to non-resident suppliers | partly — supplier invoices exist and `partners.country_code` says where a supplier is, where it is recorded |
 * | `payroll` | wages, by employee | **no** — no employee or payroll table is mirrored |
 * | `customs` | the customs value of imports, by tariff code | **no** — movements record quantity, not customs value, and no tariff code is held |
 * | `corporate_income` | taxable profit | for one set of books at a time — {@see CorporateTaxComputation}, from the accounting profit and the adjustments approved rules make to it |
 *
 * The `no` rows are not a gap to be filled with an approximation. Inferring a payroll base from a
 * wage expense account would be reading an accounting entry as a commercial fact, which §35 forbids
 * in as many words, and inferring a customs value from an inventory movement would be inventing a
 * figure the owner explicitly said not to invent. They answer unavailable, by name, for as long as
 * the mirror cannot see them.
 */
final class TaxType
{
    /** Tax on sales. The one {@see TaxPosition} answers. */
    public const VAT = 'vat';

    /**
     * Tax on a sale charged by the place it is made to, as some states and provinces do.
     *
     * Not another name for {@see self::VAT}. Nothing is recovered on purchases, several places can
     * each charge their own on one sale, and a country has one regime or the other: which it is
     * comes from what its approved rules state a rate for.
     */
    public const SALES = 'sales_tax';

    /**
     * Tax on value added under the name some countries give it: goods and services tax.
     *
     * Charged on a sale and recovered on a purchase as {@see self::VAT} is, and worked out by the
     * same code. A name of its own because a return is filed under the name its law uses.
     */
    public const GST = 'gst';

    /** Tax deducted at source from an amount payable to somebody else. */
    public const WITHHOLDING = 'withholding';

    /** Tax and contributions on wages. */
    public const PAYROLL = 'payroll';

    /** Duty on goods crossing a border. */
    public const CUSTOMS = 'customs';

    /** Tax on certain services supplied over a network, charged where the customer is. */
    public const DIGITAL_SERVICES = 'digital_services';

    /** Tax on a business's profit for a year. The one a loss can be set against. */
    public const CORPORATE_INCOME = 'corporate_income';

    /**
     * A rate rule that says which tax it is about, and whose key does not say either.
     *
     * Not a tax. A rate the platform cannot attribute is a rate it does not apply.
     */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const ALL = [
        self::VAT,
        self::GST,
        self::SALES,
        self::WITHHOLDING,
        self::DIGITAL_SERVICES,
        self::PAYROLL,
        self::CUSTOMS,
        self::CORPORATE_INCOME,
    ];

    /** The two names of a tax on value added. A country uses one of them. */
    public const VALUE_ADDED = [self::VAT, self::GST];

    /** The taxes charged on what a business sells, each with a position of its own. */
    public const ON_SALES = [self::VAT, self::GST, self::SALES];

    /**
     * The taxes this platform can state an estimate for at all.
     *
     * Payroll, customs and corporate income are absent, and that is the honest list rather than an
     * incomplete one: see the table in this class's own docblock for why.
     *
     * @var list<string>
     */
    public const ESTIMABLE = [self::VAT, self::GST, self::SALES, self::WITHHOLDING, self::DIGITAL_SERVICES];

    /**
     * The taxes charged on a result that can come out below nought.
     *
     * Only these have a loss to carry. A quarter with little output tax is not a loss a later
     * quarter may absorb, and a schedule that accepted one would carry a relief no law offers.
     *
     * @var list<string>
     */
    public const BEARS_LOSSES = [self::CORPORATE_INCOME];

    /**
     * Which tax this rule version states a rate for.
     *
     * @param  array<string, mixed>  $outcome  the rule version's outcome
     * @param  string  $key  the rule's dotted key
     */
    public static function of(array $outcome, string $key): string
    {
        $stated = $outcome['tax'] ?? null;

        if (is_string($stated) && in_array($stated, self::ALL, true)) {
            return $stated;
        }

        // A stated tax this platform does not know is UNKNOWN rather than an error: a pack may
        // name a tax a later version of this code will understand, and until it does, excluding
        // that rate is the conservative half of the mistake.
        if (is_string($stated) && trim($stated) !== '') {
            return self::UNKNOWN;
        }

        $segments = explode('.', $key);

        /*
         * Two conventions are in use and both are recovering what the curator already said rather
         * than guessing.
         *
         * `vat.standard` — the tax is the first segment. This is what the packs and fixtures in
         * this repository write, and it is the one that matters: a rule already in force must not
         * stop being attributed because this class was added after it.
         *
         * `tax.vat.standard_rate` — the tax is the second segment, under a `tax` root. Read only
         * under that root, so that `filing.vat.monthly` is not mined for a tax type it is not
         * claiming.
         */
        if (in_array($segments[0], self::ALL, true)) {
            return $segments[0];
        }

        if (count($segments) >= 2 && $segments[0] === 'tax' && in_array($segments[1], self::ALL, true)) {
            return $segments[1];
        }

        return self::UNKNOWN;
    }

    /**
     * Whether this platform can state an estimate for `$tax` at all.
     */
    public static function isEstimable(string $tax): bool
    {
        return in_array($tax, self::ESTIMABLE, true);
    }

    /** Whether a result below nought for `$tax` is a loss a later period may absorb. */
    public static function bearsLosses(string $tax): bool
    {
        return in_array($tax, self::BEARS_LOSSES, true);
    }

    /**
     * Why a tax cannot be estimated, for the payload that has to say so.
     *
     * `source` names the record that would have to exist, where that is what is missing.
     *
     * @return array{reason: string, reason_ar: string, source: string|null, source_ar: string|null}|null null when it can be
     */
    public static function whyNotEstimable(string $tax): ?array
    {
        return match ($tax) {
            self::PAYROLL => [
                'reason' => 'No payroll source is connected: there are no employee or payroll records '
                    .'here, so there is no wage base to measure payroll tax on. Salaries in the ledger '
                    .'are an accounting entry and not a payroll record. Whether tax is owed on them, '
                    .'and how much, is not known here. It is not nought.',
                'reason_ar' => 'لا يوجد مصدر رواتب متصل: لا سجلات موظفين هنا ولا سجلات رواتب، فلا يوجد '
                    .'وعاء أجور تُقاس عليه ضريبة الرواتب. والرواتب في دفتر الأستاذ قيد محاسبي لا سجل '
                    .'رواتب. ولا يُعرف هنا هل تُستحق عليها ضريبة ولا كم تبلغ، وليس ذلك صفراً.',
                'source' => 'Payroll records',
                'source_ar' => 'سجلات الرواتب',
            ],
            self::CUSTOMS => [
                'reason' => 'No import declarations are read here, so there is no customs value and no '
                    .'tariff code to charge duty on. A stock movement records how much came in, not '
                    .'the value duty is charged on. The duty is not known here. It is not nought.',
                'reason_ar' => 'لا تُقرأ هنا بيانات الاستيراد الجمركية، فلا توجد قيمة جمركية ولا بند تعريفي '
                    .'تُحتسب عليه الرسوم. وحركة المخزون تسجّل الكمية الواردة لا القيمة التي تُحتسب '
                    .'عليها الرسوم. فالرسوم غير معروفة هنا، وليست صفراً.',
                'source' => 'Import declarations',
                'source_ar' => 'بيانات الاستيراد الجمركية',
            ],
            self::CORPORATE_INCOME => [
                'reason' => 'Income tax is charged on taxable profit, which is accounting profit '
                    .'after the adjustments the law makes to it. It is worked out for one set of books '
                    .'at a time, and accounting profit on its own would be a different figure.',
                'reason_ar' => 'تُحتسب ضريبة الدخل على الربح الخاضع للضريبة، وهو الربح المحاسبي بعد '
                    .'التعديلات التي يجريها عليه القانون. وتُحتسب لكل مجموعة دفاتر على حدة، '
                    .'والربح المحاسبي وحده رقم مختلف.',
                'source' => null,
                'source_ar' => null,
            ],
            default => null,
        };
    }
}
