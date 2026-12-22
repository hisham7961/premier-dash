<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Which approved rate a sale falls under — M4b, and the piece {@see TaxPosition} was written
 * around the absence of.
 *
 * A jurisdiction states several rates: standard, reduced, zero. M4a could estimate tax only where
 * exactly one was in force, because picking between several would have been a guess and a guessed
 * tax liability is the most dangerous figure this product could print. This decides between them
 * the only way that is not a guess: by evaluating **each rate rule's own approved applicability
 * expression** against what the mirror records about the sale.
 *
 * ## The unit of decision is a group of identical sales, not a line
 *
 * Two lines that look the same to every rule in the pack get the same answer, so they are asked
 * once. The group key is built from exactly the attributes the pack's rules actually read — if no
 * rule asks about the product reference, lines are not split by it — which keeps the number of
 * questions proportional to the pack's complexity rather than to the number of invoices. It also
 * makes the answer publishable: "these 412 lines all look alike to the rules, and here is the
 * trace" is a sentence a curator can act on, where 412 identical traces is not.
 *
 * ## Three ways not to decide, and all three are kept apart
 *
 * - **No rule said yes.** The pack states rates and none of them covers these goods. The base is
 *   unclassified and the reason names it.
 * - **Several rules said yes with different rates.** Not resolved by precedence, by order, or by
 *   taking the highest. A pack whose standard rate and reduced rate both match the same goods is
 *   a pack with a defect, and the remedy is the curator's: write the standard rate to exclude
 *   what the reduced rate covers. Resolving it here would be this platform deciding tax law by
 *   the order rows came back in. **Several rules that agree on the rate are not ambiguous** —
 *   whichever applies, the figure is the same — so that case decides, and says which rules agreed.
 * - **A rule could not answer.** Odoo records no category for the product, or the rule reads a
 *   fact nobody recorded. §9: unknown is never converted to not-applicable, so the group is
 *   unclassified and the gap travels with it, named per rule and per input. That holds when another
 *   rule did say yes: goods at a standard rate that may also be zero-rated are not settled at the
 *   standard one. A rule that could not answer and states the *same* rate changes nothing.
 *
 * ## Why the base is the line's own subtotal
 *
 * {@see TaxPosition}'s `taxable_base` is read from `invoice_taxes` — the base Odoo's own tax rows
 * were computed on, which exists only where a tax applied. A rate decision must cover the sale
 * whether or not a tax was charged on it: a line that should have borne the standard rate and
 * bore nothing is exactly the discrepancy this engine exists to surface, and it has no
 * `invoice_taxes` row at all. So the base here is `invoice_items.price_subtotal`, over the
 * commercial lines only — `display_type` narrowed as §13's P1 established, because a cost-of-sale
 * posting carries the product of the sale it costs and would otherwise be classified and taxed as
 * a second sale of the same goods.
 */
final class RateDecision
{
    /**
     * How many distinct sale shapes one period may have before the answer is refused.
     *
     * A pack whose rules read the product reference makes every article its own group, and a
     * catalogue of ten thousand articles would have this evaluating ten thousand rule trees per
     * rate. Refused with a reason rather than run: a request that takes four minutes and a figure
     * nobody waits for are the same outcome, and only one of them says so.
     */
    public const MAX_SIGNATURES = 2000;

    /** The group decided on a single rate. */
    public const DECIDED = 'decided';

    /** The pack states rates and none covers these goods. */
    public const NO_RULE_APPLIES = 'no_rule_applies';

    /** More than one rate applies and they do not agree. */
    public const SEVERAL_RATES_APPLY = 'several_rates_apply';

    /** A rule could not answer, so no rate is settled either way. */
    public const NOT_SETTLED = 'not_settled';

