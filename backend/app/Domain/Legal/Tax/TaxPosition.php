<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Company;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * What one legal entity's tax position was over one period — V4 §10 and §12, and the first half
 * of M4's acceptance: *"recorded versus estimated tax separated, unknowns visible, approved rule
 * versions reproducible."*
 *
 * Three figures and a gap, and the whole design is about what is **not** allowed to happen
 * between them.
 *
 * | | Where it comes from | What it is |
 * |---|---|---|
 * | collected | `invoice_taxes` on customer documents | a fact Odoo posted |
 * | paid | `invoice_taxes` on supplier documents | a fact Odoo posted |
 * | net | collected less paid | arithmetic on two facts |
 * | estimated | an approved rule version's rate, applied to the recorded base | an interpretation |
 *
 * **The recorded figures and the estimate are never substituted for one another.** Where no
 * approved rule states a rate, the estimate is unavailable and the recorded tax stands alone —
 * the platform does not fall back to the rate the business happens to have been charging, which
 * would be the recorded figure wearing an estimate's name, nor to a standard rate for the
 * country, which §11 forbids in as many words. And where the estimate is unavailable, the
 * difference between them is unavailable too: not the recorded figure on its own, which would
 * report the whole of it as a discrepancy, and not nought, which would report an agreement
 * nobody tested.
 *
 * **Nothing here is stored.** A tax position computed last night and read this morning is a
 * figure about a mirror that has moved, and the first time it disagrees with the ledger the
 * owner has two numbers and no way to tell which is the business. It is derived per request, as
 * the Control Tower is, and for the same reason.
 *
 * ## Which companies are counted, and which are not
 *
 * Only companies linked to the entity with `link_state = 'verified'`. A proposed link is somebody
 * or something saying a company probably belongs to this entity, and attributing tax on a
 * probably is how a figure becomes evidence in the wrong file. The count of companies left out
 * for that reason travels with the answer, because a figure over three of five companies that
 * does not say so is a figure that will be read as covering all five.
 *
 * ## Which rate, where there are several
 *
 * A jurisdiction usually states more than one — standard, reduced, zero. Which one a given sale
 * falls under is decided by {@see RateDecision}, which evaluates each rate rule's own approved
 * applicability expression against what the mirror records about the goods. **Nothing here picks
 * the first, the highest, or the most common**: a guessed tax liability is the single most
 * dangerous number this product could print, so sales no rule covers, sales several disagreeing
 * rules cover, and sales a rule could not answer are each left out of the estimate and published
 * as base it does not cover.
 *
 * Each sale is judged by the rates that governed its own date. A period the law moved in is cut
 * where it moved ({@see RatesInForce}), so a rate that starts in July never reaches June's sales,
 * and a rate approved today for next year leaves this year's figures where they were.
 *
 * ## Two bases, from two sources, and they are not the same figure
 *
 * `taxable_base` is read from `invoice_taxes`: the base Odoo's own tax rows were computed on,
 * which exists only where a tax applied. `sales_base` is read from the sale lines themselves and
 * covers the sale whether a tax was charged on it or not. The estimate is built on the second,
 * because a line that should have borne the standard rate and bore nothing is exactly the
 * discrepancy this engine exists to surface and it has no `invoice_taxes` row at all. §11 asks
 * for recorded tax to be reconciled "separately from modeled statutory liability", and a reader
 * comparing the two is owed the knowledge that a difference can come from either side.
 */
final class TaxPosition
{
    /**
     * A figure Odoo posted, as opposed to one this platform worked out.
     *
     * `Metric::isAvailable()` is true of an estimate as well, and the whole point of this class is
     * that the two are not interchangeable — so every place that needs "a recorded figure" asks
     * for exactly that, and an estimate arriving where a record was expected is caught rather
     * than silently folded in.
     */
    private static function isRecorded(Metric $metric): bool
    {
        return $metric->state === Metric::OK;
    }

