<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Modules\Cost\LegalCostLedger;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Approval;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalSourceCheck;
use App\Models\Task;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * §4's figures, every one of them derived at read time and none of them stored.
 *
 * ## The sentence this class exists to obey
 *
 * §4: **"No coverage means unknown, not 100% compliance."** An entity in a country nobody has
 * researched owes nothing *on record*. Count what is on record and divide, and the answer is a clean
 * bill issued because nobody looked — the most dangerous number this platform could print, because
 * it is indistinguishable from a real one and it is wrong in the reassuring direction.
 *
 * So the compliance score has three outcomes rather than one. With no covered jurisdiction in scope
 * it is `unavailable` with `no_legal_coverage`. With coverage but nothing evaluated it is
 * `unavailable` with `no_obligations_on_record`. And with some of the scope covered and some not, or
 * with any obligation whose applicability nobody could decide, it is **`estimated`** — a real figure
 * over a stated denominator, badged by every client as not the whole picture, with a basis in both
 * languages naming exactly what it left out. It is `ok` only when nothing was excluded at all.
 *
 * ## Nothing here is stored, and that is structural
 *
 * There is no `compliance_score` column anywhere, and `ControlTowerIsDerivedTest` holds that. A
 * stored score is a score that goes stale: the nightly evaluation re-dates obligations, a reviewer
 * marks one compliant, an authority publishes an amendment — and a number written to a row last
 * Tuesday keeps saying what was true last Tuesday while the screen presents it as today's. The same
 * reasoning as `jurisdictions.coverage_status` being derived from the packs (`CoverageIsDerivedTest`)
 * and as a task carrying no statutory date (`TaskBoardTest`). Three instances of one rule: a derived
 * figure that can be recomputed is recomputed.
 *
 * ## What it does not pretend to measure
 *
 * §4 asks for estimated tax liability, penalty exposure, legal cost forecast and cases. None can be
 * derived from anything on record today — the tax engine reads rates and bases from reviewed rules
 * that no pack yet carries, and there is no case record at all. Each is returned `unavailable` with
 * `not_yet_measured` rather than as a zero, an empty chart or a dash, because each of those reads as
 * a measurement. They are listed rather than omitted so the owner can see the shape of what is
 * coming and tell it apart from what is merely empty.
 *
 * ## Scope
 *
 * Every query here runs through a model that carries its own scope — `LegalEntityScope` on entities
 * and obligations, `TaskScope` on tasks, `ApprovalScope` on approvals — so the figures are the
 * reader's figures and no method filters by company or entity by hand. A reader entitled to nothing
 * gets zero counts and an `unavailable` score, which is the correct answer rather than an error.
 */