    /**
     * @param  int  $maxSignatures  overridable so the refusal above can be driven by a test rather
     *                              than merely described by one. A guard nothing exercises is a
     *                              guard nobody has seen work, and the only other way to reach
     *                              this one is to write {@see self::MAX_SIGNATURES} distinct
     *                              products — which proves the same thing a hundred times slower.
     */
    public function __construct(
        private readonly ?CurrencyConverter $converter = null,
        private readonly int $maxSignatures = self::MAX_SIGNATURES,
    ) {}

    /**
     * Classify a period's sales against these approved rate rules.
     *
     * Every sale comes back, whatever could be settled about it. With no rate in force they are one
     * group that no rate covers, and where there are too many kinds to classify their total is still
     * stated: an empty answer would be read as a period in which nothing was sold.
     *
     * @param  list<int>  $companies  verified companies only; the caller decides which
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $rules  rate rules in force, from `RulesInForce`
     * @param  array<string, list<string>>  $contested  the rates that versions of one rule state
     *                                                  where two of them claim these dates and
     *                                                  neither replaced the other, by rule key
     * @param  (Closure(Builder): mixed)|null  $only  which of those sales, where the tax is charged by
     *                                                place: `pa` is the customer on the document
     * @return array{
     *     groups: list<array<string, mixed>>,
     *     attributes_read: list<string>,
     *     signatures: int,
     *     sales: ?Metric,
     *     summed: ?MoneySum,
     *     problem: ?string,
     *     problem_ar: ?string,
     * }
     */
    public function over(array $companies, string $from, string $to, array $rules, ?string $currency, array $contested = [], ?Closure $only = null): array
    {
        $rates = $this->ratesAmong($rules);
        [$noRate, $noRateAr] = $rates === [] && $contested === []
            ? ['No approved rule states a percentage rate for these dates.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة مئوية لهذه التواريخ.']
            : [null, null];

        if ($companies === [] || $currency === null) {
            return [
                'groups' => [],
                'attributes_read' => [],
                'signatures' => 0,
                'sales' => null,
                'summed' => null,
                'problem' => $noRate,
                'problem_ar' => $noRateAr,
            ];
        }

        $attributes = $this->attributesRead($rates);
        $sales = $this->salesBy($attributes, $companies, $from, $to, $only);
        $summed = $this->summed(array_merge(...array_column($sales, 'rows')), $currency);
        $answer = [
            'groups' => [],
            'attributes_read' => $attributes,
            'signatures' => count($sales),
            'sales' => Metric::summed($summed),
            'summed' => $summed,
            'problem' => $noRate,
            'problem_ar' => $noRateAr,
        ];

        if (count($sales) > $this->maxSignatures) {
            return [
                ...$answer,
                'problem' => 'These rules distinguish '.count($sales).' different kinds of sale in this period, more than the '.$this->maxSignatures.' this platform will classify in one request. A narrower period, or rules that read fewer attributes of the sale, will answer.',
                'problem_ar' => 'تميّز هذه القواعد بين '.count($sales).' نوعاً مختلفاً من المبيعات في هذه الفترة، وهو أكثر من '.$this->maxSignatures.' التي يصنّفها هذا النظام في طلب واحد. فترة أضيق، أو قواعد تقرأ عدداً أقل من خصائص البيع، ستُجيب.',
            ];
        }

        foreach ($sales as $group) {
            $answer['groups'][] = $noRate === null
                ? $this->decide($group, $rates, $contested, $currency)
                : $this->unsettled($group, [], self::NO_RULE_APPLIES, $noRate, (string) $noRateAr, $currency);
        }

        return $answer;
    }

