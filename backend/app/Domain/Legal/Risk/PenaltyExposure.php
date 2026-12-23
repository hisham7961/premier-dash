<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRisk;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the business might have to pay, rolled up — V4 §21 R21.16, §4 R4.13 and R4.14.
 *
 * *"Roll penalty exposure up per legal entity, jurisdiction and period, excluding unverified
 * penalties and never adding two mutually exclusive penalties together, and gate the figures behind
 * the financial-exposure permission."*
 *
 * Four separations do the work here, and each of them exists because collapsing it produces a
 * number that reads as a fact and is not one.
 *
 * ## 1. A potential penalty is not an imposed one (§35)
 *
 * Two figures come back, never one. `imposed` is money an authority has actually imposed or the
 * business has agreed — {@see RiskVocabulary::IMPOSED_BASES} plus the agreed basis. `potential` is
 * what approved rules say the exposure could be. Adding them gives a figure that is neither: part
 * liability, part estimate, labelled as whichever the reader assumes. So they are summed
 * separately and published separately, and only `potential` is ever called an estimate.
 *
 * ## 2. Two penalties that cannot both apply are not a sum (R4.14)
 *
 * Statutes commonly provide alternative penalties for one breach — a fixed fine *or* a percentage
 * of the tax, whichever the authority elects. Only one will ever be paid. Adding them produces a
 * figure no sequence of events in the world can yield, and it is always too large.
 *
 * `penalty_exclusivity_group` declares the alternatives. Within a group, this resolves:
 *
 * - **One governs.** Where exactly one member is settled — established by a reviewer or determined
 *   by an authority, {@see RiskVocabulary::SETTLED} — that member is the answer and the rest are
 *   listed as excluded. Somebody has decided; the register should say what they decided.
 * - **Nobody has decided.** Where every member stands at the same determination, the group
 *   contributes the band its members bound: low is the smallest, high is the largest. This is
 *   R4.14's *"or the range they bound"*, and it is the only honest answer — the maximum overstates
 *   what is owed and the minimum understates it, while the band states exactly what is known.
 *
 * The excluded alternatives travel in the trace either way, by id and rule version, so a reader can
 * see which other penalty the law allows and which one this figure assumed.
 *
 * ## 3. A rule that states a band is published as a band (R4.13)
 *
 * A statute that reads *"not less than 1,000 and not more than 5,000"* gives no single figure. The
 * risk records both ends and this publishes both, through `Metric::range`. Where any contributing
 * group or rule gives a band, the total is a band: the lows sum into the low and the highs into the
 * high, which is correct because each group independently lands somewhere inside its own band.
 *
 * ## 4. An unverified penalty is not in the total
 *
 * A risk whose provenance is `ai_proposed` is a proposal, not a finding — the same line
 * {@see LegalEntityFact::authoritative()} draws, and §33's. It is excluded from every
 * figure and **counted** in `excluded.unverified`, because a silent exclusion is how a register
 * comes to under-report. Closed risks are excluded on the same terms and counted the same way: a
 * resolved risk is not exposure, but a reader is entitled to know how many were set aside.
 *
 * ## Money is never added by looping
 *
 * {@see MoneySum} converts each contribution at the risk's own detection date, or at the day an
 * authority decided it where one has, and records, rather than throws on, every amount it could not price. An incomplete sum is
 * `Metric::unavailable(MISSING_EXCHANGE_RATE)` carrying the summary — never a partial total, which
 * is a figure missing an unknown number of rows and looks exactly like a complete one.
 *
 * ## Withholding happens last
 *
 * Every figure is computed, then replaced by {@see self::withheld()} for a reader without
 * `legal.view_financial_exposure`. Last, so the shape of the answer does not depend on who is
 * asking: the jurisdictions, the counts and the exclusions are all still there, and only the money
 * says "not yours to see". A payload that is shorter for some readers is one where a missing key
 * reads as a figure of nought.
 */
final class PenaltyExposure
{
    /** What a total of penalties that may come rests on. Some of them come from a rule and some were assumed. */
    private const MAY_COME = [
        'en' => 'Penalties that may come, added up from the risks recorded over this period. Nobody has imposed them, and they admit no fault.',
        'ar' => 'غرامات قد تُفرض، جُمعت من المخاطر المسجَّلة خلال هذه الفترة. لم يفرضها أحد، وليست إقراراً بمخالفة.',
    ];

    /** The entity's company whose exchange rates price a penalty stated in another currency. */
    private ?int $ratesOf = null;

    public function __construct(private readonly ?CurrencyConverter $converter = null) {}

