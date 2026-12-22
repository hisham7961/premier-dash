<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LegalEntity;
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
 * ## A relief is asked before a rate
 *
 * An approved relief is an exception to whatever rate would otherwise stand, so where one covers the
 * goods the rate is what it leaves. It is named beside the figure, and an exempt sale is kept apart
 * from one taxed at nought: {@see TaxRelief}. A relief that could not answer leaves the goods open
 * the way a rate does, since they may owe less than the rate that did answer.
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
 *
 * @phpstan-type Row array{amount: string, with_tax: string|null, code: string, date: string, company_id: int}
 * @phpstan-type Sale array{attributes: array<string, mixed>, lines: int, rows: list<Row>, ids: list<int>}
 * @phpstan-type Rate array{key: string, versionId: int, pack_version: string, title: string, title_ar: string, rate: string, terms: RateTerms, on_the_usual_base: bool, expression: mixed, inputs: array<string, mixed>}
 * @phpstan-type Gap array{attributes: array<string, string>, inputs_unanswered: list<string>, evidence_refused: list<string>}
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

    /** An approved relief leaves no tax on the group, and it is not one of the taxed sales. */
    public const RELIEVED = 'relieved';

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
     * Classify a period's sales against these approved rate rules, and the reliefs from them.
     *
     * Every sale comes back, whatever could be settled about it. With no rate in force they are one
     * group that no rate covers, and where there are too many kinds to classify their total is still
     * stated: an empty answer would be read as a period in which nothing was sold.
     *
     * @param  list<int>  $companies  verified companies only; the caller decides which
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $rules  the rates in force and the
     *                                                                 reliefs from them
     * @param  TaxCurrency|string|null  $in  the currency the tax is worked out in
     * @param  array<string, list<string>>  $contested  the rates that versions of one rule state
     *                                                  where two of them claim these dates and
     *                                                  neither replaced the other, by rule key
     * @param  array<string, list<string|null>>  $contestedReliefs  what such versions of a relief
     *                                                              would leave
     * @param  (Closure(Builder): mixed)|null  $only  which of those sales, where the tax is charged by
     *                                                place: `pa` is the customer on the document
     * @param  LegalEntity|null  $entity  whose recorded facts answer a rule that asks about the seller
     * @param  bool  $naming  whether each working names the lines it read, for one that is to be kept
     * @param  SupposedRelief|null  $supposing  a relief to be taken another way, to see what it is worth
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
    public function over(
        array $companies,
        string $from,
        string $to,
        array $rules,
        TaxCurrency|string|null $in,
        array $contested = [],
        ?Closure $only = null,
        array $contestedReliefs = [],
        ?LegalEntity $entity = null,
        bool $naming = false,
        ?SupposedRelief $supposing = null,
    ): array {
        $in = is_string($in) ? TaxCurrency::ofTheBooks($in, $to) : $in;
        $rates = $this->ratesAmong($rules);
        [$noRate, $noRateAr] = $rates === [] && $contested === []
            ? ['No approved rule states a percentage rate for these dates.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة مئوية لهذه التواريخ.']
            : [null, null];

        if ($companies === [] || $in === null) {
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

        $reliefs = TaxRelief::among($rules);
        $attributes = self::attributesRead([
            ...array_map(static fn (array $rate): array => [$rate['expression'], $rate['inputs']], $rates),
            ...array_map(static fn (TaxRelief $relief): array => [$relief->expression, $relief->inputs], $reliefs),
        ]);
        $sales = $this->salesBy($attributes, $companies, $from, $to, $only, $naming);
        $everything = array_merge(...array_column($sales, 'rows'));
        $summed = $this->summed($everything, $in);
        $answer = [
            'groups' => [],
            'attributes_read' => $attributes,
            'signatures' => count($sales),
            'sales' => $in->refusal(array_column($everything, 'code')) ?? Metric::summed($summed),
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

        $known = self::whatIsKnownOf($entity, [...$rates, ...array_map(get_object_vars(...), $reliefs)], $to);

        foreach ($sales as $group) {
            $answer['groups'][] = $noRate === null
                ? $this->decide($group, $rates, $reliefs, $contested, $contestedReliefs, $known, $in, $supposing)
                : $this->unsettled($group, [], self::NO_RULE_APPLIES, $noRate, (string) $noRateAr, $in);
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
     * @return list<Rate>
     */
    private function ratesAmong(array $rules): array
    {
        $rates = [];

        foreach ($rules as [$rule, $version]) {
            $outcome = (array) ($version->outcome ?? []);

            if ($rule->kind === RuleOutcome::EXEMPTION || ($outcome['unit'] ?? null) !== 'percent' || ! isset($outcome['rate'])) {
                continue;
            }

            $inputs = $version->inputs;
            $tax = TaxType::of($outcome, (string) $rule->key);

            $rates[] = [
                'key' => (string) $rule->key,
                'versionId' => (int) $version->id,
                'pack_version' => (string) $version->packVersion?->version_label,
                'title' => (string) $rule->title,
                'title_ar' => (string) $rule->title_ar,
                'rate' => (string) $outcome['rate'],
                'terms' => RateTerms::of($outcome, $tax),
                'on_the_usual_base' => RateTerms::of($outcome, $tax)->isOnTheUsualBase($tax),
                'expression' => $version->expression,
                'inputs' => is_array($inputs) ? $inputs : [],
            ];
        }

        return $rates;
    }

    /**
     * What is on record about the seller, for the rules that ask, by the version that asks.
     *
     * A rate or a relief may turn on what the business is: its size, its licence, where it is
     * established. That is the same for every sale of the stretch, so it is read once.
     *
     * @param  list<array<string, mixed>>  $rules
     * @return array<int, array<string, mixed>>
     */
    private static function whatIsKnownOf(?LegalEntity $entity, array $rules, string $on): array
    {
        $known = [];

        foreach ($entity === null ? [] : $rules as $rule) {
            $known[$rule['versionId']] = FactEvidence::gather($entity, $rule['inputs'], CarbonImmutable::parse($on))[0];
        }

        return $known;
    }

    /**
     * The sale attributes these rules actually read, in catalogue order.
     *
     * Derived from the rules rather than fixed, because the grouping below is what this costs: an
     * attribute nobody asks about splits the sales into more groups and changes no answer.
     * `inputsRead` is the expression's own list, so an input a rule declares and never references
     * does not widen the grouping either.
     *
     * @param  list<array{0: mixed, 1: array<string, mixed>}>  $asked  each rule's expression and inputs
     * @return list<string>
     */
    private static function attributesRead(array $asked): array
    {
        $wanted = [];

        foreach ($asked as [$expression, $inputs]) {
            foreach (RuleExpression::inputsRead($expression) as $name) {
                $input = $inputs[$name] ?? null;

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
     * Each row is one currency on one day in one set of books, because that is what an exchange rate
     * is of. `with_tax` is what the customer was charged with the tax Odoo put on it, for a law that
     * reads the price as holding the tax already.
     *
     * @param  list<string>  $attributes
     * @param  list<int>  $companies
     * @return list<Sale>
     */
    private function salesBy(array $attributes, array $companies, string $from, string $to, ?Closure $only, bool $naming): array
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

        $select = ['li.currency_code as code', 'li.invoice_date as date', 'li.company_id as company'];
        $groupBy = ['li.currency_code', 'li.invoice_date', 'li.company_id'];

        foreach ($attributes as $index => $key) {
            $select[] = DB::raw($columns[$key].' as a'.$index);
            $groupBy[] = DB::raw($columns[$key]);
        }

        // A company's documents are converted at that company's own rates.
        $select[] = 'li.company_id as company';
        $groupBy[] = 'li.company_id';

        $rows = $query
            ->select($select)
            ->selectRaw('sum(li.price_subtotal * li.sign) as amount, sum(li.price_total * li.sign) as with_tax, '
                .'count(*) filter (where li.price_total = 0 and li.price_subtotal <> 0) as without_a_total, count(*) as lines')
            ->when($naming, static fn (Builder $q): Builder => $q->selectRaw('json_agg(li.id order by li.id) as ids'))
            ->groupBy($groupBy)
            ->orderBy('li.invoice_date')
            ->orderBy('li.currency_code')
            ->orderBy('li.company_id')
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
                $groups[$signature] = ['attributes' => $values, 'lines' => 0, 'rows' => [], 'ids' => []];
            }

            $groups[$signature]['lines'] += (int) $row->lines;
            $groups[$signature]['rows'][] = [
                'amount' => (string) $row->amount,
                'with_tax' => (int) $row->without_a_total === 0 ? (string) $row->with_tax : null,
                'code' => (string) $row->code,
                'date' => (string) $row->date,
                'company_id' => (int) $row->company,
            ];
            $groups[$signature]['ids'] = $naming
                ? [...$groups[$signature]['ids'], ...json_decode((string) $row->ids, true)]
                : [];
        }

        return array_values($groups);
    }

    /**
     * Ask every rule about one group of sales, and say what came of it.
     *
     * @param  Sale  $group
     * @param  list<Rate>  $rates
     * @param  list<TaxRelief>  $reliefs
     * @param  array<string, list<string>>  $contested
     * @param  array<string, list<string|null>>  $contestedReliefs
     * @param  array<int, array<string, mixed>>  $known
     * @return array<string, mixed>
     */
    private function decide(array $group, array $rates, array $reliefs, array $contested, array $contestedReliefs, array $known, TaxCurrency $in, ?SupposedRelief $supposing): array
    {
        [$said, $gaps, $unanswered] = $this->ask($group, $rates, $contested, $known);
        [$relieving, $reliefGaps, $mayRelieve] = $this->ask($group, array_map(get_object_vars(...), $reliefs), $contestedReliefs, $known, $supposing);
        $gaps = [...$gaps, ...$reliefGaps];

        if ($relieving !== []) {
            // Whatever rate would have stood, the relief is an exception to it, so a rate nobody could
            // place changes nothing. Another relief that nobody could place may leave less.
            return $this->relieved($group, $relieving, $mayRelieve, $gaps, self::oneRateAmong($said), $in);
        }

        $unanswered = [...$unanswered, ...$mayRelieve];
        $decided = self::oneRateAmong($said);
        $againstIt = $decided === null ? [] : self::otherThan($decided['rate'], $unanswered);

        if ($decided === null || $againstIt !== []) {
            return $this->unsettled($group, $gaps, ...[...self::whyNot($said, $gaps, $againstIt), $in]);
        }

        if (! $decided['on_the_usual_base']) {
            return $this->unsettled($group, $gaps, ...[self::NOT_SETTLED, ...$decided['terms']->whyNotApplied($decided['key']), $in]);
        }

        return [
            ...$this->taxed($group, $in, $decided['terms'], $decided['rate'], $decided, []),
            'state' => self::DECIDED,
            'agreed_with' => self::alsoSaying($said, $decided['key']),
            'gaps' => $gaps,
            'relief' => null,
        ];
    }

    /**
     * Which of these rules cover the group, what kept others from answering, and what each of those
     * might have charged.
     *
     * @param  Sale  $group
     * @param  list<array<string, mixed>>  $rules
     * @param  array<string, list<string|null>>  $contested
     * @param  array<int, array<string, mixed>>  $known
     * @return array{0: list<array<string, mixed>>, 1: array<string, Gap>, 2: array<string, list<string|null>>}
     */
    private function ask(array $group, array $rules, array $contested, array $known, ?SupposedRelief $supposing = null): array
    {
        $said = [];
        $gaps = [];
        $unanswered = $contested;

        foreach (array_keys($contested) as $key) {
            $gaps[$key] = self::gap(refused: ['two_versions_of_the_rule_claim_the_date']);
        }

        foreach ($rules as $rule) {
            [$evidence, $missing] = SaleEvidence::gather($rule['inputs'], $group['attributes']);

            try {
                $verdict = RuleEvaluator::evaluate($rule['expression'], $rule['inputs'], $evidence + ($known[$rule['versionId']] ?? []));
            } catch (InvalidArgumentException) {
                // A stored rule is validated before it is written and frozen once active, so an
                // expression that fails here was changed outside the registry. One broken rule
                // leaves this group unsettled rather than aborting the period.
                $gaps[$rule['key']] = self::gap(refused: ['the_stored_rule_is_not_valid']);
                $unanswered[$rule['key']][] = $rule['rate'];

                continue;
            }

            $answer = $supposing?->read($rule['key'], $verdict->answer) ?? $verdict->answer;

            if ($answer === RuleEvaluator::YES) {
                $said[] = $rule;
            }

            if ($verdict->isUnknown()) {
                // A determinate **no** with gaps beside it needs none of this: one failed
                // condition settles an `all`, and the rule has answered. Only an unsettled rule
                // leaves a question, and the three lists stay apart because they have three
                // different remedies — record the attribute in Odoo, supply the input, or fix the
                // evidence that was refused.
                $gaps[$rule['key']] = self::gap($missing, $verdict->missing, $verdict->refused);
            }

            if ($answer === RuleEvaluator::UNKNOWN) {
                $unanswered[$rule['key']][] = $rule['rate'];
            }
        }

        return [$said, $gaps, $unanswered];
    }

    /**
     * Goods an approved relief covers: what it leaves on them, and whether they are still taxed.
     *
     * @param  Sale  $group
     * @param  non-empty-list<array<string, mixed>>  $relieving
     * @param  array<string, list<string|null>>  $mayRelieve
     * @param  array<string, Gap>  $gaps
     * @param  Rate|null  $insteadOf  the rate that would have stood
     * @return array<string, mixed>
     */
    private function relieved(array $group, array $relieving, array $mayRelieve, array $gaps, ?array $insteadOf, TaxCurrency $in): array
    {
        $relief = $relieving[0];

        foreach ($relieving as $one) {
            if ($one['rate'] === null) {
                return $this->unsettled(
                    $group, $gaps, self::NOT_SETTLED,
                    'Approved relief '.$one['key'].' covers these goods and does not say how much of the tax it leaves.',
                    'يشمل الإعفاء المعتمد '.$one['key'].' هذه السلع ولا يبيّن كم يُبقي من الضريبة.',
                    $in,
                );
            }
        }

        if (self::oneRateAmong($relieving) === null) {
            $named = array_map(static fn (array $one): string => $one['key'].' ('.$one['rate'].'%)', $relieving);

            return $this->unsettled(
                $group, $gaps, self::SEVERAL_RATES_APPLY,
                'More than one approved relief covers these goods and they do not leave the same rate ('.implode(', ', $named).'). Which one stands is a question about the rules, not about the records.',
                'يشمل هذه السلعَ أكثر من إعفاء معتمد ولا تترك النسبة نفسها ('.implode('، ', $named).'). وأيُّها المعمول به سؤال عن القواعد لا عن السجلات.',
                $in,
            );
        }

        $againstIt = self::otherThan((string) $relief['rate'], $mayRelieve);

        if ($againstIt !== []) {
            return $this->unsettled(
                $group, $gaps, self::NOT_SETTLED,
                'Approved relief '.$relief['key'].' covers these goods, and whether another covers them as well could not be answered from what is recorded: '.self::named($againstIt, ', ').'.',
                'يشمل الإعفاء المعتمد '.$relief['key'].' هذه السلع، وتعذّرت من السجلات معرفة هل يشملها إعفاء آخر أيضاً: '.self::named($againstIt, '، ').'.',
                $in,
            );
        }

        // Two reliefs that both leave nothing agree on the tax. Where one makes the sale exempt and
        // the other taxes it at nought, what kind of sale it is stays open.
        $treatments = array_values(array_unique(array_column($relieving, 'treatment')));
        $stillTaxed = array_unique(array_column($relieving, 'leavesARate')) === [true];
        $terms = $insteadOf['terms'] ?? RateTerms::of([], TaxType::VAT);
        $reliefs = array_map(self::cited(...), $relieving);

        return [
            ...$this->taxed(
                $group, $in, $terms, $stillTaxed ? (string) $relief['rate'] : null,
                ['pack_version' => $relief['packVersion'], 'title_ar' => $relief['titleAr']] + $relief, $reliefs,
            ),
            'state' => $stillTaxed ? self::DECIDED : self::RELIEVED,
            'agreed_with' => self::alsoSaying($relieving, $relief['key']),
            'gaps' => $gaps,
            'relief' => [
                ...$reliefs[0],
                'treatment' => count($treatments) === 1 ? $treatments[0] : null,
                'instead_of' => $insteadOf === null ? null : [
                    'rule_key' => $insteadOf['key'],
                    'rule_version_id' => $insteadOf['versionId'],
                    'rate' => $insteadOf['rate'],
                ],
            ],
        ];
    }

    /**
     * What a group comes to at a rate that was settled, worked out and kept with how.
     *
     * @param  Sale  $group
     * @param  array<string, mixed>  $by  the rule the rate is from
     * @param  list<array<string, mixed>>  $reliefs
     * @return array<string, mixed>
     */
    private function taxed(array $group, TaxCurrency $in, RateTerms $terms, ?string $rate, array $by, array $reliefs): array
    {
        $holdsTheTax = $terms->holdsTheTax() && $rate !== null;
        $rows = $group['rows'];
        $short = $holdsTheTax ? array_filter($rows, static fn (array $row): bool => $row['with_tax'] === null) : [];

        $working = $short === []
            ? TaxWorking::of(
                array_map(static fn (array $row): array => [...$row, 'amount' => $holdsTheTax ? (string) $row['with_tax'] : $row['amount']], $rows),
                ['kind' => 'sale_lines', 'count' => $group['lines'], ...($group['ids'] === [] ? [] : ['ids' => $group['ids']])],
                $in,
                $terms,
                $rate,
                $rate === null ? null : self::cited($by),
                $reliefs,
                $this->converter,
            )
            : Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The rule reads the price as holding the tax, and Odoo states no total for some of these lines.',
                [],
                'تعدّ القاعدة الثمن شاملاً الضريبة، ولا يذكر أودو إجمالياً لبعض هذه السطور.',
            );

        return [
            'attributes' => $group['attributes'],
            'lines' => $group['lines'],
            'base' => $working instanceof Metric ? $working : Metric::ok($working->base),
            'tax' => $working instanceof Metric ? $working : Metric::estimated(
                $working->tax,
                $rate === null ? 'An approved relief leaves no tax on these sales.' : 'The approved rate on these sales.',
                [],
                $rate === null ? 'لا يترك إعفاء معتمد ضريبةً على هذه المبيعات.' : 'النسبة المعتمدة على هذه المبيعات.',
            ),
            'working' => $working instanceof TaxWorking ? $working : null,
            'rule_key' => $by['key'],
            'rule_version_id' => $by['versionId'],
            'pack_version' => $by['pack_version'],
            'rate' => $rate,
            'reason' => null,
            'reason_ar' => null,
        ];
    }

    /**
     * Sales no rate was settled on, with what they came to and why.
     *
     * @param  Sale  $group
     * @param  array<string, Gap>  $gaps
     * @return array<string, mixed>
     */
    private function unsettled(array $group, array $gaps, string $state, string $reason, string $reasonAr, TaxCurrency $in): array
    {
        return [
            'attributes' => $group['attributes'],
            'lines' => $group['lines'],
            'base' => $this->baseOf($group['rows'], $in),
            'tax' => Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $reason, [], $reasonAr),
            'working' => null,
            'state' => $state,
            'rule_key' => null,
            'rule_version_id' => null,
            'pack_version' => null,
            'rate' => null,
            'agreed_with' => [],
            'gaps' => $gaps,
            'relief' => null,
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
     * @return Gap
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
     * One rate on two different footings is not one answer: five per cent of a price and five per
     * cent inside it are two amounts.
     *
     * @param  list<array<string, mixed>>  $said
     * @return array<string, mixed>|null
     */
    private static function oneRateAmong(array $said): ?array
    {
        $first = $said[0] ?? null;

        foreach ($said as $rate) {
            if (! RatesInForce::isTheSameRate((string) $rate['rate'], (string) $first['rate'])) {
                return null;
            }

            $on = static fn (array $one): array => isset($one['terms']) ? [$one['terms']->base, $one['terms']->treatment] : [];

            if ($on($rate) !== $on($first) && ! RatesInForce::isTheSameRate((string) $rate['rate'], '0')) {
                return null;
            }
        }

        return $first;
    }

    /**
     * The rules that could not answer and might have charged something else.
     *
     * @param  array<string, list<string|null>>  $unanswered
     * @return array<string, list<string|null>>
     */
    private static function otherThan(string $rate, array $unanswered): array
    {
        return array_filter($unanswered, static fn (array $might): bool => array_filter(
            $might,
            static fn (?string $one): bool => $one === null || ! RatesInForce::isTheSameRate($one, $rate),
        ) !== []);
    }

    /** @param  array<string, list<string|null>>  $rules */
    private static function named(array $rules, string $and): string
    {
        $named = [];

        foreach ($rules as $key => $rates) {
            $stated = array_filter($rates, static fn (?string $rate): bool => $rate !== null);
            $named[] = $key.($stated === [] ? '' : ' ('.implode('%, ', $stated).'%)');
        }

        return implode($and, $named);
    }

    /**
     * @param  list<array<string, mixed>>  $said
     * @return list<string>
     */
    private static function alsoSaying(array $said, string $key): array
    {
        return array_values(array_filter(array_column($said, 'key'), static fn (string $other): bool => $other !== $key));
    }

    /**
     * A rule as a working names it.
     *
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private static function cited(array $rule): array
    {
        return [
            'rule_key' => $rule['key'],
            'rule_version_id' => $rule['versionId'],
            'pack_version' => $rule['pack_version'] ?? $rule['packVersion'],
            'title' => $rule['title'],
            'title_ar' => $rule['title_ar'] ?? $rule['titleAr'],
            ...(array_key_exists('scope', $rule) ? ['scope' => $rule['scope'], 'treatment' => $rule['treatment'], 'rate' => $rule['rate']] : []),
        ];
    }

    /**
     * Which of the three ways not to decide this was, in both languages.
     *
     * @param  list<array<string, mixed>>  $said
     * @param  array<string, Gap>  $gaps
     * @param  array<string, list<string|null>>  $againstIt  rules that might state another rate than the one settled
     * @return array{0: string, 1: string, 2: string}
     */
    private static function whyNot(array $said, array $gaps, array $againstIt): array
    {
        $said = array_map(static fn (array $r): string => $r['key'].' ('.$r['rate'].'%)', $said);

        if ($againstIt !== []) {
            return [
                self::NOT_SETTLED,
                'These goods fall under '.implode(', ', $said).', and whether another approved rate or relief covers them as well could not be answered from what is recorded: '.self::named($againstIt, ', ').'.',
                'تخضع هذه السلع لـ'.implode('، ', $said).'، وتعذّرت من السجلات معرفة هل تنطبق عليها أيضاً نسبة أو إعفاء معتمد آخر: '.self::named($againstIt, '، ').'.',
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
     * What a group of sales came to before tax, in the currency of the tax and to its places.
     *
     * @param  list<Row>  $rows
     */
    private function baseOf(array $rows, TaxCurrency $in): Metric
    {
        $sum = $in->refusal(array_column($rows, 'code')) ?? Metric::summed($this->summed($rows, $in));

        return $sum->money() === null ? $sum : Metric::ok($sum->money()->rounded(), $sum->meta);
    }

    /** @param  list<Row>  $rows */
    private function summed(array $rows, TaxCurrency $in): MoneySum
    {
        $sum = new MoneySum($in->code, $this->converter ?? CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add($row['amount'], $row['code'], $in->dayFor($row['date']), $row['company_id']);
        }

        return $sum;
    }
}