    /**
     * The rate rules that state a percentage, with their rate read out.
     *
     * A rate stated in days or in a count is a real rule about something a tax figure is not, and
     * applying it to money would be nonsense computed confidently. Dropped here rather than
     * guarded at the point of multiplication, so one list answers "which rules can decide this".
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $rules
     * @return list<array{key: string, version_id: int, pack_version: string, rate: string, expression: mixed, inputs: array<string, mixed>}>
     */
    private function ratesAmong(array $rules): array
    {
        $rates = [];

        foreach ($rules as [$rule, $version]) {
            $outcome = (array) ($version->outcome ?? []);

            if (($outcome['unit'] ?? null) !== 'percent' || ! isset($outcome['rate'])) {
                continue;
            }

            $inputs = $version->inputs;

            $rates[] = [
                'key' => (string) $rule->key,
                'version_id' => (int) $version->id,
                'pack_version' => (string) $version->packVersion?->version_label,
                'rate' => (string) $outcome['rate'],
                'expression' => $version->expression,
                'inputs' => is_array($inputs) ? $inputs : [],
            ];
        }

        return $rates;
    }

    /**
     * The sale attributes these rules actually read, in catalogue order.
     *
     * Derived from the rules rather than fixed, because the grouping below is what this costs: an
     * attribute nobody asks about splits the sales into more groups and changes no answer.
     * `inputsRead` is the expression's own list, so an input a rule declares and never references
     * does not widen the grouping either.
     *
     * @param  list<array{key: string, version_id: int, pack_version: string, rate: string, expression: mixed, inputs: array<string, mixed>}>  $rates
     * @return list<string>
     */
    private function attributesRead(array $rates): array
    {
        $wanted = [];

        foreach ($rates as $rate) {
            foreach (RuleExpression::inputsRead($rate['expression']) as $name) {
                $input = $rate['inputs'][$name] ?? null;

                if (is_array($input) && isset($input['sale_key']) && is_string($input['sale_key'])) {
                    $wanted[$input['sale_key']] = true;
                }
            }
        }

        return array_values(array_filter(
            SaleAttribute::all(),
            static fn (string $key): bool => isset($wanted[$key]),
        ));
    }