    /**
     * The exposure for one legal entity over one period.
     *
     * @param  string  $from  inclusive, as a date string
     * @param  string  $to  inclusive
     * @return array<string, mixed>
     */
    public function for(
        LegalEntity $entity,
        string $from,
        string $to,
        RiskDisclosure $disclosure,
        ?int $jurisdictionId = null,
    ): array {
        // One answer to which currency, shared with the tax position and the derived figures: the
        // entity's own functional currency, else the one its verified companies agree on.
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);
        $this->ratesOf = $currency === null ? null : EntityBooks::ratesOf($companies, $currency);

        $risks = $this->risks($entity, $from, $to, $jurisdictionId);

        $counted = $risks->reject(static fn (LegalRisk $r): bool => $r->isProposal() || $r->isClosed());

        $excluded = [
            'unverified' => $risks->filter(static fn (LegalRisk $r): bool => $r->isProposal())->count(),
            'closed' => $risks->filter(static fn (LegalRisk $r): bool => $r->isClosed())->count(),

            /*
             * From the counted population, not from every row in scope. Read off `$risks` it
             * described rows the total never tried to price — eight resolved risks with no penalty
             * recorded were reported as eight figures missing from a complete two-risk estimate, and
             * each of them was already counted under `closed`, so the buckets summed to more than
             * the number of risks set aside.
             */
            'no_amount' => $this->reasonsForNoAmount($counted),
            'mutually_exclusive' => [],
        ];