    /**
     * Whether a figure is missing for a reason that holds for whatever is worked out of it.
     *
     * Kept from this reader, kept in two Odoo accounts, or not said by an entry of own books: none is
     * a half that somebody could supply, and "it takes both" in its place would send them looking for one.
     */
    private static function holdsForWhatIsMadeOfIt(Metric $figure): bool
    {
        return in_array($figure->reason, [
            Unavailable::NOT_PERMITTED, Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, Unavailable::NOT_SAID_BY_OWN_ENTRIES,
        ], true);
    }

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RateDecision $decision = new RateDecision,
        private readonly CreditsApplied $credits = new CreditsApplied,
    ) {}

    /**
     * What the books recorded for a period, what the approved rules say it should have been, and the
     * difference where both are known.
     *
     * @param  ?Company  $book  only this company's books, where the question is about one of them:
     *                          a close is of one book, a filing is of the whole entity
     * @param  bool  $naming  whether each working names the lines it read, for one that is to be kept
     * @param  ?DocumentsThere  $there  the documents of a place abroad where the entity is registered, and no
     *                                  other. The entity is then given {@see RegisteredPlace::seen()}, so that
     *                                  every question is put to the rules of that place
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure, ?Company $book = null, bool $naming = false, ?DocumentsThere $there = null): array
    {
        // One answer to *whose books* and *which currency*, shared with the derived figures:
        // two copies of that would drift and two screens would disagree about one business.
        $companies = EntityBooks::verifiedCompanies($entity);
        $proposed = EntityBooks::proposedCompanyCount($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        if ($book !== null) {
            // One of them, in the currency it is kept in. A book the entity does not hold with a
            // verified link leaves nothing to add up, and the figures say so.
            $companies = array_values(array_intersect($companies, [(int) $book->id]));
            $currency = strtoupper((string) $book->currency_code);
        }

        // Tax on value added and no other. A withholding rate laid over the sales base would produce
        // an estimate simply larger than the law asks for, with every rule version cited correctly
        // underneath it.
        [$tax, $rates] = RatesInForce::onValueAdded($this->rules, $entity, $from, $to);
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $currency, $from, of: $book === null ? $entity : null);

        // A tax is worked out in the currency its law names, and what the books recorded of it is
        // restated in the same one: two figures in two currencies cannot be set against each other. A
        // place abroad whose rules name none is taken in its own, which the books need not be kept in.
        $stated = $currency === null ? null : TaxCurrency::statedBy($rates->governing(), $there?->place->currency ?? $currency, $to);
        $in = $stated instanceof Metric ? TaxCurrency::ofTheBooks((string) $currency, $to) : $stated;
        $books = $currency;
        $currency = $in?->code;

        // Sales that fall under a registration in another country. The estimate and the record leave the same
        // ones out, and only those an approved rule of the entity's own country takes out.
        $elsewhere = $there !== null || $refused?->reason === Unavailable::NOT_PERMITTED ? []
            : app(SalesUnderAnotherTax::class)->of($entity, $companies, $from, $to);
        $without = array_merge(...array_column(array_filter($elsewhere, static fn (array $row): bool => $row['treatment'] === SalesUnderAnotherTax::LEAVES), 'documents'));

        [$collected, $base] = $this->posted($companies, $from, $to, true, $in, $refused, $there?->sales, $without);
        [$paid] = $this->posted($companies, $from, $to, false, $in, $refused, $there?->purchases);

        // Somebody who may not be told what these books add up to is not told what was sold in them
        // either, so no sale is read. Any other refusal still lists the kinds of sale it is about.
        $withheld = $refused?->reason === Unavailable::NOT_PERMITTED ? $refused : null;
        $sales = $this->judged($tax, $rates, $withheld === null ? $companies : [], $in, $entity, $naming, $there?->salesOnly() ?? ($without === [] ? null : SoldTo::allBut($without)));
        $classified = $this->classified($sales, $refused, $currency);
        $estimated = $stated instanceof Metric
            ? $stated
            : $this->estimate($entity, $rates, $sales, $classified, $refused, $currency, $there);

        $elsewhere = array_map(
            fn (array $row): array => $this->underAnotherTax($row, $tax, $rates, $companies, $in, $entity, $refused, $from, $to, $book, $disclosure), $elsewhere,
        );
        $estimated = self::withWhatIsUnsettled($estimated, $elsewhere);

        // Against the estimate itself, before it is withheld from anybody: what a reader may see of
        // the credits is settled there, for the figures and the lists together.
        // One claimed in a place abroad stands with the tax of that place.
        $credits = $this->credits->against(
            $entity, $tax, $from, $to, $estimated, $currency, $disclosure,
            elsewhere: $there === null ? RegisteredPlaces::idsAbroad($entity, $tax, $from, $to) : null,
        );

        // Withheld at the end rather than skipped at the start, so that a reader holding one half
        // still gets the other's shape: the basis counts, the rules in force and the reasons a
        // shape was not settled are the same answer whoever is asking.
        if (! $disclosure->recorded) {
            $collected = $disclosure->withheldFromTheRecord();
            $paid = $disclosure->withheldFromTheRecord();
            $base = $disclosure->withheldFromTheRecord();

            foreach (['total', 'covered', 'relieved', 'uncovered'] as $part) {
                $classified[$part] = $disclosure->withheldFromTheRecord();
            }
        }

        return [
            'entity' => [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'country_code' => (string) $entity->country_code,
            ],
            'period' => ['from' => $from, 'to' => $to],
            // The name the approved rules give this tax: value added tax, or goods and services tax.
            'tax' => $tax,
            'currency' => $currency,
            // Which currency the law works this tax out in, who says so, and the one the books are
            // kept in. They differ where a country taxes in money the business does not account in.
            'tax_currency' => $in,
            'tax_currency_problem' => $stated instanceof Metric ? $stated : null,
            'books_currency' => $books,
            'figures' => [
                'tax_collected' => $collected,
                'tax_paid' => $paid,
                'tax_net' => $disclosure->recorded
                    ? $this->net($collected, $paid, $currency)
                    : $disclosure->withheldFromTheRecord(),
                'taxable_base' => $base,
                'sales_base' => $classified['total'],
                'base_at_a_decided_rate' => $classified['covered'],
                // Sales an approved relief takes out of the tax altogether. A sale taxed at nought is
                // among those at a decided rate: it is still a taxable sale.
                'base_relieved' => $classified['relieved'],
                'base_without_a_decided_rate' => $classified['uncovered'],
                'tax_estimated' => match (true) {
                    ! $disclosure->modelled => $disclosure->withheldFromTheEstimate(),
                    ! $disclosure->recorded => self::withoutTheSales($estimated),
                    default => $estimated,
                },
                // The gap needs both halves. A reader allowed only one of them cannot be shown it,
                // and the reason says which grant is missing rather than reporting the two figures
                // as incomparable — which would be true of the figures and false of the reader.
                'estimate_difference' => match (true) {
                    ! $disclosure->modelled => $disclosure->withheldFromTheEstimate(),
                    ! $disclosure->recorded => $disclosure->withheldFromTheRecord(),
                    default => $this->difference($estimated, $collected, $classified, $currency),
                },
            ],
            // Of the sales above, and of those left out of them, the ones that fall under a registration in
            // another country, with what the law of this one makes of them.
            'sales_under_another_tax' => $withheld === null
                ? ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'rows' => $elsewhere]
                : ['state' => 'not_permitted', 'reason' => $withheld->detail, 'reason_ar' => $withheld->detailAr, 'rows' => []],
            // R10.16: the estimate again, what the credits on the register take from it, and what
            // is left, as three figures. `tax_estimated` above stays the liability before any
            // credit, so a credit approved this morning never moves the figure that is compared
            // with what Odoo posted.
            'credits' => $credits,
            // What the figures were computed over, so a reader can tell a complete answer from a
            // narrow one. §4's control tower publishes its denominator for the same reason.
            'basis' => [
                'companies_counted' => count($companies),
                'companies_excluded_unverified' => $proposed,
                // Every percentage rate the period was judged by, whether or not it decided anything,
                // each with the dates it governed. §33 asks an approved rule version's calculations
                // to be reproducible, and a reader checking this period needs to know which rules
                // were asked, not only which answered.
                'rates_in_force' => $rates->listed(),
                'reliefs_in_force' => $rates->reliefs(),
                'rate_changed_on' => $rates->changedOn(),
                // Rules two approved versions of which claim the same date. Somebody has to say which
                // one stands; until then neither is used.
                'rules_ambiguous' => $rates->ambiguous(),
                'sale_attributes_read' => $sales['attributes_read'],
                // Counts of what was read, and null where nothing was: none of them is nought.
                'sale_shapes' => $withheld === null ? $sales['shapes'] : null,
                'sale_shapes_decided' => $withheld === null ? $classified['decided'] : null,
                // Of those, the ones whose value could not be stated in one currency. Their rate is
                // known and the estimate still leaves them out.
                'sale_shapes_decided_without_a_value' => $withheld === null ? $classified['unvalued'] : null,
                // Of those too, the ones an approved relief leaves no tax on.
                'sale_shapes_relieved' => $withheld === null ? $classified['without_tax'] : null,
                'sale_shapes_undecided' => $withheld === null ? $classified['undecided'] : null,
                'undecided_by_reason' => $withheld === null ? $classified['by_reason'] : null,
            ],
            // The group-by-group answer, which is what makes the estimate checkable: each distinct
            // shape of sale, what the rules said about it, and the gaps behind any that were not
            // settled. It is a decomposition of the ledger — the goods, the customers, the amounts
            // — so it costs the same grant the recorded figures do, and the refusal is a state
            // rather than an absence.
            'classification' => match (true) {
                $withheld !== null => [
                    'state' => 'not_permitted', 'reason' => $withheld->detail, 'reason_ar' => $withheld->detailAr, 'shapes' => [],
                ],
                $disclosure->recorded => ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'shapes' => $disclosure->modelled
                    ? $classified['groups']
                    : array_map(static fn (array $shape): array => self::withoutTheModelledTax($shape, $disclosure), $classified['groups'])],
                default => [
                    'state' => 'not_permitted',
                    'reason' => $disclosure->withheldFromTheRecord()->detail,
                    'reason_ar' => $disclosure->withheldFromTheRecord()->detailAr,
                    'shapes' => [],
                ],
            },
        ];
    }

    /**
     * The tax Odoo posted on these documents and the base it charged it on, each in one currency.
     *
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents
     * @param  list<int>  $without
     * @return array{0: Metric, 1: Metric}
     */
    private function posted(array $companies, string $from, string $to, bool $onSales, ?TaxCurrency $in, ?Metric $refused, ?array $documents = null, array $without = []): array
    {
        $refused ??= PostedTax::whyIncomplete($companies, $from, $to, $onSales, $documents, $without);

        if ($refused !== null || $in === null) {
            return [$refused, $refused];
        }

        $rows = PostedTax::rows($companies, $from, $to, $onSales, documents: $documents, without: $without);

        return [self::total($rows, 'tax', $in), self::total($rows, 'base', $in)];
    }

    /**
     * Sales that fall under a registration in another country, with what they come to at home and there.
     *
     * The two amounts are in the money of two laws and stand beside each other. That both are asked may be
     * what the two laws say, so it is told as a question and not as a fault.
     *
     * @param  array<string, mixed>  $row  as {@see SalesUnderAnotherTax::of()} gives it
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function underAnotherTax(
        array $row, string $tax, RatesInForce $rates, array $companies, ?TaxCurrency $in, LegalEntity $entity, ?Metric $refused,
        string $from, string $to, ?Company $book, TaxDisclosure $disclosure,
    ): array {
        $sales = $this->judged($tax, $rates, $companies, $in, $entity, false, SoldTo::these($row['documents']));
        $classified = $this->classified($sales, $refused, $in?->code);
        $atHome = $refused ?? match (true) {
            ! $classified['total']->isAvailable() => $classified['total'],
            $classified['undecided'] > 0 || $sales['too_many'] !== null => Metric::missing(
                Unavailable::RATE_NOT_SETTLED,
                'No rate of this country is settled on some of these sales, so the tax on them is not known.',
                'لم تُحدَّد نسبة في هذه الدولة لبعض هذه المبيعات، فالضريبة عليها غير معروفة.',
            ),
            default => Metric::estimated(
                Money::of(array_reduce($classified['covered_rates'], static fn (BigDecimal $sum, array $rate): BigDecimal => $sum->plus($rate['tax']), BigDecimal::zero()), (string) $in?->code),
                'These sales at the rates of this country.', [], 'هذه المبيعات بنسب هذه الدولة.',
            ),
        };

        /** @var RegisteredPlace $place */
        $place = $row['place'];
        $isStillIn = in_array($row['treatment'], [SalesUnderAnotherTax::STAYS, SalesUnderAnotherTax::UNSETTLED], true);
        $there = match (true) {
            ! $isStillIn => null,
            in_array($place->tax, TaxType::VALUE_ADDED, true) => $this->for(
                $place->seen($entity), $from, $to, new TaxDisclosure(recorded: true, modelled: true), $book,
                there: new DocumentsThere($place, $row['documents'], [], [], [], []),
            )['figures']['tax_estimated'],
            default => Metric::missing(
                Unavailable::DATA_NOT_AVAILABLE,
                'What this tax comes to there is worked out for each part of the country, on the return for it.',
                'تُحتسب هذه الضريبة هناك لكل جزء من الدولة على حدة، في الإقرار الخاص بها.',
            ),
        };
        $asked = static fn (?Metric $figure): ?bool => $figure?->money() === null ? null : ! $figure->money()->isZero();
        $mayBeInBoth = match (true) {
            ! $isStillIn || $asked($atHome) === false || $asked($there) === false => false,
            $asked($atHome) === null || $asked($there) === null => null,
            default => true,
        };

        return [
            ...SalesUnderAnotherTax::told($row, $entity),
            // How many there are and what they come to is read from the books.
            'documents' => $disclosure->recorded ? count($row['documents']) : null,
            'documents_digest' => $disclosure->recorded ? SalesUnderAnotherTax::digestOf($row['documents']) : null,
            'kinds' => $disclosure->recorded ? SalesUnderAnotherTax::kindsOf($row) : null,
            'base' => $disclosure->recorded ? $classified['total'] : $disclosure->withheldFromTheRecord(),
            'tax_at_home' => self::seen($atHome, $disclosure),
            'tax_there' => $there === null ? null : self::seen($there, $disclosure),
            'may_be_in_both' => $disclosure->recorded && $disclosure->modelled ? $mayBeInBoth : null,
            'both' => $mayBeInBoth === true && $disclosure->recorded && $disclosure->modelled
                ? ['en' => (string) __('legal.sales_abroad.both', [], 'en'), 'ar' => (string) __('legal.sales_abroad.both', [], 'ar')] : null,
        ];
    }

    /** An amount worked out on sales, which says what they were to whoever knows the rate. */
    private static function seen(Metric $figure, TaxDisclosure $disclosure): Metric
    {
        return match (true) {
            ! $disclosure->modelled => $disclosure->withheldFromTheEstimate(),
            ! $disclosure->recorded => $disclosure->withheldFromTheRecord(),
            isset($figure->meta['rates']) => $figure->withMeta(['rates' => null]),
            default => $figure,
        };
    }

    /**
     * The estimate with a word on the sales in it that nobody has settled. The figure is the same.
     *
     * @param  list<array<string, mixed>>  $elsewhere
     */
    private static function withWhatIsUnsettled(Metric $estimated, array $elsewhere): Metric
    {
        $places = array_values(array_unique(array_map(
            static fn (array $row): int => $row['place']['id'],
            array_filter($elsewhere, static fn (array $row): bool => $row['treatment'] === SalesUnderAnotherTax::UNSETTLED),
        )));

        return $places === [] || $estimated->money() === null ? $estimated : Metric::estimated(
            $estimated->money(),
            $estimated->basis.' '.__('legal.sales_abroad.still_in', [], 'en'),
            [...$estimated->meta, 'unsettled' => ['place_ids' => $places]],
            $estimated->basisAr.' '.__('legal.sales_abroad.still_in', [], 'ar'),
        );
    }

    /**
     * The recorded half by itself, for a page that says where an entity stands and judges no sale
     * against a rule.
     *
     * @return array{currency: ?string, collected: Metric, paid: Metric, net: Metric}
     */
    public function recorded(LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        if (! $disclosure->recorded) {
            $withheld = $disclosure->withheldFromTheRecord();

            return ['currency' => $currency, 'collected' => $withheld, 'paid' => $withheld, 'net' => $withheld];
        }

        // In the currency the books are kept in: what a law asks tax to be worked out in is a matter
        // for the rates, and this reads none.
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $currency, $from, of: $entity);
        $in = $currency === null ? null : TaxCurrency::ofTheBooks($currency, $to);

        [$collected] = $this->posted($companies, $from, $to, true, $in, $refused);
        [$paid] = $this->posted($companies, $from, $to, false, $in, $refused);

        return ['currency' => $currency, 'collected' => $collected, 'paid' => $paid, 'net' => $this->net($collected, $paid, $currency)];
    }

    /** @param Collection<int, \stdClass> $rows */
    private static function total(Collection $rows, string $column, TaxCurrency $in): Metric
    {
        $refused = $in->refusal($rows->pluck('code')->all());

        if ($refused !== null) {
            return $refused;
        }

        $sum = new MoneySum($in->code, $in->rates());

        foreach ($rows as $row) {
            $sum->add((string) $row->{$column}, (string) $row->code, $in->dayFor((string) $row->date), (int) $row->company_id);
        }

        return Metric::summed($sum);
    }

    /**
     * Collected less paid: what the entity owes the authority on these records.
     *
     * Arithmetic on two figures, so it exists exactly where both do. Where either is unavailable
     * this is too — a net computed from one side is the one side, mislabelled.
     */
    private function net(Metric $collected, Metric $paid, ?string $currency): Metric
    {
        if (self::holdsForWhatIsMadeOfIt($collected)) {
            return $collected;
        }

        if (! self::isRecorded($collected) || ! self::isRecorded($paid) || $currency === null) {
            return Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'The net is the tax collected less the tax paid.',
                [],
                'الصافي هو الضريبة المحصَّلة ناقص الضريبة المدفوعة.',
            );
        }

        // `Money` and not a bare `BigDecimal`. A metric holding a decimal serialises the digits
        // and nothing else — no currency code and no scale — so the screen printed a tax figure
        // with no currency beside it and at the engine's six-place working precision. Money
        // rounds to the currency's own scale at the edge, which is where the rounding belongs.
        return Metric::ok(
            Money::of(
                BigDecimal::of($collected->decimal())->minus(BigDecimal::of($paid->decimal())),
                $currency,
            ),
        );
    }

    /**
     * Every sale of the period, each asked of the rates that governed its own date.
     *
     * A shape of sale is counted once per stretch it was sold in: the same goods before and after a
     * change of rate are two questions with two answers.
     *
     * `uncounted` holds the sales of any stretch that had more shapes than one request will
     * classify. They were sold and nothing else is known about them.
     *
     * `unpriced` is the refusal every figure of the period gives that lacks a value: one
     * sentence naming the period's missing rates, because that is what has to be recorded, and a
     * sentence of its own for each figure would say the same absence four ways.
     *
     * @param  list<int>  $companies
     * @return array{
     *     groups: list<array<string, mixed>>, uncounted: list<Metric>, shapes: int,
     *     attributes_read: list<string>, too_many: ?array{0: string, 1: string}, unpriced: ?Metric,
     * }
     */
    private function judged(string $tax, RatesInForce $rates, array $companies, ?TaxCurrency $in, LegalEntity $entity, bool $naming, ?SoldTo $only): array
    {
        $groups = [];
        $uncounted = [];
        $shapes = 0;
        $read = [];
        $tooMany = null;
        $period = $in === null ? null : new MoneySum($in->code, $in->rates());
        $unpriced = null;

        foreach ($rates->stretches as $stretch) {
            $answer = $this->decision->over(
                $companies,
                $stretch['from'],
                $stretch['to'],
                $stretch['governing'],
                $in,
                RatesInForce::contestedRates($tax, $stretch['ambiguous']),
                $only,
                RatesInForce::contestedReliefs($stretch['ambiguous']),
                entity: $entity,
                naming: $naming,
            );

            $shapes += $answer['signatures'];
            $read = [...$read, ...$answer['attributes_read']];

            if ($answer['summed'] !== null) {
                $period?->addSum($answer['summed']);
                $unpriced ??= $answer['summed']->isComplete() && $answer['sales']?->isAvailable() === false ? $answer['sales'] : null;
            }

            foreach ($answer['groups'] as $group) {
                $groups[] = [...$group, 'from' => $stretch['from'], 'to' => $stretch['to']];
            }

            if ($answer['groups'] === [] && $answer['signatures'] > 0 && $answer['sales'] !== null) {
                $uncounted[] = $answer['sales'];
                $tooMany ??= [(string) $answer['problem'], (string) $answer['problem_ar']];
            }
        }

        $read = array_values(array_unique($read));
        sort($read);

        return [
            'groups' => $groups,
            'uncounted' => $uncounted,
            'shapes' => $shapes,
            'attributes_read' => $read,
            'too_many' => $tooMany,
            // Rates the books do not hold, or rates that are the authority's to publish. Failing
            // those, whatever else left one of the groups with no value.
            'unpriced' => $period === null || $period->isComplete() ? $unpriced ?? self::firstUnvalued($groups) : Metric::summed($period),
        ];
    }

    /** @param  list<array<string, mixed>>  $groups */
    private static function firstUnvalued(array $groups): ?Metric
    {
        foreach ($groups as $group) {
            if ($group['base'] instanceof Metric && ! $group['base']->isAvailable()) {
                return $group['base'];
            }
        }

        return null;
    }

    /**
     * The sale base split into what a rate was settled on, what a relief takes out of the tax, and
     * what neither was settled on.
     *
     * A shape whose rate was decided and whose currencies could not be summed is `unvalued`: there
     * is nothing to apply its rate to, and it is not a sale without a rate either.
     *
     * No total may be guessed. Where one shape on any side has no value, that side's total is
     * unavailable: the part that could be summed would understate exactly the quantity a reader is
     * checking, and with one shape it would be nought.
     *
     * @param  array{groups: list<array<string, mixed>>, uncounted: list<Metric>, shapes: int, attributes_read: list<string>, too_many: ?array{0: string, 1: string}, unpriced: ?Metric}  $sales
     * @return array{
     *     total: Metric, covered: Metric, relieved: Metric, uncovered: Metric,
     *     decided: int, without_tax: int, unvalued: int, undecided: int, by_reason: array<string, int>,
     *     groups: list<array<string, mixed>>, covered_rates: list<array<string, mixed>>,
     * }
     */
    private function classified(array $sales, ?Metric $refused, ?string $currency): array
    {
        $total = BigDecimal::zero();
        $of = ['covered' => BigDecimal::zero(), 'relieved' => BigDecimal::zero(), 'uncovered' => BigDecimal::zero()];
        $whole = ['covered' => true, 'relieved' => true, 'uncovered' => true];
        $shapes = ['covered' => 0, 'relieved' => 0, 'uncovered' => 0];
        $unvalued = 0;
        $byReason = [];
        $groups = [];
        $coveredRates = [];
        $totalWhole = true;

        foreach ($sales['groups'] as $group) {
            /** @var Metric $base */
            $base = $group['base'];
            $side = match ($group['state']) {
                RateDecision::DECIDED => 'covered',
                RateDecision::RELIEVED => 'relieved',
                default => 'uncovered',
            };
            $shapes[$side]++;

            if (self::isRecorded($base)) {
                $total = $total->plus(BigDecimal::of($base->decimal()));
                $of[$side] = $of[$side]->plus(BigDecimal::of($base->decimal()));
            } else {
                $totalWhole = false;
                $whole[$side] = false;
                $unvalued += $side === 'uncovered' ? 0 : 1;
            }

            if ($side === 'uncovered') {
                $byReason[(string) $group['state']] = ($byReason[(string) $group['state']] ?? 0) + 1;
            } elseif ($side === 'covered' && self::isRecorded($base)) {
                $coveredRates[] = [
                    'rule_key' => $group['rule_key'],
                    'rule_version_id' => $group['rule_version_id'],
                    'pack_version' => $group['pack_version'],
                    'rate' => $group['rate'],
                    'base' => (string) $base->decimal(),
                    'tax' => (string) $group['tax']->decimal(),
                    'lines' => $group['lines'],
                    'from' => $group['from'],
                    'to' => $group['to'],
                ];
            }

            $groups[] = [
                'attributes' => $group['attributes'],
                'from' => $group['from'],
                'to' => $group['to'],
                'lines' => $group['lines'],
                'kind_not_said' => $group['kind_not_said'],
                'base' => $base,
                'tax' => $group['tax'],
                'state' => $group['state'],
                'rule_key' => $group['rule_key'],
                'rule_version_id' => $group['rule_version_id'],
                'pack_version' => $group['pack_version'],
                'rate' => $group['rate'],
                'relief' => $group['relief'],
                'agreed_with' => $group['agreed_with'],
                'gaps' => $group['gaps'],
                'reason' => $group['reason'],
                'reason_ar' => $group['reason_ar'],
                'working' => $group['working'],
            ];
        }

        foreach ($sales['uncounted'] as $sold) {
            $totalWhole = $totalWhole && $sold->isAvailable();
            $total = $sold->isAvailable() ? $total->plus(BigDecimal::of($sold->decimal())) : $total;
        }

        $answered = [
            'decided' => $shapes['covered'] + $shapes['relieved'],
            'without_tax' => $shapes['relieved'],
            'unvalued' => $unvalued,
            'undecided' => $shapes['uncovered'],
            'by_reason' => $byReason,
            'groups' => $groups,
            'covered_rates' => $coveredRates,
        ];

        if ($refused !== null) {
            // Which kinds of sale are held is still worth listing. What they come to is not known.
            $answered['groups'] = array_map(static fn (array $group): array => [
                ...$group, 'base' => $refused, 'tax' => $group['tax'] === null ? null : $refused, 'working' => null,
            ], $groups);

            return ['total' => $refused, 'covered' => $refused, 'relieved' => $refused, 'uncovered' => $refused, ...$answered];
        }

        // Where one stretch could not be classified, how much of the period a rate covers is not
        // known either way, and the part that was classified is not the answer.
        $unclassified = $sales['too_many'] === null
            ? null
            : Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $sales['too_many'][0], [], $sales['too_many'][1]);

        $side = static fn (string $side): Metric => $unclassified ?? ($whole[$side]
            ? Metric::ok(Money::of($of[$side], (string) $currency), ['shapes' => $shapes[$side]])
            : $sales['unpriced']);

        return [
            'total' => $totalWhole ? Metric::ok(Money::of($total, (string) $currency)) : $sales['unpriced'],
            'covered' => $side('covered'),
            'relieved' => $side('relieved'),
            'uncovered' => $side('uncovered'),
            ...$answered,
        ];
    }

    /**
     * What each decided group comes to at its own rule's rate, added up.
     *
     * Reported as an **estimate**, never as a measurement, and carrying every rule version it was
     * computed from: §33 requires an approved rule version's calculations to be reproducible, and
     * a figure that does not name the versions behind it cannot be.
     *
     * Where some of the period's sales were settled and some were not, the estimate covers the
     * settled part and **says so in its own basis**, and so does an estimate that leaves out sales
     * whose value is not known. The alternative — withholding the figure entirely because one shape
     * of sale could not be placed — would leave an owner with nothing where the answer is "this
     * much, over this much of the business", which is §4's discipline about publishing a
     * denominator applied to a figure rather than to a score.
     *
     * @param  array{groups: list<array<string, mixed>>, uncounted: list<Metric>, shapes: int, attributes_read: list<string>, too_many: ?array{0: string, 1: string}, unpriced: ?Metric}  $sales
     * @param  array{total: Metric, covered: Metric, relieved: Metric, uncovered: Metric, decided: int, without_tax: int, unvalued: int, undecided: int, by_reason: array<string, int>, groups: list<array<string, mixed>>, covered_rates: list<array<string, mixed>>}  $classified
     */
    private function estimate(
        LegalEntity $entity,
        RatesInForce $rates,
        array $sales,
        array $classified,
        ?Metric $refused,
        ?string $currency,
        ?DocumentsThere $there,
    ): Metric {
        $clashes = $rates->ambiguous();

        if ($rates->listed() === [] && $clashes === []) {
            return $entity->jurisdiction_id === null
                ? Metric::unavailable(
                    Unavailable::NO_RATE_RULE_IN_FORCE,
                    'This legal entity names no jurisdiction, so no rule applies to it.',
                    [],
                    'لا يحدّد هذا الكيان القانوني ولاية قضائية، فلا تنطبق عليه قاعدة.',
                )
                : Metric::unavailable(
                    Unavailable::NO_RATE_RULE_IN_FORCE,
                    'No approved rule states a percentage rate for this jurisdiction over this period.',
                    [],
                    'لا توجد قاعدة معتمدة تنصّ على نسبة مئوية لهذه الولاية القضائية في هذه الفترة.',
                );
        }

        if ($refused !== null) {
            return $refused;
        }

        if ($sales['too_many'] !== null) {
            return Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $sales['too_many'][0], [], $sales['too_many'][1]);
        }

        $relieved = count(array_filter(
            $classified['groups'],
            static fn (array $group): bool => $group['state'] === RateDecision::RELIEVED && $group['tax']->isAvailable(),
        ));

        // A rate was settled for these sales and there is no value to apply it to.
        if ($classified['covered_rates'] === [] && $relieved === 0 && $classified['unvalued'] > 0) {
            return $sales['unpriced']->withMeta(['shapes' => $sales['shapes'], 'by_reason' => $classified['by_reason']]);
        }

        if ($classified['covered_rates'] === [] && $relieved === 0) {
            [$why, $whyAr] = match (true) {
                $sales['shapes'] === 0 && $there !== null => $there->nothingSold(),
                $sales['shapes'] === 0 => [
                    'There are no posted sales in this period for a rate to apply to.',
                    'لا توجد مبيعات مرحَّلة في هذه الفترة لتنطبق عليها نسبة.',
                ],
                $clashes !== [] => RulesInForce::whyAmbiguous($clashes),
                default => [
                    'No approved rate could be settled on any of this period\'s sales, so there is nothing to estimate from.',
                    'تعذّر تحديد نسبة معتمدة لأي من مبيعات هذه الفترة، فلا شيء يُبنى عليه التقدير.',
                ],
            };

            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                $why,
                ['shapes' => $sales['shapes'], 'by_reason' => $classified['by_reason']],
                $whyAr,
            );
        }

        // Each group was rounded once, on its own, so this is what somebody gets by adding them up.
        $amount = BigDecimal::zero();

        foreach ($classified['covered_rates'] as $row) {
            $amount = $amount->plus($row['tax']);
        }

        $covered = count($classified['covered_rates']) + $relieved;
        $whole = $covered === $sales['shapes'];
        [$left, $leftAr] = $classified['unvalued'] === 0
            ? ['No rate was settled on the rest.', 'ولم تُحدَّد نسبة لما تبقّى.']
            : ['The rest have no settled rate, or a value that could not be stated in one currency.',
                'وما تبقّى لم تُحدَّد له نسبة أو تعذّر بيان قيمته بعملة واحدة.'];

        [$open, $openAr] = $there?->whyOpen() ?? ['', ''];

        return Metric::estimated(
            Money::of($amount, (string) $currency),
            trim(($whole
                ? 'Each of this period\'s sales at the rate the rule approved for it, over all '.$sales['shapes'].' shapes of sale in the period.'
                : 'Each of this period\'s sales at the rate the rule approved for it, over '.$covered.' of the '.$sales['shapes'].' shapes of sale in the period. '.$left).' '.$open),
            [
                'rates' => $classified['covered_rates'],
                'shapes_covered' => $covered,
                'shapes_in_period' => $sales['shapes'],
                'covers_the_whole_period' => $whole && $open === '',
            ],
            trim(($whole
                ? 'كل مبيعات هذه الفترة بالنسبة التي اعتمدتها القاعدة لها، على جميع أشكال البيع في الفترة وعددها '.$sales['shapes'].'.'
                : 'كل مبيعات هذه الفترة بالنسبة التي اعتمدتها القاعدة لها، على '.$covered.' من أصل '.$sales['shapes'].' من أشكال البيع في الفترة. '.$leftAr).' '.$openAr),
        );
    }

    /**
     * The same estimate, without the recorded sales each rate was applied to. The tax goes with them:
     * it and the rate together say what the sales were.
     */
    private static function withoutTheSales(Metric $estimated): Metric
    {
        return isset($estimated->meta['rates'])
            ? $estimated->withMeta(['rates' => array_map(
                static fn (array $rate): array => array_diff_key($rate, ['base' => true, 'tax' => true, 'lines' => true]),
                $estimated->meta['rates'],
            )])
            : $estimated;
    }

    /**
     * A shape of sale for somebody who may read what was sold and not what it is worked out to owe.
     *
     * @param  array<string, mixed>  $shape
     * @return array<string, mixed>
     */
    private static function withoutTheModelledTax(array $shape, TaxDisclosure $disclosure): array
    {
        return [...$shape, 'tax' => $disclosure->withheldFromTheEstimate(), 'working' => null];
    }

    /**
     * What the estimate says should have been collected, less what was.
     *
     * A difference between two figures exists only when both do — never the one side on its own,
     * which would report the whole of the recorded tax as a discrepancy, and never nought, which
     * would report an agreement nobody tested.
     *
     * **And only where the estimate covers the whole period.** An estimate over three of five
     * shapes of sale, set against tax recorded on all five, produces a difference whose size is
     * mostly the two shapes nobody placed — a figure that looks like under-collection and is
     * arithmetic about coverage. Gated on the *count* of unsettled shapes rather than on their
     * value, because an unsettled shape whose base nets to nought through a credit note is still
     * a shape no rate was settled on. A shape whose value is unknown leaves the same hole.
     *
     * @param  array{total: Metric, covered: Metric, relieved: Metric, uncovered: Metric, decided: int, without_tax: int, unvalued: int, undecided: int, by_reason: array<string, int>, groups: list<array<string, mixed>>, covered_rates: list<array<string, mixed>>}  $classified
     */
    private function difference(Metric $estimated, Metric $collected, array $classified, ?string $currency): Metric
    {
        if (self::holdsForWhatIsMadeOfIt($collected)) {
            return $collected;
        }

        if (! $estimated->isAvailable() || ! self::isRecorded($collected) || $currency === null) {
            return Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'The difference is the estimate less the tax recorded.',
                [],
                'الفرق هو التقدير ناقص الضريبة المسجَّلة.',
            );
        }

        if ($classified['undecided'] > 0) {
            return Metric::unavailable(
                Unavailable::RATE_NOT_SETTLED,
                'No rate was settled on '.$classified['undecided'].' of this period\'s '.($classified['decided'] + $classified['undecided']).' shapes of sale, so the estimate covers less of the business than the recorded tax does and the two cannot be set against each other.',
                ['shapes_undecided' => $classified['undecided'], 'by_reason' => $classified['by_reason']],
                'لم تُحدَّد نسبة لـ'.$classified['undecided'].' من أصل '.($classified['decided'] + $classified['undecided']).' من أشكال البيع في هذه الفترة، فالتقدير يغطّي من النشاط أقل مما تغطّيه الضريبة المسجَّلة، ولا يمكن مقابلة أحدهما بالآخر.',
            );
        }

        if ($classified['unvalued'] > 0) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'The estimate leaves out sales whose value could not be stated in one currency, so it covers less of the business than the recorded tax does and the two cannot be set against each other.',
                ['shapes_without_a_value' => $classified['unvalued']],
                'يترك التقدير مبيعات تعذّر بيان قيمتها بعملة واحدة، فهو يغطّي من النشاط أقل مما تغطّيه الضريبة المسجَّلة، ولا يمكن مقابلة أحدهما بالآخر.',
            );
        }

        // An estimate less a fact is an estimate: the result can be no more certain than the
        // least certain of its parts, and labelling it `ok` would launder one into the other.
        return Metric::estimated(
            Money::of(
                BigDecimal::of($estimated->decimal())->minus(BigDecimal::of($collected->decimal())),
                $currency,
            ),
            'An estimate less the tax actually recorded. No more certain than the estimate it is derived from, and a difference can come from either side: the estimate is built on the sale lines and the record on Odoo\'s own tax rows.',
            ['currency' => $currency],
            'تقدير ناقص الضريبة المسجَّلة فعلاً. وليس أوثق من التقدير المشتق منه، وقد ينشأ الفرق من أي من الطرفين: التقدير مبني على سطور البيع والمسجَّل على صفوف الضريبة في أودو نفسها.',
        );
    }
}