    /**
     * The period's commercial sale lines, grouped by the attributes the rules read.
     *
     * Every join is left, and narrowed to the line's own Odoo account: these are Odoo's ids, Odoo
     * numbers each database from one, and a company scope does not narrow to one account. A line
     * whose product or partner is not in the mirror still carries its base and reads as a gap —
     * dropping it would quietly shrink the denominator.
     *
     * @param  list<string>  $attributes
     * @param  list<int>  $companies
     * @return list<array{attributes: array<string, mixed>, lines: int, rows: list<array{amount: string, code: string, date: string, company: int}>}>
     */
    private function salesBy(array $attributes, array $companies, string $from, string $to, ?Closure $only): array
    {
        $columns = [
            SaleAttribute::PRODUCT_CATEGORY => 'pc.complete_name',
            SaleAttribute::PRODUCT_KIND => 'pr.product_type',
            SaleAttribute::PRODUCT_REFERENCE => 'pr.default_code',
            SaleAttribute::CUSTOMER_COUNTRY => 'pa.country_code',
            SaleAttribute::SUPPLY_COUNTRY => 'co.country_code',
            SaleAttribute::CUSTOMER_IS_A_BUSINESS => 'pa.is_company',
            SaleAttribute::CUSTOMER_HAS_A_TAX_NUMBER => "case when coalesce(pa.vat, '') = '' then false else true end",
            SaleAttribute::FISCAL_POSITION => 'fp.name',
        ];

        $query = DB::table('invoice_items as li')
            ->leftJoin('invoices as inv', function ($join): void {
                $join->on('inv.odoo_id', '=', 'li.move_odoo_id')
                    ->on('inv.odoo_connection_id', '=', 'li.odoo_connection_id');
            })
            ->leftJoin('partners as pa', function ($join): void {
                $join->on('pa.odoo_id', '=', 'inv.partner_odoo_id')
                    ->on('pa.odoo_connection_id', '=', 'inv.odoo_connection_id');
            })
            ->leftJoin('fiscal_positions as fp', function ($join): void {
                $join->on('fp.odoo_id', '=', 'inv.fiscal_position_odoo_id')
                    ->on('fp.odoo_connection_id', '=', 'inv.odoo_connection_id');
            })
            ->leftJoin('products as pr', function ($join): void {
                $join->on('pr.odoo_id', '=', 'li.product_odoo_id')
                    ->on('pr.odoo_connection_id', '=', 'li.odoo_connection_id');
            })
            ->leftJoin('product_categories as pc', function ($join): void {
                $join->on('pc.odoo_id', '=', 'pr.category_odoo_id')
                    ->on('pc.odoo_connection_id', '=', 'pr.odoo_connection_id');
            })
            ->leftJoin('companies as co', 'co.id', '=', 'li.company_id')
            ->whereIn('li.company_id', $companies)
            ->whereNull('li.removed_at')
            ->whereIn('li.move_type', Invoice::CUSTOMER_TYPES)
            ->where('li.move_state', 'posted')
            ->whereNotNull('li.invoice_date')
            ->whereBetween('li.invoice_date', [$from, $to]);

        // §13's P1. A cost-of-sale posting carries the product and the quantity of the sale it
        // costs, so without this the same goods are classified twice and taxed twice.
        InvoiceItem::commercialLineCondition($query, 'li.display_type');

        if ($only !== null) {
            $only($query);
        }

        $select = ['li.currency_code as code', 'li.invoice_date as date'];
        $groupBy = ['li.currency_code', 'li.invoice_date'];

        foreach ($attributes as $index => $key) {
            $select[] = DB::raw($columns[$key].' as a'.$index);
            $groupBy[] = DB::raw($columns[$key]);
        }

        // A company's documents are converted at that company's own rates.
        $select[] = 'li.company_id as company';
        $groupBy[] = 'li.company_id';

        $rows = $query
            ->select($select)
            ->selectRaw('sum(li.price_subtotal * li.sign) as amount, count(*) as lines')
            ->groupBy($groupBy)
            ->get();

        $groups = [];

        foreach ($rows as $row) {
            $values = [];

            foreach ($attributes as $index => $key) {
                $values[$key] = $row->{'a'.$index} ?? null;
            }

            // The signature is the attribute tuple and nothing else. Currency, date and company split
            // the query's rows so each can be converted at its own rate; they are not part of
            // what a rule can see, so they must not split the groups a rule is asked about.
            $signature = json_encode($values, JSON_THROW_ON_ERROR);

            if (! isset($groups[$signature])) {
                $groups[$signature] = ['attributes' => $values, 'lines' => 0, 'rows' => []];
            }

            $groups[$signature]['lines'] += (int) $row->lines;
            $groups[$signature]['rows'][] = [
                'amount' => (string) $row->amount,
                'code' => (string) $row->code,
                'date' => (string) $row->date,
                'company' => (int) $row->company,
            ];
        }

        return array_values($groups);
    }