        if ($currency === null) {
            // No single currency to state a total in. An entity whose verified companies disagree
            // and which declares no functional currency has no answer to "how much", and inventing
            // one by picking a company's currency would publish a figure in a unit nobody chose.
            $answer = [
                'currency' => null,
                'potential' => Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This legal entity declares no functional currency and its verified companies do not agree on one, so there is no currency to total the exposure in.',
                    ['verified_companies' => count($companies)],
                    'لا تُعلن هذه الجهة القانونية عملةً وظيفية، ولا تتفق شركاتها المُوثَّقة على عملة واحدة، فلا توجد عملة يُجمَع بها التعرُّض.',
                ),
                'imposed' => Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'This legal entity declares no functional currency and its verified companies do not agree on one.',
                    ['verified_companies' => count($companies)],
                    'لا تُعلن هذه الجهة القانونية عملةً وظيفية، ولا تتفق شركاتها المُوثَّقة على عملة واحدة.',
                ),
                'by_jurisdiction' => [],
            ];
        } else {
            $groups = $this->resolveExclusivity($counted, $currency, $disclosure);
            $excluded['mutually_exclusive'] = $groups['excluded'];

            $answer = [
                'currency' => $currency,
                'potential' => $this->total($groups['potential'], $currency),
                'imposed' => $this->total($groups['imposed'], $currency, imposed: true),
                'by_jurisdiction' => $this->byJurisdiction($groups['potential'], $groups['imposed'], $currency),
            ];
        }

        return [
            'legal_entity_id' => (int) $entity->id,
            'from' => $from,
            'to' => $to,
            'jurisdiction_id' => $jurisdictionId,
            'currency' => $answer['currency'],

            // Named so no client can mistake one for the other. `potential` is always an estimate
            // or a band; `imposed` is the only one that is a liability.
            'potential' => $this->gate($answer['potential'], $disclosure),
            'imposed' => $this->gate($answer['imposed'], $disclosure),
            'by_jurisdiction' => array_map(
                fn (array $row): array => [
                    ...$row,
                    'potential' => $this->gate($row['potential'], $disclosure),
                    'imposed' => $this->gate($row['imposed'], $disclosure),
                ],
                $answer['by_jurisdiction'],
            ),

            'counted' => $counted->count(),
            'excluded' => $excluded,

            // So a client can badge the whole block rather than inferring the gate from a reason
            // code on every figure in it.
            'may_read_financial_exposure' => $disclosure->exposure,

            /*
             * §35's sentence, published rather than left to each client to write. A client that
             * renders the potential figure without it has published an estimate as a liability,
             * and the one place to stop that is here.
             */
            'caveat' => 'A potential penalty is an estimate from an approved rule. It is not an imposed penalty, an assessment, or an admission of fault.',
            'caveat_ar' => 'الغرامة المحتملة تقدير مبني على قاعدة معتمدة. وهي ليست غرامة مفروضة ولا ربطًا ولا إقرارًا بالمخالفة.',
        ];
    }

    /**
     * What the two totals are added up from, for one legal entity and one period.
     *
     * One entry for each penalty that counts, with its bounds, the day it is dated on and the risks
     * it came from. Several risks stand behind one entry where only one of their penalties can apply
     * and nobody has decided which. Without a currency to state a total in there is no total, and so
     * nothing it is made of.
     *
     * Whoever asks has to have settled first that the reader may see the amounts.
     *
     * @return array{potential: list<array<string, mixed>>, imposed: list<array<string, mixed>>}
     */
    public function counted(LegalEntity $entity, string $from, string $to, ?int $jurisdictionId = null): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        if ($currency === null) {
            return ['potential' => [], 'imposed' => []];
        }

        $this->ratesOf = EntityBooks::ratesOf($companies, $currency);
        $resolved = $this->resolveExclusivity(
            $this->risks($entity, $from, $to, $jurisdictionId)->reject(static fn (LegalRisk $r): bool => $r->isProposal() || $r->isClosed()),
            $currency,
            new RiskDisclosure(exposure: false, parties: false),
        );

        return ['potential' => $resolved['potential'], 'imposed' => $resolved['imposed']];
    }

    /**
     * The exposure month by month, as a series a forecaster can read — R21.21.
     *
     * Returns the bucket-to-amount map and the rule versions the amounts rest on, and nothing else:
     * the projecting is done by `ForecastEngine`, which lives in a module this one may not depend
     * on, so a controller composes the two. What is built here is the part that is a question about
     * the register — which risks, over which months, at what figure — and that is a query.
     *
     * ## What is deliberately left out of the series
     *
     * **Imposed penalties.** `CashFlowEngine` keeps the same separation and for the same reason: an
     * amount an authority has already imposed is a liability with a date, not a thing to project.
     * Projecting it would put it in the forecast AND in the imposed total, and an owner adding the
     * two would count it twice.
     *
     * **A model's proposals, and closed risks**, on the same terms as every other figure here.
     *
     * **A band's upper end.** A month that holds a band contributes its LOW bound and says so in
     * `banded_buckets`, because a series is one number per bucket and the honest one to project
     * from is the floor. A forecaster handed midpoints would be fitting a trend through figures
     * nobody computed.
     *
     * ## And the alternatives are resolved first
     *
     * The series is built from {@see self::resolveExclusivity()}'s contributions, not from the raw
     * risks, and that is a correction: built from the risks it summed two penalties the law offers
     * as alternatives, publishing — in the same register, for the same period — a monthly figure
     * higher than the exposure screen's own band ceiling, with nothing in either payload saying
     * which of them had resolved the group. R4.14's refusal is not about one endpoint; it is about
     * the arithmetic, and the arithmetic now happens in one place.
     *
     * @return array{buckets: array<string, string>, currency: string|null, currency_decimals: int|null, rule_versions: list<int>, banded_buckets: list<string>, contributions: int, unpriceable: int, unavailable_reason: string|null}
     */
    public function seriesFor(LegalEntity $entity, string $from, string $to, ?int $jurisdictionId = null): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);
        $this->ratesOf = $currency === null ? null : EntityBooks::ratesOf($companies, $currency);
        $risks = $this->risks($entity, $from, $to, $jurisdictionId);

        $priceable = $risks->filter(static fn (LegalRisk $r): bool => $r->hasPenalty()
            && ! $r->isProposal()
            && ! $r->isClosed()
            && ! $r->isImposedPenalty()
            && (string) $r->penalty_basis !== RiskVocabulary::AGREED);

        if ($currency === null) {
            /*
             * No currency to state the series in, and said rather than shown as an empty one. Every
             * priced penalty used to be dropped silently here — the loop tested the currency per
             * risk and `continue`d — so an entity whose verified companies disagree reported a
             * register full of recorded penalties as having nothing to project, with
             * `contributions: 0` and no reason beside it.
             */
            return [
                'buckets' => [],
                'currency' => null,
                'currency_decimals' => null,
                'rule_versions' => [],
                'banded_buckets' => [],
                'contributions' => 0,
                'unpriceable' => $priceable->count(),
                'unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE,
            ];
        }

        // The alternatives resolved before anything is added, in the one place that resolves them.
        $resolved = $this->resolveExclusivity(
            $priceable,
            $currency,
            new RiskDisclosure(exposure: false, parties: false),
        );

        $buckets = [];
        $banded = [];
        $contributions = 0;
        $unpriceable = 0;
        $converter = $this->converter ?? CurrencyConverter::make();

        foreach ($resolved['potential'] as $contribution) {
            $bucket = CarbonImmutable::parse((string) $contribution['date'])->format('Y-m');

            try {
                $priced = $converter->convertRaw(
                    (string) $contribution['low'],
                    (string) $contribution['currency'],
                    $currency,
                    CarbonImmutable::parse((string) $contribution['date']),
                    $this->ratesOf,
                );
            } catch (\Throwable) {
                // Counted, not dropped: a series missing an unknown number of months is a trend
                // through a hole, and the hole is what the reader needs to be told about.
                $unpriceable++;

                continue;
            }

            $buckets[$bucket] = (string) $priced->amount->plus($buckets[$bucket] ?? '0');
            $contributions++;

            if (($contribution['band'] ?? false) === true && ! in_array($bucket, $banded, true)) {
                $banded[] = $bucket;
            }
        }

        ksort($buckets);
        sort($banded);

        return [
            'buckets' => $buckets,

            // The unit. Published because every other money figure in this module carries one, and
            // a bare decimal string on a chart is a number a reader supplies their own currency for.
            'currency' => $currency,
            'currency_decimals' => CurrencyPrecision::for($currency),
            'rule_versions' => $this->ruleVersionsOf($priceable),
            'banded_buckets' => $banded,
            'contributions' => $contributions,
            'unpriceable' => $unpriceable,
            'unavailable_reason' => null,
        ];
    }

    /**
     * The rule versions a set of risks cites, in order — R21.21's "rule versions used".
     *
     * Both of a risk's rules: the one it breaches, and the one its penalty was worked out from.
     *
     * @param  Collection<int, LegalRisk>  $risks
     * @return list<int>
     */
    private function ruleVersionsOf(Collection $risks): array
    {
        $versions = [];

        foreach ($risks as $risk) {
            foreach ([$risk->legal_rule_version_id, $risk->penalty_rule_version_id] as $versionId) {
                if ($versionId !== null) {
                    $versions[(int) $versionId] = true;
                }
            }
        }

        $out = array_map(intval(...), array_keys($versions));
        sort($out);

        return $out;
    }

    /**
     * The risks in scope.
     *
     * `LegalEntityScope` is on the model, so this adds the period and the optional jurisdiction and
     * nothing else: a second scope clause written here is a second place for the scope to be
     * forgotten. Dated on `detected_on` — when somebody noticed — because a period is a question
     * about what was found in it, not about when the law was written. One an authority decided a fine
     * on is dated on the day of that decision, because it is owed from that day.
     *
     * @return Collection<int, LegalRisk>
     */
    private function risks(LegalEntity $entity, string $from, string $to, ?int $jurisdictionId): Collection
    {
        return LegalRisk::query()
            ->where('legal_entity_id', $entity->id)
            ->whereRaw('coalesce(penalty_imposed_on, detected_on) between ? and ?', [$from, $to])
            ->when($jurisdictionId !== null, fn ($q) => $q->whereIn('jurisdiction_id', Jurisdiction::idsWithin($jurisdictionId)))
            ->with(['jurisdiction:id,name,name_ar', 'ruleVersion:id,legal_rule_id,version_label'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Why risks in scope carry no figure, counted by reason.
     *
     * R21.9: an unavailable reason rather than a zero. A risk with no penalty recorded and no
     * reason why is a gap in the register, and it is counted under `not_recorded` rather than
     * folded in with the ones that explain themselves.
     *
     * @param  Collection<int, LegalRisk>  $risks
     * @return array<string, int>
     */
    private function reasonsForNoAmount(Collection $risks): array
    {
        $reasons = [];

        foreach ($risks as $risk) {
            if ($risk->hasPenalty()) {
                continue;
            }

            $reason = is_string($risk->amount_unavailable_reason) && $risk->amount_unavailable_reason !== ''
                ? $risk->amount_unavailable_reason
                : 'not_recorded';

            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
        }

        ksort($reasons);

        return $reasons;
    }

    /**
     * Resolve each exclusivity group down to one contribution, and split imposed from potential.
     *
     * Returns contributions rather than totals, because the per-jurisdiction breakdown needs the
     * same resolved set and resolving twice is how two figures on one screen come to disagree.
     *
     * @param  Collection<int, LegalRisk>  $risks
     * @return array{potential: list<array<string, mixed>>, imposed: list<array<string, mixed>>, excluded: list<array<string, mixed>>}
     */
    private function resolveExclusivity(Collection $risks, string $currency, RiskDisclosure $disclosure): array
    {
        $potential = [];
        $imposed = [];
        $excluded = [];

        [$grouped, $alone] = $this->partitionByGroup($risks);

        foreach ($alone as $risk) {
            $contribution = $this->contribution($risk);

            if ($contribution === null) {
                continue;
            }

            if ($risk->isImposedPenalty() || (string) $risk->penalty_basis === RiskVocabulary::AGREED) {
                $imposed[] = $contribution;

                continue;
            }

            $potential[] = $contribution;
        }

        foreach ($grouped as $key => $members) {
            $withFigures = array_values(array_filter(
                $members,
                static fn (LegalRisk $r): bool => $r->hasPenalty(),
            ));

            if ($withFigures === []) {
                continue;
            }

            /*
             * ── An imposed alternative ends the question ──
             *
             * The authority has elected which of the alternatives applies, so that one is owed and
             * the others are excluded by their decision rather than by a judgement of this
             * engine's. This branch is read FIRST, before the settled one, and both the order and
             * the branch were missing: without it a settled *potential* alternative governed over
             * an authority-imposed sibling, and the imposed amount then appeared in no figure at
             * all — not in `imposed`, not in `potential` — while a band drawn across the group
             * published it as the top of an estimate. Two §35 breaches at once, in a module whose
             * whole point is keeping those two kinds of money apart.
             */
            $decided = array_values(array_filter(
                $withFigures,
                static fn (LegalRisk $r): bool => $r->isImposedPenalty()
                    || (string) $r->penalty_basis === RiskVocabulary::AGREED,
            ));

            $settled = array_values(array_filter(
                $withFigures,
                static fn (LegalRisk $r): bool => $r->isSettled(),
            ));

            $governing = null;
            $because = 'settled';

            if ($decided !== []) {
                /*
                 * More than one imposed penalty in one exclusivity group is a contradiction nobody
                 * can resolve from here: either the group is wrong or the authority imposed both,
                 * and both answers need a person. The largest governs — the conservative reading —
                 * and every one of them is named in the trace, so the contradiction is visible
                 * rather than averaged away.
                 */
                $governing = $this->largestOf($decided, $currency);
                $because = 'imposed';
            } elseif (count($settled) === 1) {
                $governing = $settled[0];
            } elseif (count($withFigures) === 1) {
                $governing = $withFigures[0];
            }

            if ($governing instanceof LegalRisk) {
                $contribution = $this->contribution($governing);

                if ($contribution !== null) {
                    $others = array_values(array_filter(
                        $withFigures,
                        static fn (LegalRisk $r): bool => $r->id !== $governing->id,
                    ));

                    if ($others !== []) {
                        $excluded[] = $this->exclusionTrace(
                            (string) $key,
                            $governing,
                            $others,
                            $because,
                            $disclosure,
                        );
                    }

                    if ($governing->isImposedPenalty() || (string) $governing->penalty_basis === RiskVocabulary::AGREED) {
                        $imposed[] = $contribution;
                    } else {
                        $potential[] = $contribution;
                    }
                }

                continue;
            }

            /*
             * Nobody has decided which of these applies, so the group contributes the band its
             * members bound. Every member is named in the trace — none of them is "the excluded
             * one", because the answer assumed none of them in particular. By here no member can be
             * imposed or agreed: the branch above took every group that held one.
             */
            $band = $this->bandAcross($withFigures, $currency);

            if ($band !== null) {
                $potential[] = $band;
                $excluded[] = $this->exclusionTrace((string) $key, null, $withFigures, 'undecided', $disclosure);
            }
        }

        return ['potential' => $potential, 'imposed' => $imposed, 'excluded' => $excluded];
    }

    /**
     * Split the risks into exclusivity groups and the ones that compete with nothing.
     *
     * Grouped by jurisdiction as well as by the declared group name, because a group name is
     * declared on a rule and the same rule applies in more than one place: two penalties in two
     * jurisdictions are both owed, whatever they are called.
     *
     * @param  Collection<int, LegalRisk>  $risks
     * @return array{0: array<string, list<LegalRisk>>, 1: list<LegalRisk>}
     */
    private function partitionByGroup(Collection $risks): array
    {
        $grouped = [];
        $alone = [];

        foreach ($risks as $risk) {
            $group = $risk->penalty_exclusivity_group;

            if (! is_string($group) || $group === '') {
                $alone[] = $risk;

                continue;
            }

            $key = ($risk->jurisdiction_id === null ? 'none' : (string) $risk->jurisdiction_id).'::'.$group;
            $grouped[$key][] = $risk;
        }

        return [$grouped, $alone];
    }

    /**
     * One risk's contribution to a total: its bounds, its currency, and its date.
     *
     * A point amount contributes the same figure at both ends — see
     * {@see LegalRisk::penaltyBounds()} — so a caller never branches on whether a risk is a band.
     *
     * @return array<string, mixed>|null
     */
    private function contribution(LegalRisk $risk): ?array
    {
        $bounds = $risk->penaltyBounds();

        if ($bounds === null || ! is_string($risk->penalty_currency) || $risk->penalty_currency === '') {
            return null;
        }

        return [
            'low' => $bounds[0],
            'high' => $bounds[1],
            'currency' => strtoupper($risk->penalty_currency),
            'date' => $risk->countedOn()?->toDateString() ?? CarbonImmutable::now()->toDateString(),
            'jurisdiction_id' => $risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id,
            'jurisdiction' => $risk->jurisdiction?->name,
            'jurisdiction_ar' => $risk->jurisdiction?->name_ar,
            'risk_ids' => [(int) $risk->id],
            'band' => $risk->isPenaltyBand(),
        ];
    }

    /**
     * The largest of several decided alternatives, priced into the reporting currency.
     *
     * Used only where one exclusivity group holds more than one imposed or agreed penalty, which is
     * a contradiction: either the group is wrong or an authority imposed two alternatives. The
     * conservative reading governs, and the trace names every one of them, so a person can see the
     * contradiction rather than meeting an average of it.
     *
     * An unpriceable member cannot be compared, so the first decided member is returned and the
     * total refuses on its own — which is the right failure, because a figure chosen from a partial
     * comparison is a figure chosen by which currency had a rate on file.
     *
     * @param  list<LegalRisk>  $decided
     */
    private function largestOf(array $decided, string $currency): LegalRisk
    {
        $converter = $this->converter ?? CurrencyConverter::make();

        $largest = $decided[0];
        $largestAmount = null;

        foreach ($decided as $risk) {
            $bounds = $risk->penaltyBounds();

            if ($bounds === null || ! is_string($risk->penalty_currency)) {
                continue;
            }

            try {
                $priced = $converter->convertRaw(
                    $bounds[1],
                    strtoupper($risk->penalty_currency),
                    $currency,
                    $risk->countedOn() ?? CarbonImmutable::now(),
                    $this->ratesOf,
                );
            } catch (\Throwable) {
                return $decided[0];
            }

            if ($largestAmount === null || $priced->amount->isGreaterThan($largestAmount)) {
                $largestAmount = $priced->amount;
                $largest = $risk;
            }
        }

        return $largest;
    }

    /**
     * The band a group of undecided alternatives bounds, in the reporting currency.
     *
     * Comparing amounts means converting them, and a member whose currency has no rate on file
     * makes the comparison unanswerable rather than merely incomplete: without it there is no
     * telling whether it is the largest. So the whole group becomes one unpriceable contribution,
     * which {@see self::total()} turns into an unavailable total rather than a smaller one.
     *
     * @param  list<LegalRisk>  $members
     * @return array<string, mixed>|null
     */
    private function bandAcross(array $members, string $currency): ?array
    {
        $converter = $this->converter ?? CurrencyConverter::make();

        $low = null;
        $high = null;
        $ids = [];
        $date = null;
        $jurisdiction = $members[0] ?? null;

        foreach ($members as $member) {
            $contribution = $this->contribution($member);

            if ($contribution === null) {
                continue;
            }

            $ids[] = (int) $member->id;
            $on = CarbonImmutable::parse((string) $contribution['date']);
            $date ??= $on;

            foreach (['low', 'high'] as $end) {
                try {
                    $priced = $converter->convertRaw(
                        (string) $contribution[$end],
                        (string) $contribution['currency'],
                        $currency,
                        $on,
                        $this->ratesOf,
                    );
                } catch (\Throwable) {
                    /*
                     * Unpriceable. Hand this member back in its own currency and stop: the total
                     * will try the same conversion, fail, and refuse. That is the point — without a
                     * rate there is no telling whether this member is the largest, so a band drawn
                     * from the members that did price would be a band with an unknown outside it.
                     */
                    return [...$contribution, 'risk_ids' => $ids, 'unpriceable' => true];
                }

                $decimal = $priced->amount;

                if ($low === null || $decimal->isLessThan($low)) {
                    $low = $decimal;
                }

                if ($high === null || $decimal->isGreaterThan($high)) {
                    $high = $decimal;
                }
            }
        }

        if ($low === null || $high === null || $ids === []) {
            return null;
        }

        return [
            'low' => (string) $low,
            'high' => (string) $high,

            // Already in the reporting currency, so the sum converts it at a rate of one.
            'currency' => $currency,
            'date' => ($date ?? CarbonImmutable::now())->toDateString(),
            'jurisdiction_id' => $jurisdiction?->jurisdiction_id === null ? null : (int) $jurisdiction->jurisdiction_id,
            'jurisdiction' => $jurisdiction?->jurisdiction?->name,
            'jurisdiction_ar' => $jurisdiction?->jurisdiction?->name_ar,
            'risk_ids' => $ids,
            'band' => true,
        ];
    }

    /**
     * What a reader is told about one group's excluded alternatives — R4.14's trace.
     *
     * The titles pass through the parties gate, because a risk's title is where the facts of a
     * dispute live and those facts name people. A reader entitled to the figure but not to the
     * parties still sees how many alternatives the law allows and which rule versions they cite,
     * which is what makes the figure checkable without naming anyone.
     *
     * @param  list<LegalRisk>  $others
     * @return array<string, mixed>
     */
    private function exclusionTrace(
        string $key,
        ?LegalRisk $governing,
        array $others,
        string $because,
        RiskDisclosure $disclosure,
    ): array {
        return [
            'group' => explode('::', $key)[1] ?? $key,
            'jurisdiction_id' => $governing?->jurisdiction_id === null ? null : (int) $governing->jurisdiction_id,

            // `settled`: one alternative is established or determined, so it governs and the rest
            // do not count. `undecided`: nobody has decided, so the band stands for all of them.
            'because' => $because,
            'governing_risk_id' => $governing === null ? null : (int) $governing->id,
            'alternatives' => array_map(
                static fn (LegalRisk $risk): array => [
                    'risk_id' => (int) $risk->id,
                    'title' => $disclosure->parties ? $risk->title : null,
                    'title_ar' => $disclosure->parties ? $risk->title_ar : null,
                    'masked' => ! $disclosure->parties,

                    // Each reading's own figure, so that the band above them can be checked.
                    'penalty' => $disclosure->exposure ? RiskMoney::penalty($risk) : null,
                    'rule_version_id' => $risk->legal_rule_version_id === null ? null : (int) $risk->legal_rule_version_id,
                    'rule_version_label' => $risk->ruleVersion?->version_label,
                    'determination' => (string) $risk->determination,
                ],
                $others,
            ),
        ];
    }

    /**
     * Sum a set of contributions into one figure.
     *
     * Two sums, one per end of the band, so a mixture of points and bands totals correctly: each
     * group lands somewhere inside its own band independently, so the lows sum into the low and the
     * highs into the high. Where the two ends agree the answer is a single figure; where they
     * differ it is a {@see Metric::range}, which is the state R4.21 added for exactly this.
     *
     * `$imposed` decides the state the answer wears rather than how it is computed. An imposed
     * penalty is a measured amount an authority set, so it is `ok`; a potential one is modelled
     * from a rule, so §35 forbids publishing it in the state a posted amount uses.
     *
     * @param  list<array<string, mixed>>  $contributions
     */
    private function total(
        array $contributions,
        string $currency,
        bool $imposed = false,
        ?string $within = null,
    ): Metric {
        if ($contributions === []) {
            /*
             * Nothing to total. Not a penalty of nought: a register with no priced penalties in a
             * period and a register whose penalties come to nothing are different facts, and §4
             * forbids publishing the second when the first is true.
             *
             * `$within` names what the sentence is about, and it is not decoration. The same method
             * answers the entity's total and each jurisdiction row, and with one entity-wide
             * sentence a jurisdiction holding no imposed penalty published "no authority has
             * imposed a penalty on this entity" — beside a sibling row showing one, in the same
             * payload, which every client renders verbatim because the server's own `detail` wins
             * over any dictionary entry.
             */
            $scope = $within ?? 'this entity';
            $scopeAr = $within === null ? 'هذه الجهة' : $within;

            return $imposed
                ? Metric::unavailable(
                    Unavailable::NOT_YET_MEASURED,
                    'No authority has imposed a penalty on '.$scope.' in this period, and none has been agreed.',
                    ['contributions' => 0, 'within' => $within],
                    'لم تفرض أي جهة غرامةً على '.$scopeAr.' في هذه الفترة، ولم يُتفق على أي غرامة.',
                )
                : Metric::unavailable(
                    Unavailable::NOT_YET_MEASURED,
                    'No penalty figure is recorded against any risk of '.$scope.' in this period.',
                    ['contributions' => 0, 'within' => $within],
                    'لا توجد أي غرامة مسجَّلة على أي مخاطرة في '.$scopeAr.' في هذه الفترة.',
                );
        }

        $converter = $this->converter ?? CurrencyConverter::make();

        $low = new MoneySum($currency, $converter);
        $high = new MoneySum($currency, $converter);

        $bands = 0;

        foreach ($contributions as $contribution) {
            $on = CarbonImmutable::parse((string) $contribution['date']);

            $low->add((string) $contribution['low'], (string) $contribution['currency'], $on, $this->ratesOf);
            $high->add((string) $contribution['high'], (string) $contribution['currency'], $on, $this->ratesOf);

            if (($contribution['band'] ?? false) === true) {
                $bands++;
            }
        }

        if (! $low->isComplete() || ! $high->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $low->failureSummary() ?? $high->failureSummary(),
                [],
                $low->failureSummaryAr() ?? $high->failureSummaryAr(),
            );
        }

        $meta = [
            'contributions' => $low->contributions(),
            'bands' => $bands,
        ];

        $lowMoney = Money::of($low->total()->amount, $currency);
        $highMoney = Money::of($high->total()->amount, $currency);

        if ($lowMoney->amount->isEqualTo($highMoney->amount)) {
            // Every contribution was a point, or the bands happened to coincide.
            return $imposed
                ? Metric::ok($lowMoney, $meta)
                : Metric::estimated($lowMoney, self::MAY_COME['en'], $meta, self::MAY_COME['ar']);
        }

        /*
         * The schema forbids a band on an imposed or agreed basis — an authority that imposed a
         * penalty imposed a number — so this branch is reached only by potential exposure. The
         * assertion is left to the constraint rather than repeated here as a guard that could
         * drift away from it.
         */
        return Metric::range($lowMoney, $highMoney, self::MAY_COME['en'], $meta, self::MAY_COME['ar']);
    }

    /**
     * The same two figures per jurisdiction — R21.16's second axis.
     *
     * Grouped from the resolved contributions rather than re-queried, so the parts add up to the
     * whole by construction. A contribution with no jurisdiction is reported under `null` rather
     * than dropped: a penalty under nobody's named law is still money.
     *
     * @param  list<array<string, mixed>>  $potential
     * @param  list<array<string, mixed>>  $imposed
     * @return list<array<string, mixed>>
     */
    private function byJurisdiction(array $potential, array $imposed, string $currency): array
    {
        $keys = [];

        foreach ([...$potential, ...$imposed] as $contribution) {
            $id = $contribution['jurisdiction_id'];
            $keys[$id === null ? 'none' : (string) $id] = [
                'jurisdiction_id' => $id,
                'jurisdiction' => $contribution['jurisdiction'],
                'jurisdiction_ar' => $contribution['jurisdiction_ar'],
            ];
        }

        ksort($keys);

        $rows = [];

        foreach ($keys as $key => $names) {
            /*
             * `(string) $key` because `ksort` silently retypes a numeric-string key to an integer,
             * so a strict comparison against the key as PHP now holds it answers false for every
             * jurisdiction — and every per-jurisdiction figure came back as "nothing recorded"
             * while the total was right, which is the worst shape of wrong on a compliance screen.
             */
            $id = (string) $key;
            $matches = static fn (array $c): bool => ($c['jurisdiction_id'] === null ? 'none' : (string) $c['jurisdiction_id']) === $id;

            // The jurisdiction's own name in the sentence, so an empty row says what is empty.
            $within = is_string($names['jurisdiction']) && $names['jurisdiction'] !== ''
                ? $names['jurisdiction']
                : 'this jurisdiction';

            $rows[] = [
                ...$names,
                'potential' => $this->total(array_values(array_filter($potential, $matches)), $currency, within: $within),
                'imposed' => $this->total(array_values(array_filter($imposed, $matches)), $currency, imposed: true, within: $within),
            ];
        }

        return $rows;
    }

    /** Replace a figure with a named refusal for a reader without the exposure grant. */
    private function gate(Metric $metric, RiskDisclosure $disclosure): Metric
    {
        return $disclosure->exposure ? $metric : self::withheld(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);
    }

    /**
     * A figure withheld by name, in the shape §4 settled on.
     *
     * The same three lines as {@see TaxPosition}: the reason code a client
     * already translates, the permission in the meta so a client can say which grant is missing,
     * and the sentence in both languages. Not a shared helper, because the one thing worse than
     * three copies of four lines is a `Metric` factory that takes a permission and so invites
     * being called from a place that has not decided whether the reader holds it.
     */
    private static function withheld(string $permission): Metric
    {
        return Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'This is an amount of money, and your access does not include the amounts in this register.',
            ['permission' => $permission],
            'هذا مبلغ مالي، وصلاحيتك لا تشمل مبالغ هذا السجل.',
        );
    }
}