final readonly class ControlTower
{
    /** How many ids a figure will name, so a link list cannot become a data export. */
    // Public because its value is published: every figure carrying a list of ids also carries
    // `ids_are_capped_at`, so a reader never has to infer the cap by comparing a short list
    // against a long count. A constant whose value goes out on the wire is part of the contract.
    public const LINK_LIMIT = 50;

    /** A deadline this many days out or nearer is "due soon" rather than merely upcoming. */
    public const DUE_SOON_DAYS = 30;

    /** How many months back the recorded legal cost figures are read over. */
    public const COST_WINDOW_MONTHS = 12;

    public function __construct(private LegalCostLedger $costs = new LegalCostLedger) {}

    /**
     * Every figure §4 asks for, with the ones that cannot yet be measured saying so.
     *
     * `$maySeeFinancialExposure` is `legal.view_financial_exposure`, and a reader without it gets
     * `not_permitted` on the three money figures rather than `not_yet_measured`. The permission wins
     * over the measurement state deliberately: whether the platform has started computing a liability
     * is itself something that reader has not been granted, and the answer would change under them
     * the day it does. Withheld by name, which is what that permission's own docblock promises.
     *
     * `$legalCostForecast` is R4.18's projection, injected rather than computed here. §2 forbids a
     * second forecasting engine and `ARCHITECTURE.md` §2 gives `Domain/Legal` no dependency on
     * `Domain/Intelligence`, so the projection is produced by
     * `App\Domain\Intelligence\Forecast\LegalCostOutlook` — beside the engine it reuses — and the
     * composition root hands it in. That constraint produced the shape R4.18 actually asks for: the
     * committed figure and the forecast now come from two classes in two modules that cannot see
     * each other, so there is no object anywhere that holds both and could add them into one number.
     *
     * @return array{
     *     as_of: string,
     *     scope: array<string, mixed>,
     *     figures: array<string, Metric>,
     * }
     */
    public function figures(
        ?CarbonImmutable $asOf = null,
        bool $maySeeFinancialExposure = true,
        ?Metric $legalCostForecast = null,
    ): array {
        $asOf ??= CarbonImmutable::now();
        $today = $asOf->toDateString();
        $soon = $asOf->addDays(self::DUE_SOON_DAYS)->toDateString();

        $entityIds = LegalEntity::query()->live()->pluck('id')
            ->map(static fn ($id): int => (int) $id)->all();

        $jurisdictions = $this->jurisdictionsInScope($entityIds);
        $covered = array_values(array_filter($jurisdictions, static fn (Jurisdiction $j): bool => $j->hasCoverage()));
        $uncovered = array_values(array_filter($jurisdictions, static fn (Jurisdiction $j): bool => ! $j->hasCoverage()));

        $counts = $this->obligationCounts();

        return [
            'as_of' => $asOf->toIso8601String(),
            'scope' => [
                'legal_entities' => count($entityIds),
                'jurisdictions' => count($jurisdictions),
                'jurisdictions_covered' => count($covered),
                'jurisdictions_without_a_pack' => array_map(
                    static fn (Jurisdiction $j): array => [
                        'id' => (int) $j->id,
                        'code' => (string) $j->code,
                        'name' => (string) $j->name,
                        'name_ar' => (string) $j->name_ar,
                        'coverage_status' => (string) $j->coverage_status,
                    ],
                    array_slice($uncovered, 0, self::LINK_LIMIT),
                ),
            ],
            'figures' => [
                'legal_entities_live' => Metric::ok(count($entityIds)),
                'coverage' => $this->coverage($jurisdictions, $covered),
                'obligations_on_record' => Metric::ok($counts['total']),
                'obligations_applicable' => Metric::ok($counts['applicable']),
                'obligations_not_applicable' => Metric::ok($counts['not_applicable']),
                'obligations_applicability_unknown' => Metric::ok($counts['applicability_unknown']),
                'compliance_score' => $this->complianceScore($counts, $covered, $uncovered),
                'obligations_compliant' => Metric::ok($counts['compliant']),
                'obligations_in_breach' => $this->breaches(),
                'obligations_at_risk' => Metric::ok($counts['at_risk']),
                'obligations_overdue' => $this->overdue($today),
                'obligations_due_soon' => $this->dueSoon($today, $soon),
                'obligations_compliance_unknown' => Metric::ok($counts['compliance_unknown']),
                'tasks_open' => Metric::ok((int) Task::query()->live()->count()),
                'tasks_blocked' => Metric::ok((int) Task::query()->where('state', Task::BLOCKED)->count()),
                'approvals_pending' => $this->pendingApprovals(),
                'source_changes_to_review' => $this->sourceChanges(),
                'cross_border_to_review' => $this->crossBorderToReview(),
                'estimated_tax_liability' => $this->money(
                    $maySeeFinancialExposure,
                    'The tax engine reads rates and bases from reviewed rules, and no pack carries them yet.',
                    'يقرأ محرّك الضرائب النسب والأوعية من قواعد مُراجَعة، ولا تحملها أي حزمة بعد.',
                ),
                'potential_penalty_exposure' => $this->money(
                    $maySeeFinancialExposure,
                    'Penalty rules are part of a country pack and none has been published.',
                    'قواعد الغرامات جزء من حزمة الدولة ولم تُنشر أي منها بعد.',
                ),
                // R4.10. Its own figure, beside the obligation breaches rather than folded into
                // them: a breach is a duty unmet and a critical risk is an exposure somebody
                // judged, and the count that merged the two would answer neither question.
                'critical_legal_risks' => $this->criticalRisks(),
                // ── R4.18's three keys ──
                //
                // Three, and never a total. The two recorded figures are money that is real — one
                // spent, one owed — and the third is a projection with its own state and basis.
                // Nothing in this class adds them, and the response keys them separately so that a
                // client cannot do it either without writing the addition itself.
                'legal_cost_incurred' => $this->recordedCost(
                    $maySeeFinancialExposure,
                    LegalCostVocabulary::INCURRED,
                    $entityIds,
                    $asOf,
                ),
                'legal_cost_committed' => $this->recordedCost(
                    $maySeeFinancialExposure,
                    LegalCostVocabulary::COMMITTED,
                    $entityIds,
                    $asOf,
                ),
                'legal_cost_forecast' => $this->legalCostForecast(
                    $maySeeFinancialExposure,
                    $legalCostForecast,
                ),
                'cases_open' => $this->notYetMeasured(
                    'Legal cases are not recorded in this platform yet.',
                    'القضايا القانونية غير مسجلة في هذه المنصة بعد.',
                ),
                'audit_readiness' => $this->notYetMeasured(
                    'Audit readiness combines figures that are not measured yet, and averaging what is '
                        .'available would hide which part is missing.',
                    'تجمع جاهزية التدقيق أرقاماً لا تُحتسب بعد، ومتوسط المتاح منها يخفي الجزء الناقص.',
                ),
                'legal_health' => $this->notYetMeasured(
                    'Legal health combines figures that are not measured yet, and §4 forbids averaging '
                        .'opaque scores.',
                    'تجمع الصحة القانونية أرقاماً لا تُحتسب بعد، والبند ٤ يمنع حساب متوسط لدرجات غامضة.',
                ),
            ],
        ];
    }

    // ------------------------------------------------------------------ the score

    /**
     * Compliance, with its denominator and everything it excluded.
     *
     * @param  array<string, int>  $counts
     * @param  list<Jurisdiction>  $covered
     * @param  list<Jurisdiction>  $uncovered
     */
    private function complianceScore(array $counts, array $covered, array $uncovered): Metric
    {
        if ($covered === []) {
            // §4's sentence, as the first branch rather than a footnote. Note that this fires even
            // when obligations exist — a hand-recorded obligation in an unresearched country is a
            // real duty somebody typed in, and it still does not make the country covered.
            return Metric::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                $uncovered === []
                    ? 'No jurisdiction is in scope.'
                    : sprintf('%d jurisdiction(s) in scope and none has a published pack.', count($uncovered)),
                ['jurisdictions_in_scope' => count($uncovered), 'jurisdictions_covered' => 0],
                $uncovered === []
                    ? 'لا يوجد نطاق قضائي ضمن النطاق المختار.'
                    : sprintf('يوجد %d نطاق قضائي ضمن النطاق المختار ولا تحمل أي منها حزمة منشورة.', count($uncovered)),
            );
        }

        $denominator = $counts['applicable'];

        if ($denominator === 0) {
            return Metric::unavailable(
                Unavailable::NO_OBLIGATIONS_ON_RECORD,
                $counts['applicability_unknown'] > 0
                    ? sprintf(
                        'No obligation is known to apply. %d could not be decided either way.',
                        $counts['applicability_unknown'],
                    )
                    : 'No obligation has been worked out for this scope yet.',
                [
                    'jurisdictions_covered' => count($covered),
                    'obligations_on_record' => $counts['total'],
                    'applicability_unknown' => $counts['applicability_unknown'],
                ],
                $counts['applicability_unknown'] > 0
                    ? sprintf('لا يُعرف أي التزام ينطبق. تعذّر البتّ في %d منها.', $counts['applicability_unknown'])
                    : 'لم تُستخرج أي التزامات لهذا النطاق بعد.',
            );
        }

        // Exact, then rendered as a percentage with two decimals. A ratio of counts is not money and
        // not a float: `BigDecimal` because the rest of this platform does arithmetic that way and a
        // score that rounded differently from a figure beside it would invite the question why.
        $percent = BigDecimal::of($counts['compliant'])
            ->multipliedBy(100)
            ->dividedBy($denominator, 2, RoundingMode::HalfUp);

        $meta = [
            // §4: "Publish scoring weights, denominators, coverage, exclusions and unknowns."
            // There are no weights, deliberately — this is one ratio of counted things, not a blend
            // of sub-scores, because §4 also forbids averaging opaque scores and a weighted blend is
            // the shortest road to one.
            'numerator' => $counts['compliant'],
            'denominator' => $denominator,
            'numerator_is' => 'obligations whose compliance_status is compliant',
            'denominator_is' => 'obligations whose applicability is yes',
            'excluded_applicability_unknown' => $counts['applicability_unknown'],
            'excluded_not_applicable' => $counts['not_applicable'],
            'jurisdictions_covered' => count($covered),
            'jurisdictions_without_a_pack' => count($uncovered),
            'obligations_in_breach' => $counts['non_compliant'],
            'obligations_at_risk' => $counts['at_risk'],
            'compliance_unknown' => $counts['compliance_unknown'],
        ];

        $gaps = [];
        $gapsAr = [];

        if ($uncovered !== []) {
            $gaps[] = sprintf(
                '%d of %d jurisdictions in scope have no published pack and contribute nothing',
                count($uncovered),
                count($uncovered) + count($covered),
            );
            $gapsAr[] = sprintf(
                '%d من %d نطاقاً قضائياً ضمن النطاق المختار بلا حزمة منشورة ولا تساهم بشيء',
                count($uncovered),
                count($uncovered) + count($covered),
            );
        }

        if ($counts['applicability_unknown'] > 0) {
            $gaps[] = sprintf(
                '%d obligation(s) could not be decided either way and are not in the denominator',
                $counts['applicability_unknown'],
            );
            $gapsAr[] = sprintf('تعذّر البتّ في %d التزاماً وهي خارج المقام', $counts['applicability_unknown']);
        }

        if ($gaps === []) {
            return Metric::ok($percent, $meta);
        }

        // A real figure over a stated denominator, badged as partial by every client that renders an
        // estimate. Not `ok`, because `ok` on this screen means "this is the whole picture", and not
        // `unavailable`, because the part that is measured is measured and hiding it would be its own
        // dishonesty.
        return Metric::estimated(
            $percent,
            'Covers part of the scope: '.implode('; ', $gaps).'.',
            $meta,
            'يغطي جزءاً من النطاق: '.implode('؛ ', $gapsAr).'.',
        );
    }

    // ------------------------------------------------------------------ figures

    /**
     * @param  list<Jurisdiction>  $jurisdictions
     * @param  list<Jurisdiction>  $covered
     */
    private function coverage(array $jurisdictions, array $covered): Metric
    {
        if ($jurisdictions === []) {
            return Metric::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                'No jurisdiction is in scope, so there is no coverage to report.',
                ['jurisdictions_in_scope' => 0],
                'لا يوجد نطاق قضائي ضمن النطاق المختار، لذلك لا توجد تغطية تُعرض.',
            );
        }

        $percent = BigDecimal::of(count($covered))
            ->multipliedBy(100)
            ->dividedBy(count($jurisdictions), 2, RoundingMode::HalfUp);

        return Metric::ok($percent, [
            'numerator' => count($covered),
            'denominator' => count($jurisdictions),
            'numerator_is' => 'jurisdictions whose coverage_status is verified, reviewed or active',
            'denominator_is' => 'distinct jurisdictions of the live legal entities in scope',
        ]);
    }

    /**
     * Confirmed breaches, which §4 requires stay visible whatever the score says.
     *
     * Returned as its own figure and never folded into the score, and it carries the obligation ids
     * so a reader can go straight to them. `non_compliant` only: `at_risk` is a deadline approaching
     * with the work unfinished and is counted separately, because conflating the two turns every
     * approaching deadline into a violation.
     */
    private function breaches(): Metric
    {
        $ids = LegalObligation::query()
            ->where('compliance_status', LegalObligation::NON_COMPLIANT)
            ->orderByDesc('id')
            ->limit(self::LINK_LIMIT)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $total = (int) LegalObligation::query()
            ->where('compliance_status', LegalObligation::NON_COMPLIANT)
            ->count();

        return Metric::ok($total, [
            'obligation_ids' => $ids,
            'ids_are_capped_at' => self::LINK_LIMIT,
            'stays_visible' => true,
        ]);
    }

    private function overdue(string $today): Metric
    {
        $query = LegalObligation::query()
            ->where('applicability', 'yes')
            ->whereNotNull('due_on')
            ->whereDate('due_on', '<', $today)
            ->whereNotIn('compliance_status', [LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE]);

        return Metric::ok((int) $query->count(), [
            'definition' => 'applicable, dated, past its date, and not compliant',
            'as_of' => $today,
            'obligation_ids' => $query->clone()->orderBy('due_on')->limit(self::LINK_LIMIT)
                ->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            // Published beside every id list, as `breaches()` does. The count above is exact and
            // the list beside it is not, and a client holding fifty ids under a count of four
            // hundred should not have to infer the cap by comparing the two.
            'ids_are_capped_at' => self::LINK_LIMIT,
        ]);
    }

    private function dueSoon(string $today, string $soon): Metric
    {
        $count = (int) LegalObligation::query()
            ->where('applicability', 'yes')
            ->whereNotNull('due_on')
            ->whereDate('due_on', '>=', $today)
            ->whereDate('due_on', '<=', $soon)
            ->whereNotIn('compliance_status', [LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE])
            ->count();

        return Metric::ok($count, [
            'window_days' => self::DUE_SOON_DAYS,
            'from' => $today,
            'to' => $soon,
        ]);
    }

    private function pendingApprovals(): Metric
    {
        return Metric::ok((int) Approval::query()->where('status', Approval::PENDING)->count());
    }

    /**
     * Source changes nobody has reviewed yet, which §8 asks be turned into review tasks.
     *
     * Counted from the checks rather than from the sources: a source whose content moved is a fact
     * about one fetch at one moment, and the check is what holds it.
     *
     * Two conditions, and both matter. `changed` is **three-valued** — true, false, or null where the
     * fetch could not tell — so `where('changed', true)` is the only form that means "it definitely
     * moved"; `where('changed', '!=', false)` would sweep in every check that failed to compare and
     * report uncertainty as change. And `reviewed_at IS NULL` is what makes this a queue rather than a
     * history: a change somebody has already read is not outstanding work, and a count that kept
     * including it would never fall, which trains a reader to ignore it.
     */
    private function sourceChanges(): Metric
    {
        $outstanding = LegalSourceCheck::query()
            ->where('changed', true)
            ->whereNull('reviewed_at');

        return Metric::ok((int) $outstanding->count(), [
            'definition' => 'source checks whose normalised content definitely differed from the '
                .'version on record, and which nobody has reviewed',
            'undetermined' => (int) LegalSourceCheck::query()->whereNull('changed')->count(),
            'undetermined_is' => 'checks that could not tell whether the source moved — not counted as change',
        ]);
    }

    /** Questions about a crossing, a presence or a payment that no rule settled and no person has. */
    private function crossBorderToReview(): Metric
    {
        $open = CrossBorderDetermination::query()->standing()->open();

        return Metric::ok((int) $open->count(), [
            'definition' => 'answers that are for a person to settle or that could not be given. '
                .'None of them is among the obligations counted as compliant',
        ]);
    }

    /**
     * Open critical risks, with confirmed violations kept apart from modelled ones — R4.10.
     *
     * ## Three counts, because "critical risks" is three different claims
     *
     * §21 made this distinction at the schema and R4.10 asks the Control Tower to keep it on the
     * screen: *"keep confirmed violations distinct from modelled or potential risks within the
     * count."*
     *
     * - `confirmed` — `determination` is `established` or `determined`: a named person attested to
     *   it, or an authority decided it. This is the number that means something has gone wrong.
     * - `modelled` — `determination` is `possible`: a rule matched or a model read a document, and
     *   nobody has confirmed it. A real thing to look at, and not a violation.
     * - `proposals` — `provenance` is `ai_proposed`. Counted on its own and in neither of the
     *   above, because `LegalRisk::authoritative()` excludes it from every figure and §33 is blunt:
     *   an AI reviewer role is not human legal sign-off.
     *
     * The headline value is the **confirmed** count. A reader glancing at one number on a tile gets
     * the one that is true, and the other two are a tap away in the meta rather than silently added
     * into it. The alternative — publishing the sum — would make a tile read "4 critical risks"
     * when one is established and three are suspicions, which is the direction that misleads.
     *
     * Open only. A resolved, accepted or withdrawn risk is not an open exposure, and a count that
     * kept including it would never fall, which trains a reader to ignore it.
     */
    private function criticalRisks(): Metric
    {
        $critical = LegalRisk::query()
            ->where('severity', RiskVocabulary::CRITICAL)
            ->stillOpen();

        $confirmed = $critical->clone()->authoritative()
            ->whereIn('determination', RiskVocabulary::SETTLED);

        $modelled = $critical->clone()->authoritative()
            ->where('determination', RiskVocabulary::POSSIBLE);

        $confirmedCount = (int) $confirmed->clone()->count();

        return Metric::ok($confirmedCount, [
            'value_is' => 'open risks at critical severity that a named person established or an '
                .'authority determined',
            'confirmed' => $confirmedCount,
            'modelled' => (int) $modelled->clone()->count(),
            'modelled_is' => 'open critical risks this platform suspects and nobody has confirmed — '
                .'counted separately and never inside the confirmed figure',
            'ai_proposed' => (int) $critical->clone()->proposals()->count(),
            'ai_proposed_is' => 'open critical risks a model put forward — in neither count above, '
                .'because a proposal is not a finding',
            'severity' => RiskVocabulary::CRITICAL,
            // Each row names what it hangs off: the obligation it breaches, the case it belongs to,
            // or the rule version that makes the conduct a violation. R4.10 asks for the link.
            'confirmed_risks' => $this->riskRows($confirmed->clone()),
            'modelled_risks' => $this->riskRows($modelled->clone()),
            'ids_are_capped_at' => self::LINK_LIMIT,
        ]);
    }

    /**
     * The id, severity and subject of each risk in a figure's list.
     *
     * Ids and keys only — no title, no description, no penalty amount. The register's own route
     * serves those under the permissions that gate them (`legal.view_financial_exposure` for the
     * money, `legal.view_sensitive_parties` for the words), and a Control Tower tile that carried
     * them would be a second, cheaper way to read what those keys protect.
     *
     * @param  Builder<LegalRisk>  $query
     * @return list<array<string, mixed>>
     */
    private function riskRows(Builder $query): array
    {
        return $query
            ->orderByDesc('id')
            ->limit(self::LINK_LIMIT)
            ->get(['id', 'determination', 'legal_obligation_id', 'legal_rule_version_id', 'jurisdiction_id'])
            ->map(static fn (LegalRisk $risk): array => [
                'id' => (int) $risk->id,
                'determination' => (string) $risk->determination,
                'legal_obligation_id' => $risk->legal_obligation_id === null
                    ? null
                    : (int) $risk->legal_obligation_id,
                'legal_rule_version_id' => $risk->legal_rule_version_id === null
                    ? null
                    : (int) $risk->legal_rule_version_id,
                'jurisdiction_id' => $risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id,
            ])
            ->values()
            ->all();
    }

    /**
     * The inputs R4.18's projection is fitted to, for the composition root that may compute it.
     *
     * Returns the history and nothing derived from it. `ARCHITECTURE.md` §2 does not let this module
     * import Intelligence, so the Control Tower cannot run the forecast engine; what it can do is
     * answer "which currency, and which months" so that the route — which may import both — asks the
     * engine the same question this class would have asked.
     *
     * Null where the scope states no single reporting currency, which is the same third state
     * `recordedCost()` reports: two sets of books that disagree have no shared history either, and a
     * projection fitted across them would be a line through two different currencies.
     *
     * @return array{currency: string, history: array<string, string>, months_without_a_rate: list<string>}|null
     */
    public function legalCostHistory(?CarbonImmutable $asOf = null): ?array
    {
        $asOf ??= CarbonImmutable::now();

        $entityIds = LegalEntity::query()->live()->pluck('id')
            ->map(static fn ($id): int => (int) $id)->all();

        $currency = $this->reportingCurrency($entityIds);

        if ($currency === null) {
            return null;
        }

        $from = $asOf->subMonths(self::COST_WINDOW_MONTHS)->startOfMonth();

        return [
            'currency' => $currency,
            'history' => $this->costs->monthlyIncurredHistory($currency, $from, $asOf),
            'months_without_a_rate' => $this->costs->monthsWithoutARate($currency, $from, $asOf),
        ];
    }

    /**
     * One of R4.18's two recorded figures: money spent, or money owed.
     *
     * Reads the ledger over a declared window and in one declared currency. Where the entities in
     * scope state no single currency the figure is unavailable rather than converted into one
     * somebody picked: a legal entity files in the currency of its jurisdiction, and a total that
     * blended two sets of books would be a figure about neither.
     *
     * @param  list<int>  $entityIds
     */
    private function recordedCost(
        bool $permitted,
        string $state,
        array $entityIds,
        CarbonImmutable $asOf,
    ): Metric {
        if (! $permitted) {
            return $this->notPermitted();
        }

        $currency = $this->reportingCurrency($entityIds);

        if ($currency === null) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                $entityIds === []
                    ? 'No legal entity is in scope, so there is no legal cost to report.'
                    : 'The legal entities in scope state no single reporting currency, and a legal '
                        .'cost total blended across two sets of books would be a figure about '
                        .'neither. Read it per entity instead.',
                ['legal_entities_in_scope' => count($entityIds), 'state' => $state],
                $entityIds === []
                    ? 'لا يوجد كيان قانوني ضمن النطاق، فلا توجد تكلفة قانونية تُعرض.'
                    : 'لا تذكر الكيانات القانونية ضمن النطاق عملة عرض واحدة، وإجمالي التكلفة '
                        .'القانونية الممزوج بين دفترين سيكون رقماً لا يخصّ أياً منهما. اقرأه لكل '
                        .'كيان على حدة.',
            );
        }

        $recorded = $this->costs->recorded(
            $currency,
            $asOf->subMonths(self::COST_WINDOW_MONTHS)->startOfMonth(),
            // The committed half looks forward: a renewal falling due next quarter is money already
            // owed, and a window that stopped today would report it as nothing.
            $state === LegalCostVocabulary::COMMITTED
                ? $asOf->addMonths(self::COST_WINDOW_MONTHS)->endOfMonth()
                : $asOf,
        );

        return $recorded[$state === LegalCostVocabulary::INCURRED ? 'incurred' : 'committed'];
    }

    /**
     * R4.18's projection, which this module may not compute and does not pretend to.
     *
     * The permission first, as every money figure here does. Then the supplied projection, where
     * the composition root computed one. Where it did not, an honest `not_yet_measured` that says
     * which of the two reasons applies — the platform has no recorded spend to fit a line to, or
     * this particular read did not ask the engine.
     */
    private function legalCostForecast(bool $permitted, ?Metric $supplied): Metric
    {
        if (! $permitted) {
            return $this->notPermitted();
        }

        if ($supplied !== null) {
            return $supplied;
        }

        if (! LegalCost::query()->incurred()->exists()) {
            return $this->notYetMeasured(
                'No legal costs are recorded, so there is nothing to forecast from.',
                'لا توجد تكاليف قانونية مسجلة، لذلك لا يوجد ما يُبنى عليه التوقع.',
            );
        }

        return $this->notYetMeasured(
            'Legal costs are recorded, but this read did not produce a projection. The forecast is '
            .'computed by the shared forecast engine and published by the Control Tower route.',
            'توجد تكاليف قانونية مسجلة، لكن هذه القراءة لم تُنتج إسقاطاً. ويُحتسب التوقُّع بمحرّك '
            .'التوقعات المشترك ويُنشر عبر مسار برج المراقبة.',
        );
    }

    /**
     * The one currency every live entity in scope agrees on, or null where they do not.
     *
     * `EntityBooks::currencyFor()` is the single answer to "whose books and which currency", and
     * asking it per entity rather than once over the scope is what keeps a group figure honest: two
     * entities that each have an answer but a different one have no shared answer, which is a third
     * state and not a tie to be broken.
     *
     * @param  list<int>  $entityIds
     */
    private function reportingCurrency(array $entityIds): ?string
    {
        if ($entityIds === []) {
            return null;
        }

        $currencies = [];

        foreach (LegalEntity::query()->whereKey($entityIds)->get() as $entity) {
            $currency = EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity));

            if ($currency === null) {
                return null;
            }

            $currencies[$currency] = true;
        }

        return count($currencies) === 1 ? (string) array_key_first($currencies) : null;
    }

    private function notPermitted(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'This figure needs the financial exposure permission.',
            [],
            'يحتاج هذا الرقم إلى صلاحية الانكشاف المالي.',
        );
    }

    private function notYetMeasured(string $detail, string $detailAr): Metric
    {
        return Metric::unavailable(Unavailable::NOT_YET_MEASURED, $detail, [], $detailAr);
    }

    /** One of §4's money figures: the permission first, the measurement state second. */
    private function money(bool $permitted, string $detail, string $detailAr): Metric
    {
        if (! $permitted) {
            return $this->notPermitted();
        }

        return $this->notYetMeasured($detail, $detailAr);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The distinct jurisdictions of the live entities in scope.
     *
     * Read from the entities rather than from `jurisdictions` at large, because a country nobody in
     * this scope operates in is not this reader's coverage gap, and counting it as one would make
     * every owner's score depend on how many countries the platform happens to know about.
     *
     * @param  list<int>  $entityIds
     * @return list<Jurisdiction>
     */
    private function jurisdictionsInScope(array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }

        $ids = LegalEntity::query()
            ->whereKey($entityIds)
            ->whereNotNull('jurisdiction_id')
            ->distinct()
            ->pluck('jurisdiction_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($ids === []) {
            return [];
        }

        return Jurisdiction::query()->whereKey($ids)->orderBy('code')->get()->all();
    }

    /**
     * One pass over the obligations, counted by the axes that matter.
     *
     * Grouped in the database rather than fetched and tallied in PHP: the figures are counts over
     * every obligation in scope, and a tenant with thousands would otherwise load all of them to add
     * them up.
     *
     * @return array<string, int>
     */
    private function obligationCounts(): array
    {
        $byApplicability = LegalObligation::query()
            ->selectRaw('applicability, count(*) as tally')
            ->groupBy('applicability')
            ->pluck('tally', 'applicability')
            ->all();

        $byStatus = LegalObligation::query()
            ->selectRaw('compliance_status, count(*) as tally')
            ->groupBy('compliance_status')
            ->pluck('tally', 'compliance_status')
            ->all();

        $applicability = static fn (string $key): int => (int) ($byApplicability[$key] ?? 0);
        $status = static fn (string $key): int => (int) ($byStatus[$key] ?? 0);

        return [
            'total' => array_sum(array_map(intval(...), $byApplicability)),
            'applicable' => $applicability('yes'),
            'not_applicable' => $applicability('no'),
            'applicability_unknown' => $applicability('unknown'),
            'compliant' => $status(LegalObligation::COMPLIANT),
            'non_compliant' => $status(LegalObligation::NON_COMPLIANT),
            'at_risk' => $status(LegalObligation::AT_RISK),
            'compliance_unknown' => $status(LegalObligation::UNKNOWN),
        ];
    }
}