    /**
     * Ask every rate rule about one group of sales, and say what came of it.
     *
     * @param  array{attributes: array<string, mixed>, lines: int, rows: list<array{amount: string, code: string, date: string, company: int}>}  $group
     * @param  list<array{key: string, version_id: int, pack_version: string, rate: string, expression: mixed, inputs: array<string, mixed>}>  $rates
     * @param  array<string, list<string>>  $contested
     * @return array<string, mixed>
     */
    private function decide(array $group, array $rates, array $contested, string $currency): array
    {
        $said = [];
        $gaps = [];

        // Rules that could not answer, with the rates each might have put on these goods.
        $unanswered = $contested;

        foreach (array_keys($contested) as $key) {
            $gaps[$key] = self::gap(refused: ['two_versions_of_the_rule_claim_the_date']);
        }

        foreach ($rates as $rate) {
            [$evidence, $missing] = SaleEvidence::gather($rate['inputs'], $group['attributes']);

            try {
                $verdict = RuleEvaluator::evaluate($rate['expression'], $rate['inputs'], $evidence);
            } catch (InvalidArgumentException) {
                // A stored rule is validated before it is written and frozen once active, so an
                // expression that fails here was changed outside the registry. One broken rule
                // leaves this group unsettled rather than aborting the period.
                $gaps[$rate['key']] = self::gap(refused: ['the_stored_rule_is_not_valid']);
                $unanswered[$rate['key']] = [$rate['rate']];

                continue;
            }

            if ($verdict->isYes()) {
                $said[] = $rate;

                continue;
            }

            if ($verdict->isUnknown()) {
                // A determinate **no** with gaps beside it needs none of this: one failed
                // condition settles an `all`, and the rule has answered. Only an unsettled rule
                // leaves a question, and the three lists stay apart because they have three
                // different remedies — record the attribute in Odoo, supply the input, or fix the
                // evidence that was refused.
                $gaps[$rate['key']] = self::gap($missing, $verdict->missing, $verdict->refused);
                $unanswered[$rate['key']] = [$rate['rate']];
            }
        }

        $decided = self::oneRateAmong($said);
        $againstIt = $decided === null ? [] : array_filter(
            $unanswered,
            static fn (array $might): bool => array_filter(
                $might,
                static fn (string $rate): bool => ! RatesInForce::isTheSameRate($rate, $decided['rate']),
            ) !== [],
        );

        if ($decided === null || $againstIt !== []) {
            return $this->unsettled($group, $gaps, ...[...self::whyNot($said, $gaps, $againstIt), $currency]);
        }

        return [
            'attributes' => $group['attributes'],
            'lines' => $group['lines'],
            'base' => $this->baseOf($group['rows'], $currency),
            'state' => self::DECIDED,
            'rule_key' => $decided['key'],
            'rule_version_id' => $decided['version_id'],
            'pack_version' => $decided['pack_version'],
            'rate' => $decided['rate'],
            'agreed_with' => array_values(array_filter(
                array_map(static fn (array $r): string => $r['key'], $said),
                static fn (string $key): bool => $key !== $decided['key'],
            )),
            'gaps' => $gaps,
            'reason' => null,
            'reason_ar' => null,
        ];
    }

    /**
     * Sales no rate was settled on, with what they came to and why.
     *
     * @param  array{attributes: array<string, mixed>, lines: int, rows: list<array{amount: string, code: string, date: string, company: int}>}  $group
     * @param  array<string, array{attributes: array<string, string>, inputs_unanswered: list<string>, evidence_refused: list<string>}>  $gaps
     * @return array<string, mixed>
     */
    private function unsettled(array $group, array $gaps, string $state, string $reason, string $reasonAr, string $currency): array
    {
        return [
            'attributes' => $group['attributes'],
            'lines' => $group['lines'],
            'base' => $this->baseOf($group['rows'], $currency),
            'state' => $state,
            'rule_key' => null,
            'rule_version_id' => null,
            'pack_version' => null,
            'rate' => null,
            'agreed_with' => [],
            'gaps' => $gaps,
            'reason' => $reason,
            'reason_ar' => $reasonAr,
        ];
    }

    /**
     * What kept one rule from answering, in the three lists that have three different remedies.
     *
     * @param  array<string, string>  $attributes
     * @param  list<string>  $inputs
     * @param  list<string>  $refused
     * @return array{attributes: array<string, string>, inputs_unanswered: list<string>, evidence_refused: list<string>}
     */
    private static function gap(array $attributes = [], array $inputs = [], array $refused = []): array
    {
        return ['attributes' => $attributes, 'inputs_unanswered' => $inputs, 'evidence_refused' => $refused];
    }

    /**
     * The one rate these rules state, where they state one.
     *
     * Several rules saying yes is ambiguous only if they disagree. A pack that zero-rates exports
     * in one rule and medicines in another gives two yeses on exported medicine, and the answer is
     * nought either way — refusing it would withhold a figure nothing is uncertain about. The
     * version recorded is the first in the pack's own order, and the others travel beside it, so
     * the trace names every rule that agreed rather than implying only one spoke.
     *
     * @param  list<array{key: string, version_id: int, pack_version: string, rate: string, expression: mixed, inputs: array<string, mixed>}>  $said
     * @return array{key: string, version_id: int, pack_version: string, rate: string, expression: mixed, inputs: array<string, mixed>}|null
     */
    private static function oneRateAmong(array $said): ?array
    {
        foreach ($said as $rate) {
            if (! RatesInForce::isTheSameRate($rate['rate'], $said[0]['rate'])) {
                return null;
            }
        }

        return $said[0] ?? null;
    }

    /**
     * Which of the three ways not to decide this was, in both languages.
     *
     * @param  list<array{key: string, version_id: int, pack_version: string, rate: string, expression: mixed, inputs: array<string, mixed>}>  $said
     * @param  array<string, array{attributes: array<string, string>, inputs_unanswered: list<string>, evidence_refused: list<string>}>  $gaps
     * @param  array<string, list<string>>  $againstIt  rules that might state another rate than the one settled
     * @return array{0: string, 1: string, 2: string}
     */
    private static function whyNot(array $said, array $gaps, array $againstIt): array
    {
        $said = array_map(static fn (array $r): string => $r['key'].' ('.$r['rate'].'%)', $said);

        if ($againstIt !== []) {
            $open = [];

            foreach ($againstIt as $key => $rates) {
                $open[] = $key.' ('.implode('%, ', $rates).'%)';
            }

            return [
                self::NOT_SETTLED,
                'These goods fall under '.implode(', ', $said).', and whether another approved rate covers them as well could not be answered from what is recorded: '.implode(', ', $open).'.',
                'تخضع هذه السلع لـ'.implode('، ', $said).'، وتعذّرت من السجلات معرفة هل تنطبق عليها أيضاً نسبة معتمدة أخرى: '.implode('، ', $open).'.',
            ];
        }

        if ($said !== []) {
            return [
                self::SEVERAL_RATES_APPLY,
                'More than one approved rate applies to these goods and they do not agree ('.implode(', ', $said).'). Which one governs is a question about the rules, not about the records: a pack whose rates overlap needs the broader rule narrowed to exclude what the other covers.',
                'تنطبق أكثر من نسبة معتمدة على هذه السلع وهي غير متفقة ('.implode('، ', $said).'). وأيُّها الحاكمة سؤال عن القواعد لا عن السجلات: الحزمة التي تتداخل نِسَبها تحتاج إلى تضييق القاعدة الأوسع لتستثني ما تغطّيه الأخرى.',
            ];
        }

        if ($gaps !== []) {
            return [
                self::NOT_SETTLED,
                'No approved rate could be settled for these goods: at least one rule could not be answered from what is recorded about them.',
                'تعذّر تحديد نسبة معتمدة لهذه السلع: تعذّرت الإجابة على قاعدة واحدة على الأقل مما هو مسجَّل عنها.',
            ];
        }

        return [
            self::NO_RULE_APPLIES,
            'No approved rate covers these goods. Every rate rule in force for this jurisdiction was asked and each said it does not apply.',
            'لا تغطّي أي نسبة معتمدة هذه السلع. سُئلت كل قاعدة نسبة سارية لهذه الولاية القضائية فأجابت بأنها لا تنطبق.',
        ];
    }

    /**
     * A group's untaxed sales value, summed into one currency.
     *
     * @param  list<array{amount: string, code: string, date: string, company: int}>  $rows
     */
    private function baseOf(array $rows, string $currency): Metric
    {
        return Metric::summed($this->summed($rows, $currency));
    }

    /** @param list<array{amount: string, code: string, date: string, company: int}> $rows */
    private function summed(array $rows, string $currency): MoneySum
    {
        $sum = new MoneySum($currency, $this->converter ?? CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add($row['amount'], $row['code'], CarbonImmutable::parse($row['date']), $row['company']);
        }

        return $sum;
    }
}
