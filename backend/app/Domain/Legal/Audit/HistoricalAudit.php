<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Profile\FiscalCalendar;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\WindowOfBooks;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The continuous financial audit, walked backwards through history against the law of the time —
 * V4 §11's R11.20, R11.21, R11.22 and R11.25.
 *
 * ## The one property this class exists for
 *
 * > R11.21: *"Resolve the law in force at each transaction's own date for every historical finding,
 * > and attach the approved rule version used to that finding, so a historical conclusion is
 * > reproducible against the rules that applied then rather than the rules that apply now."*
 *
 * Everything else here is scaffolding around that sentence. A tax position asked for 2024 **with
 * today's rate** is not a cautious answer or an approximate one; it is a confident figure about a
 * period, computed from a law that did not exist in it, and nothing on the screen would say so. The
 * owner would reconcile against it. So every sale is judged by the rates that governed its own date
 * ({@see TaxPosition}), and the version identifiers are written down with the verdict.
 *
 * Three ways that goes wrong, and all three are handled rather than hoped about:
 *
 * - **The old version is superseded.** The moment a curator activates the 2025 rate, the 2024 rate
 *   becomes `superseded`. A reading that asked only for what is active now would report 2024 as
 *   having no rule in force; {@see RulesInForce} asks which version governed the date.
 * - **The law moved inside a period.** A rate effective from 15 February governs neither the whole
 *   of February nor none of it. Dividing the period's total by days would be this platform inventing
 *   an apportionment the statute may not make — a fabricated figure, which the owner's standing
 *   rules forbid outright. Nothing is divided: the period is cut at the date the law moved, each
 *   sale falls on one side of it, and the evidence names each version with the dates it governed.
 * - **Two versions cover one date and neither replaced the other.** Overlap alone is ordinary and is
 *   settled by the recorded supersession. Where that link is missing there is no fact of the matter
 *   about which was meant, so it is reported as a defect in the pack, with every competing version
 *   named, nothing chosen, and no tax compared.
 *
 * ## Examined means compared
 *
 * A period is `examined` when its recorded tax was set against its own law, or when the audit found
 * the reason it could not be and that reason is itself the finding. Everything else is
 * `not_checked`: no rate, no sales, a period still open, a figure the tax engine could not produce.
 * "Examined, no findings" is the sentence an owner stops reading at, so it is only ever written about
 * a comparison somebody made.
 *
 * ## Bounded, resumable, and honest about what it never reached
 *
 * Every period is written as `not_attempted` when the run opens, and promoted as a pass reaches it.
 * A pass settles at most {@see self::BUDGET} periods and advances no cursor beyond them.
 * `FinancialReconciler` is the worked precedent and the reason is the same: work enumerated up front
 * is work that can be stopped, and a run abandoned at year three of six presents years four to six
 * as *not attempted* rather than as years with nothing wrong. §35 — *missing is not zero* — is not a
 * disclaimer in a docblock here; it is which row got written.
 *
 * ## What this does NOT do, and why
 *
 * §11 enumerates seventeen areas of the books. The ledger mechanics of those — duplicates, missing
 * invoices, unreconciled payments, unusual entries — belong to the deterministic ledger-check engine
 * (`BooksAudit`, in `Domain\Intelligence\Audit`) and are registered there as `LedgerCheck`s, per
 * R11.1's standing instruction that there is to be no second audit engine and no fourth
 * check-shaped interface. This class owns the half that only the legal module can answer: *was this
 * past period judged against the law that applied to it*. It introduces no check interface, and it
 * re-queries nothing the tax engine already answers — the per-period figures come from
 * {@see TaxPosition}, called once per period with that period's own governing date, which is the
 * whole of the difference between a historical reading and a current one.
 *
 * ## One subject to a run
 *
 * The tax on sales is judged in this class. The tax on purchases, the tax held back from suppliers, the
 * tax on profit and what the law of a year asked for each have a {@see PeriodCheck} of their own, which
 * is handed one period and answers what came of it. What any period is refused for, how a run is
 * enumerated, stopped and gone on with, and what is written down of it is the same for all and is here.
 *
 * ## It reads only
 *
 * R11.25. Every row this writes is Premier's own. Nothing is sent to Odoo, no mirror row is
 * modified, and a remediation is a request recorded against a finding with nowhere in its schema to
 * put a correction. The accounting source is read exactly as the tax screens read it.
 *
 * ## It never states a conclusion
 *
 * R11.26. A finding states a condition, its figures and what was compared. The vocabulary is closed
 * ({@see FindingType}) and contains no word that reads as an accusation; the confidence says what
 * the finding rests on rather than how true it is ({@see FindingConfidence}); and no part of the
 * output is labelled an opinion, an assurance or a sign-off. The sentences are fixed in this class
 * and in the language files — no model writes one, and no caller supplies one.
 */
final class HistoricalAudit
{
    /**
     * How many periods one pass settles.
     *
     * Twelve, which is a year of months or three years of quarters: enough that a sweep of a
     * plausible business finishes in a handful of passes, few enough that one pass is a request a
     * person waits through. Each period costs a rule walk and a classification of its sales, and
     * `RateDecision` already refuses a period with more than two thousand distinct sale shapes — so
     * the cost of a pass is bounded on both axes rather than only on this one.
     */
    public const BUDGET = 12;

    /**
     * The most periods one run may enumerate.
     *
     * Forty years of months. A from-formation sweep of a business older than this is a request
     * nobody makes by hand; a window of 1900 to 2026 is a mistyped year, and refusing it with the
     * reason is better than writing fifteen hundred rows and discovering that later.
     */
    public const MAX_PERIODS = 480;

    /**
     * When two tax figures count as differing.
     *
     * The same tolerance `InvoiceTaxAgreement` uses on the same kind of comparison, deliberately:
     * two engines that disagree about what "equal" means would report the same quarter as clean on
     * one screen and as a finding on another. It is a rounding allowance, not a materiality
     * threshold — §11 does not state one and inventing a materiality level would be this platform
     * deciding which discrepancies are worth the owner's attention.
     */
    public const TOLERANCE = '0.0005';

    public function __construct(private readonly TaxPosition $position = new TaxPosition) {}

    /**
     * Open a sweep and enumerate every period it will cover, each as not attempted.
     *
     * Nothing is examined here. Opening and advancing are separate because the enumeration is what
     * makes the sweep resumable, and a method that enumerated and then ran the first pass would make
     * "how many periods are there" a question you cannot ask without also doing work.
     *
     * @param  ?string  $from  null means from the entity's formation, falling back to the earliest
     *                         document the mirror holds, and the run records which it used
     * @param  string  $subject  one of {@see AuditSubject}'s
     * @return array{0: ?LegalAuditRun, 1: list<string>}
     */
    public function open(
        LegalEntity $entity,
        string $frequency,
        ?string $from,
        string $to,
        ?User $by = null,
        string $subject = AuditSubject::SALES_TAX,
    ): array {
        if (! in_array($frequency, AuditSubject::frequencies($subject), true)) {
            return [null, ['unknown_frequency:'.$frequency]];
        }

        // Two of the same would read the same years beside each other and say everything twice.
        if (AuditSubject::isCarried($subject) && LegalAuditRun::query()->where('legal_entity_id', $entity->id)->where('subject', $subject)
            ->where('state', LegalAuditRun::OPEN)->get()->contains(static fn (LegalAuditRun $run): bool => ! $run->waitsForSomebody())) {
            return [null, ['the_same_is_under_way']];
        }

        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);
        $formation = $this->formationDate($entity);
        $earliest = $this->earliestMirroredDocument($companies) ?? ($companies === [] ? OwnBooks::firstDay($entity) : null);

        $end = CarbonImmutable::parse($to)->startOfDay();

        // From formation, or from the first document, or — where the platform knows neither — from
        // the requested end, which is a one-period sweep that says in its own scope that it had no
        // start to work from. Inventing a start date is the one thing not available: §1 forbids
        // inventing the date a business began, and a sweep anchored on a guess would report years
        // of "not checked" that nobody asked about.
        $start = match (true) {
            $from !== null => CarbonImmutable::parse($from)->startOfDay(),
            $formation !== null => CarbonImmutable::parse($formation)->startOfDay(),
            $earliest !== null => CarbonImmutable::parse($earliest)->startOfDay(),
            default => $end,
        };

        if ($start->greaterThan($end)) {
            return [null, ['window_ends_before_it_starts']];
        }

        // The company's own years are as many as the calendar's, give or take one.
        $isItsOwnYear = $frequency === AuditPeriod::FINANCIAL_YEAR;
        $count = AuditPeriod::countIn($isItsOwnYear ? AuditPeriod::YEAR : $frequency, $start, $end);

        if ($count > self::MAX_PERIODS) {
            return [null, ['too_many_periods:'.$count]];
        }

        $periods = $isItsOwnYear
            ? AuditPeriod::financialYears(FiscalCalendar::of($entity), $start, $end)
            : AuditPeriod::enumerate($frequency, $start, $end);
        [$spanFrom, $spanTo] = $isItsOwnYear
            ? [$periods[0]->start, $periods[count($periods) - 1]->end]
            : AuditPeriod::spanOf($frequency, $start, $end);

        /** @var LegalAuditRun $run */
        $run = LegalAuditRun::query()->create([
            'legal_entity_id' => $entity->id,
            'subject' => $subject,
            'scope_from' => $spanFrom->toDateString(),
            'scope_to' => $spanTo->toDateString(),
            'requested_from' => $from,
            'requested_to' => $to,
            'period_frequency' => $frequency,
            'from_formation' => $from === null,
            'formation_on_record' => $formation,
            'earliest_mirrored_document' => $earliest,
            'company_ids' => $companies,
            'currency_code' => $currency,
            'state' => LegalAuditRun::OPEN,
            'periods_total' => count($periods),
            'opened_by' => $by?->id,
            'opened_at' => now(),
        ]);

        $now = now();

        LegalAuditPeriod::query()->insert(array_map(
            static fn (AuditPeriod $period): array => [
                'legal_audit_run_id' => $run->id,
                'legal_entity_id' => $entity->id,
                'period_key' => $period->key,
                'period_start' => $period->start->toDateString(),
                'period_end' => $period->end->toDateString(),
                'state' => LegalAuditPeriod::NOT_ATTEMPTED,
                'rule_version_ids' => '[]',
                'findings_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $periods,
        ));

        return [$run->fresh(), []];
    }

    /**
     * Have a run that lost the job carrying it go on, or say that it needs nobody for that.
     *
     * @return bool whether a job is wanted for it
     */
    public function takeUp(LegalAuditRun $run): bool
    {
        return $run->waitsForSomebody() && $run->forceFill(['stopped_at' => null])->touch();
    }

    /**
     * Settle the next bounded batch of periods, oldest first.
     *
     * Safe to call repeatedly and safe to stop between calls. A period already examined or already
     * not-checked is never revisited: re-examining would be work for an answer the row already
     * holds, and — worse — would make a finding's existence depend on when the pass happened to run
     * relative to a curator's activation.
     *
     * One transaction, with the run row locked for the whole of it, and both halves are needed. A
     * finding is written before its period is marked settled, so a pass that died between the two
     * would leave the finding behind and write it again on the next call. And two passes started
     * together — a double click is enough — would otherwise both read the same twelve periods as
     * due and record every finding twice. The second now waits, and takes the twelve after them.
     *
     * @return array{
     *     run_id: int, state: string, periods_settled: int, periods_remaining: int,
     *     findings_recorded: int, complete: bool,
     * }
     */
    public function advance(LegalAuditRun $run, int $budget = self::BUDGET): array
    {
        return DB::transaction(function () use ($run, $budget): array {
            /** @var ?LegalAuditRun $held */
            $held = LegalAuditRun::query()->whereKey($run->id)->lockForUpdate()->first();

            return $held === null ? $this->summary($run, 0, 0) : $this->pass($held, $budget);
        });
    }

    /**
     * The pass itself, inside the lock {@see self::advance()} holds.
     *
     * @return array{
     *     run_id: int, state: string, periods_settled: int, periods_remaining: int,
     *     findings_recorded: int, complete: bool,
     * }
     */
    private function pass(LegalAuditRun $run, int $budget): array
    {
        $entity = $run->entity;
        $settled = 0;
        $recorded = 0;
        $spent = 0;

        if (! $entity instanceof LegalEntity || $run->state !== LegalAuditRun::OPEN) {
            return $this->summary($run, 0, 0);
        }

        $due = LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('state', LegalAuditPeriod::NOT_ATTEMPTED)
            ->orderBy('period_start')
            ->orderBy('id')
            ->limit(max(1, $budget))
            ->get();

        foreach ($due as $row) {
            $began = hrtime(true);
            $recorded += $this->settle($run, $entity, $row);
            $spent += (int) round((hrtime(true) - $began) / 1_000_000);
            $settled++;
        }

        $run->refresh();
        $remaining = $run->periodsNotAttempted();

        if ($remaining === 0) {
            $recorded += $this->recordCoverageFindings($run, $entity);
            $run->forceFill([
                'state' => LegalAuditRun::COMPLETE,
                'finished_at' => now(),
                'stopped_at' => null,
            ])->save();
        }

        $run->forceFill([
            'passes_run' => (int) $run->passes_run + 1,
            'milliseconds_spent' => (int) $run->milliseconds_spent + $spent,
            'stopped_at' => null,
            'periods_examined' => LegalAuditPeriod::query()
                ->where('legal_audit_run_id', $run->id)
                ->where('state', LegalAuditPeriod::EXAMINED)
                ->count(),
            'periods_not_checked' => LegalAuditPeriod::query()
                ->where('legal_audit_run_id', $run->id)
                ->where('state', LegalAuditPeriod::NOT_CHECKED)
                ->count(),
        ])->save();

        return $this->summary($run->fresh() ?? $run, $settled, $recorded);
    }

    /**
     * One period: judge it against its own law, or say why it could not be judged.
     *
     * Returns how many findings were written.
     */
    private function settle(LegalAuditRun $run, LegalEntity $entity, LegalAuditPeriod $row): int
    {
        $period = AuditPeriod::stored($row);
        $subject = (string) $run->subject;
        $refused = $this->whyNotJudged($run, $entity, $period);

        if ($refused !== null) {
            return $this->notChecked($row, ...$refused);
        }

        if ($subject !== AuditSubject::SALES_TAX) {
            return $this->put($run, $entity, $row, $period, $this->outcomeOf($run, $entity, $period));
        }

        // ── The period's own law ──
        //
        // Each sale by the rates of its own date. This is the difference between §11's requirement
        // and a figure about 2024 computed from 2026's statute.
        $reading = $this->position->for(
            $entity,
            $period->start->toDateString(),
            $period->end->toDateString(),
            new TaxDisclosure(recorded: true, modelled: true),
        );

        $basis = $reading['basis'];
        $figures = $reading['figures'];
        $versionIds = array_values(array_map(
            static fn (array $rate): int => (int) $rate['rule_version_id'],
            $basis['rates_in_force'],
        ));

        /** @var list<array{rule_key: string, rule_id: int, version_ids: list<int>}> $ambiguous */
        $ambiguous = $basis['rules_ambiguous'];

        if ($ambiguous !== []) {
            $competing = array_values(array_unique(array_merge(
                ...array_map(static fn (array $clash): array => $clash['version_ids'], $ambiguous),
            )));

            $this->record($run, $entity, $row, new AuditFinding(
                type: FindingType::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD,
                scope: $this->scopeOf($run),
                evidence: array_map(
                    static fn (array $clash): array => [
                        'kind' => 'rule_versions_competing',
                        'rule_key' => $clash['rule_key'],
                        'rule_version_ids' => $clash['version_ids'],
                    ],
                    $ambiguous,
                ),
                methodologyByLocale: FindingType::describe(FindingType::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD),
                confidence: FindingConfidence::ARITHMETIC,
                affectedPeriods: [$period->key],
                remediation: [
                    'en' => 'Record and activate a version of this rule that supersedes the ones named here, so that one version answers for these dates. No tax was compared for this period, because the rates left over would have been set against tax recorded on every sale.',
                    'ar' => 'سجِّل نسخة من هذه القاعدة تَحلّ محل النسخ المذكورة هنا وفعِّلها، حتى تجيب نسخة واحدة عن هذه التواريخ. ولم تُقارَن أي ضريبة لهذه الفترة، لأن النِّسَب المتبقية كانت ستوضع مقابل ضريبة مسجَّلة على كل المبيعات.',
                ],
                ruleVersionIds: $competing,
            ));

            // Nothing further is compared. The rates that did settle are a subset, and an estimate
            // over them against the whole of the recorded tax is a difference made of coverage.
            return $this->examined($row, $period, $competing, 1);
        }

        if ($versionIds === []) {
            // A period whose law this platform does not hold. Not clean, and not an estimate of
            // nought: §11's "no coverage means unknown, not compliance", one period at a time.
            return $this->notChecked($row, Unavailable::NO_RATE_RULE_IN_FORCE, [
                'en' => 'No approved rule version states a percentage sales-tax rate for this jurisdiction over this period, so the recorded tax could not be compared with anything. This is not a clean period.',
                'ar' => 'لا تنص أي نسخة قاعدة معتمَدة على نسبة مئوية لضريبة المبيعات لهذه الولاية القضائية في هذه الفترة، فتعذَّرت مقارنة الضريبة المسجَّلة بشيء. وهذه ليست فترة سليمة.',
            ]);
        }

        // What the law of the country says of sales that fall under a registration abroad decided which
        // sales were compared at all, so it is among the rules the comparison rests on.
        $ofSalesAbroad = array_merge(...array_map(
            static fn (array $one): array => array_column($one['rules'], 'rule_version_id'), $reading['sales_under_another_tax']['rows'],
        ));
        $versionIds = array_values(array_unique([...$versionIds, ...$ofSalesAbroad]));

        $undecided = (int) $basis['sale_shapes_undecided'];

        if ($undecided > 0) {
            $this->recordUncoveredSales($run, $entity, $row, $period, $figures, $basis['rates_in_force'], $undecided, (int) $basis['sale_shapes']);

            return $this->examined($row, $period, $versionIds, 1);
        }

        if (! $figures['estimate_difference']->isAvailable()) {
            // The rates are known and the two figures still could not be set against each other. The
            // reason belongs to whichever of them is missing, or to the comparison itself where both
            // are there, and it is carried rather than dropped: "examined, no findings" about a
            // comparison nobody made is the one wrong answer here.
            $missing = match (true) {
                ! $figures['tax_estimated']->isAvailable() => $figures['tax_estimated'],
                ! $figures['tax_collected']->isAvailable() => $figures['tax_collected'],
                default => $figures['estimate_difference'],
            };
            $said = Unavailable::describe((string) $missing->reason);

            return $this->notChecked($row, (string) $missing->reason, [
                'en' => $missing->detail ?? $said['en'],
                'ar' => $missing->detailAr ?? $said['ar'],
            ]);
        }

        return $this->examined(
            $row,
            $period,
            $versionIds,
            $this->recordTaxDifference($run, $entity, $row, $period, $figures, $basis['rates_in_force'], $ofSalesAbroad),
        );
    }

    /**
     * Why a period cannot be judged at all, or null where it can.
     *
     * Each is `not_checked` with its own reason, and none of them is clean. The order is from the
     * cheapest question to the most expensive, so a sweep over a business with no companies linked does
     * not resolve rules forty times to discover the same thing forty times.
     *
     * What the law of a year asked for is owed with or without books, and the tax on a profit is worked out
     * from entries and one company at a time. Neither is refused for what only the documents lack.
     *
     * @return array{0: string, 1: array{en: string, ar: string}}|null
     */
    private function whyNotJudged(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period): ?array
    {
        $companies = $run->companyIds();
        $isOfTheBooks = $run->subject !== AuditSubject::DUTIES;
        $isOfDocuments = AuditSubject::readsDocuments((string) $run->subject);

        // The entries of a company that is not on Odoo say what its profit was, and nothing of a tax that was
        // charged on a sale or a purchase, or held back from somebody.
        if ($isOfTheBooks && $companies === [] && ($isOfDocuments || ! OwnBooks::areKept($entity))) {
            $why = EntityBooks::whyNotOnOdoo($entity, $run->subject === AuditSubject::WITHHOLDING_TAX ? OwnBooks::DEALINGS : OwnBooks::TAXES);

            return [(string) $why->reason, ['en' => (string) $why->detail, 'ar' => (string) $why->detailAr]];
        }

        if ($isOfDocuments && $run->currency_code === null) {
            return [Unavailable::UNITS_DO_NOT_CONVERT, [
                'en' => 'This entity declares no functional currency and its companies do not agree on one, so figures for this period cannot be added together.',
                'ar' => 'لا يعلن هذا الكيان عملة وظيفية ولا تتفق شركاته على واحدة، فلا يمكن جمع أرقام هذه الفترة.',
            ]];
        }

        $formation = $run->formation_on_record?->toDateString();

        if ($formation !== null && $period->end->toDateString() < $formation) {
            return [Unavailable::BEFORE_COVERAGE, [
                'en' => 'This period ends before the formation date recorded for this legal entity, so there was no business to audit in it.',
                'ar' => 'تنتهي هذه الفترة قبل تاريخ التأسيس المسجَّل لهذا الكيان القانوني، فلم يكن ثمّة عمل يُدقَّق فيها.',
            ]];
        }

        $earliest = $run->earliest_mirrored_document?->toDateString();

        if ($isOfDocuments && $earliest === null) {
            return [Unavailable::NEVER_SYNCED, [
                'en' => 'The mirror holds no posted document for these companies at all, so no period of their history can be examined.',
                'ar' => 'لا تحتفظ النسخة المرآة بأي مستند مُرحَّل لهذه الشركات إطلاقاً، فلا يمكن فحص أي فترة من تاريخها.',
            ]];
        }

        if ($isOfDocuments && $period->end->toDateString() < $earliest) {
            return [Unavailable::BEFORE_COVERAGE, [
                'en' => 'This period ends before the earliest document the mirror holds for these companies, so there is nothing in it to examine. It is not reported as clean.',
                'ar' => 'تنتهي هذه الفترة قبل أقدم مستند تحتفظ به النسخة المرآة لهذه الشركات، فلا شيء فيها يُفحَص. ولا تُذكر بوصفها سليمة.',
            ]];
        }

        // Where these books hold less of the period than happened in it, finding nothing in them would read
        // as nothing to find.
        $short = $isOfDocuments ? WindowOfBooks::why(WindowOfBooks::of($entity, $companies)->lacking($period->start->toDateString(), $period->end->toDateString())) : null;

        if ($short !== null) {
            return [(string) $short->reason, ['en' => (string) $short->detail, 'ar' => (string) $short->detailAr]];
        }

        if ($isOfTheBooks && $entity->jurisdiction_id === null) {
            return [Unavailable::NO_LEGAL_COVERAGE, [
                'en' => 'This legal entity names no jurisdiction, so no rule can be resolved for this period.',
                'ar' => 'لا يحدّد هذا الكيان القانوني ولاية قضائية، فلا يمكن استخلاص قاعدة لهذه الفترة.',
            ]];
        }

        // ── The period is not over ──
        //
        // Its invoices are still being written, so a comparison made now is about the part of it
        // that happens to be posted, and stored as "examined, nothing found" it would go on saying
        // that after the rest arrives. The live tax screen answers for a period in progress.
        if ($period->end->toDateString() >= (new EntityClock)->today($entity)->toDateString()) {
            return [Unavailable::NOT_YET_MEASURED, $isOfTheBooks ? [
                'en' => 'This period had not ended when the audit reached it, so its books were still open. It is not reported as clean: open an audit over it once it has ended.',
                'ar' => 'لم تكن هذه الفترة قد انتهت حين وصل إليها التدقيق، فكانت دفاترها ما زالت مفتوحة. ولا تُذكر بوصفها سليمة: افتح تدقيقاً عليها بعد انتهائها.',
            ] : [
                'en' => 'This year had not ended when it was reached. What it asks for is on the list of duties, and each of them is looked at every night.',
                'ar' => 'لم تكن هذه السنة قد انتهت حين وصل إليها الفحص. وما تطلبه موجود في قائمة الالتزامات، ويُنظر في كل منها كل ليلة.',
            ]];
        }

        return null;
    }

    /**
     * What the check of the run's subject makes of a period. A fault in one of them is said of that period,
     * and the years after it are read all the same.
     */
    private function outcomeOf(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period): PeriodOutcome
    {
        try {
            // Within a transaction of its own, so that a query that fails does not take the others with it.
            return DB::transaction(fn (): PeriodOutcome => self::checkOf((string) $run->subject)->of($run, $entity, $period, $this->scopeOf($run)));
        } catch (Throwable $fault) {
            Log::warning('audit.period_could_not_be_read', [
                'run_id' => (int) $run->id, 'subject' => (string) $run->subject, 'period_key' => $period->key, 'exception' => $fault::class,
            ]);

            return PeriodOutcome::notChecked(Unavailable::NOT_YET_MEASURED, [
                'en' => 'Something went wrong in this platform while this period was read, so nothing was compared in it. Tell whoever looks after the platform, and look at the period again after that.',
                'ar' => 'حدث خلل في هذه المنصة أثناء قراءة هذه الفترة، فلم يُقارَن فيها شيء. أبلغ من يتولى أمر المنصة، ثم افحص الفترة من جديد بعد ذلك.',
            ]);
        }
    }

    private static function checkOf(string $subject): PeriodCheck
    {
        return app(match ($subject) {
            AuditSubject::PURCHASE_TAX => PurchaseTaxOfThen::class,
            AuditSubject::WITHHOLDING_TAX => WithholdingOfThen::class,
            AuditSubject::PROFIT_TAX => ProfitTaxOfThen::class,
            AuditSubject::DUTIES => DutiesOfAYear::class,
        });
    }

    /** Write down what a check of its own made of a period. Answers how many findings were written. */
    private function put(LegalAuditRun $run, LegalEntity $entity, LegalAuditPeriod $row, AuditPeriod $period, PeriodOutcome $outcome): int
    {
        $row->forceFill(['compared' => $outcome->compared]);

        if (! $outcome->wasExamined()) {
            return $this->notChecked($row, (string) $outcome->reason, (array) $outcome->said);
        }

        foreach ($outcome->findings as $finding) {
            $this->record($run, $entity, $row, $finding);
        }

        return $this->examined($row, $period, $outcome->versionIds, count($outcome->findings), $outcome->readOn);
    }

    /**
     * Mark a period as one that was judged, with the versions that judged it.
     *
     * Answers the number of findings written, so a caller returns it as it stands.
     *
     * @param  list<int>  $versionIds
     * @param  string|null  $readOn  the day the law was read at, where that is not the period's first
     */
    private function examined(LegalAuditPeriod $row, AuditPeriod $period, array $versionIds, int $found, ?string $readOn = null): int
    {
        $row->forceFill([
            'state' => LegalAuditPeriod::EXAMINED,
            'rules_resolved_on' => $readOn ?? $period->governingDate(),
            'rule_version_ids' => $versionIds,
            'findings_count' => $found,
            'settled_at' => now(),
        ])->save();

        return $found;
    }

    /**
     * The recorded tax against what this period's own rule version says it should have been.
     *
     * Both figures, and their signed difference, and no claim about which is right. A business may
     * have charged a rate a later version introduced; the mirror may be incomplete; the pack may be
     * wrong. This engine can tell none of those apart, and a finding that implied it could would be
     * the opinion §11 forbids.
     *
     * @param  array<string, Metric>  $figures
     * @param  list<array<string, mixed>>  $rates  as `TaxPosition` publishes them in its basis
     * @param  list<int>  $ofSalesAbroad  the rule versions that settled whether sales taxed abroad are in it
     */
    private function recordTaxDifference(
        LegalAuditRun $run,
        LegalEntity $entity,
        LegalAuditPeriod $row,
        AuditPeriod $period,
        array $figures,
        array $rates,
        array $ofSalesAbroad = [],
    ): int {
        $recorded = $figures['tax_collected'];
        $estimated = $figures['tax_estimated'];

        // The tax engine's own difference, never a second subtraction. It refuses an estimate that
        // reached only part of the period's sales, because the size of that "difference" is mostly
        // the part no rate was settled on — and it is the figure the tax screen shows, so the two
        // cannot disagree about one quarter.
        $difference = BigDecimal::of((string) $figures['estimate_difference']->decimal());

        if ($difference->abs()->isLessThanOrEqualTo(BigDecimal::of(self::TOLERANCE))) {
            return 0;
        }

        $total = $figures['sales_base'];

        return $this->record($run, $entity, $row, new AuditFinding(
            type: FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE,
            scope: $this->scopeOf($run),
            evidence: [[
                'kind' => 'period_comparison',
                'period_key' => $period->key,
                'rules_resolved_on' => $period->governingDate(),
                'rule_version_ids' => array_values(array_unique([...array_column($rates, 'rule_version_id'), ...$ofSalesAbroad])),
                'rules' => self::whenEachGoverned($rates),
            ]],
            methodologyByLocale: FindingType::describe(FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE),
            confidence: FindingConfidence::RULE_APPLIED,
            affectedPeriods: [$period->key],
            remediation: [
                'en' => 'Compare this period\'s recorded tax with the returns actually filed for it, and check the rule version named here against the published text it cites. A difference can come from either side: the two figures are set beside each other, and neither is said to be the right one.',
                'ar' => 'قارِن الضريبة المسجَّلة لهذه الفترة بالإقرارات المقدَّمة عنها فعلاً، وراجِع نسخة القاعدة المذكورة هنا مقابل النص المنشور الذي تستند إليه. وقد يأتي الفرق من أي من الجانبين: يوضع الرقمان جنباً إلى جنب ولا يُقال أيّهما الصحيح.',
            ],
            figures: array_filter([
                'tax_recorded' => $recorded->decimal(),
                'tax_estimated' => $estimated->decimal(),
                'difference' => (string) $difference,
                'sales_base' => $total->isAvailable() ? $total->decimal() : null,
            ], static fn (?string $value): bool => $value !== null),
            ruleVersionIds: array_values(array_unique([...array_column($rates, 'rule_version_id'), ...$ofSalesAbroad])),
            currency: (string) $run->currency_code,
        ));
    }

    /**
     * Sales in the period that no rule in force then covered.
     *
     * Its own finding type rather than a note on the difference, because it is a different claim.
     * A difference is "these two figures disagree"; this is "part of the period was never compared
     * at all", and folding the second into the first is how a reader comes to believe an estimate
     * covered sales it never saw. Where there is one of these there is no difference at all.
     *
     * Reached by the COUNT of unsettled shapes and not by their value. A shape whose sales were
     * all credited back is worth nought and is still a shape no rate was settled on, and a test on
     * the amount would file that period as clean.
     *
     * @param  array<string, Metric>  $figures
     * @param  list<array<string, mixed>>  $rates  as `TaxPosition` publishes them in its basis
     */
    private function recordUncoveredSales(
        LegalAuditRun $run,
        LegalEntity $entity,
        LegalAuditPeriod $row,
        AuditPeriod $period,
        array $figures,
        array $rates,
        int $undecided,
        int $shapes,
    ): int {
        $uncovered = $figures['base_without_a_decided_rate'];
        $covered = $figures['base_at_a_decided_rate'];

        return $this->record($run, $entity, $row, new AuditFinding(
            type: FindingType::SALES_WITHOUT_A_DECIDED_RATE,
            scope: $this->scopeOf($run),
            evidence: [[
                'kind' => 'unclassified_sale_base',
                'period_key' => $period->key,
                'sale_shapes_undecided' => $undecided,
                'sale_shapes' => $shapes,
                'rules_resolved_on' => $period->governingDate(),
                'rule_version_ids' => array_column($rates, 'rule_version_id'),
                'rules' => self::whenEachGoverned($rates),
            ]],
            methodologyByLocale: FindingType::describe(FindingType::SALES_WITHOUT_A_DECIDED_RATE),
            confidence: FindingConfidence::INCOMPLETE_EVIDENCE,
            affectedPeriods: [$period->key],
            remediation: [
                'en' => 'Open this period on the tax screen to see which shapes of sale no rate covered and what each rule could not answer about them. Either the pack states no rate for these goods, or the evidence a rate rule reads about them is not recorded in the accounting source. The recorded tax was not compared for this period, because the estimate would have covered less of it than the books do.',
                'ar' => 'افتح هذه الفترة في شاشة الضريبة لترى أشكال المبيعات التي لم تغطِّها نسبة وما تعذَّر على كل قاعدة الإجابة عنه بشأنها. فإمّا أن الحزمة لا تنص على نسبة لهذه السلع، وإمّا أن الدليل الذي تقرؤه قاعدة النسبة عنها غير مسجَّل في المصدر المحاسبي. ولم تُقارَن الضريبة المسجَّلة لهذه الفترة، لأن التقدير كان سيغطي منها أقل مما تغطيه الدفاتر.',
            ],
            figures: array_filter([
                'sales_base_without_a_decided_rate' => $uncovered->isAvailable() ? $uncovered->decimal() : null,
                'sales_base_at_a_decided_rate' => $covered->isAvailable() ? $covered->decimal() : null,
            ], static fn (?string $value): bool => $value !== null),
            ruleVersionIds: array_column($rates, 'rule_version_id'),
            currency: (string) $run->currency_code,
        ));
    }

    /**
     * Each rule version with the part of the period it governed, so a conclusion can be run again.
     *
     * @param  list<array<string, mixed>>  $rates
     * @return list<array{rule_key: string, rule_version_id: int, from: string, to: string}>
     */
    public static function whenEachGoverned(array $rates): array
    {
        return array_map(static fn (array $rate): array => [
            'rule_key' => (string) $rate['rule_key'],
            'rule_version_id' => (int) $rate['rule_version_id'],
            'from' => (string) $rate['from'],
            'to' => (string) $rate['to'],
        ], $rates);
    }

    /**
     * The run-level coverage findings, written once when the last period is settled.
     *
     * One finding naming every period it covers, rather than one finding per period. A six-year
     * sweep whose first two years predate the mirror has **one** coverage statement about eight
     * quarters — which is what `affected_periods` is for, and the only shape in which a reader
     * actually reads it.
     */
    private function recordCoverageFindings(LegalAuditRun $run, LegalEntity $entity): int
    {
        $written = 0;

        $byReason = [
            Unavailable::BEFORE_COVERAGE => [],
            Unavailable::NEVER_SYNCED => [],
        ];

        $rows = LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('state', LegalAuditPeriod::NOT_CHECKED)
            ->orderBy('period_start')
            ->get();

        $formation = $run->formation_on_record?->toDateString();
        $beforeFormation = [];

        foreach ($rows as $row) {
            $reason = (string) $row->unavailable_reason;

            if ($reason === Unavailable::BEFORE_COVERAGE
                && $formation !== null
                && $row->period_end?->toDateString() < $formation) {
                $beforeFormation[] = (string) $row->period_key;

                continue;
            }

            // Said of the documents only. What a profit or a duty lacks is on the period itself.
            if (array_key_exists($reason, $byReason) && AuditSubject::readsDocuments((string) $run->subject)) {
                $byReason[$reason][] = (string) $row->period_key;
            }
        }

        $uncovered = array_merge($byReason[Unavailable::BEFORE_COVERAGE], $byReason[Unavailable::NEVER_SYNCED]);

        if ($uncovered !== []) {
            $written += $this->record($run, $entity, null, new AuditFinding(
                type: FindingType::PERIOD_PRECEDES_MIRRORED_HISTORY,
                scope: $this->scopeOf($run),
                evidence: [[
                    'kind' => 'coverage_boundary',
                    'earliest_mirrored_document' => $run->earliest_mirrored_document?->toDateString(),
                    'periods_not_examined' => count($uncovered),
                ]],
                methodologyByLocale: FindingType::describe(FindingType::PERIOD_PRECEDES_MIRRORED_HISTORY),
                confidence: FindingConfidence::ARITHMETIC,
                affectedPeriods: $uncovered,
                remediation: [
                    'en' => 'Treat these periods as unexamined rather than as periods with nothing wrong. Extending the audit over them requires the accounting source to hold documents for them; where it never did, no re-synchronisation will create them.',
                    'ar' => 'عامِل هذه الفترات بوصفها غير مفحوصة لا بوصفها فترات لا خلل فيها. ويتطلب مدّ التدقيق إليها أن يحتفظ المصدر المحاسبي بمستندات عنها؛ وحيث لم يفعل قط، فلن تُنشئها إعادة مزامنة.',
                ],
            ));
        }

        if ($beforeFormation !== []) {
            $written += $this->record($run, $entity, null, new AuditFinding(
                type: FindingType::PERIOD_PRECEDES_FORMATION,
                scope: $this->scopeOf($run),
                evidence: [[
                    'kind' => 'formation_boundary',
                    'formation_on_record' => $formation,
                    'periods_before_formation' => count($beforeFormation),
                ]],
                methodologyByLocale: FindingType::describe(FindingType::PERIOD_PRECEDES_FORMATION),
                confidence: FindingConfidence::ARITHMETIC,
                affectedPeriods: $beforeFormation,
                remediation: [
                    'en' => 'No action is needed on the books. Narrow the audit window to begin at the formation date on record, or correct that date if it is wrong.',
                    'ar' => 'لا يلزم إجراء على الدفاتر. ضيِّق نافذة التدقيق لتبدأ من تاريخ التأسيس المسجَّل، أو صحِّح ذلك التاريخ إن كان خطأً.',
                ],
            ));
        }

        return $written;
    }

    /** Write a finding, and answer 1 so callers can count what they wrote. */
    private function record(
        LegalAuditRun $run,
        LegalEntity $entity,
        ?LegalAuditPeriod $row,
        AuditFinding $finding,
    ): int {
        LegalAuditFinding::query()->create(array_merge($finding->toArray(), [
            'legal_audit_run_id' => $run->id,
            'legal_entity_id' => $entity->id,
            'legal_audit_period_id' => $row?->id,
            'recorded_at' => now(),
        ]));

        return 1;
    }

    /**
     * Mark a period as one that could not be judged, with the reason in both languages.
     *
     * Always answers 0: a period that could not be checked has found nothing, and counting its
     * reason as a finding would let a sweep over an empty mirror report hundreds of them.
     *
     * @param  array{en: string, ar: string}  $said
     */
    private function notChecked(LegalAuditPeriod $row, string $reason, array $said): int
    {
        $row->forceFill([
            'state' => LegalAuditPeriod::NOT_CHECKED,
            'unavailable_reason' => $reason,
            'reason' => $said['en'],
            'reason_ar' => $said['ar'],
            'settled_at' => now(),
        ])->save();

        return 0;
    }

    /**
     * What the run was asked to examine, copied onto every finding.
     *
     * Denormalised deliberately: a finding exported on its own, or quoted in an advisor's email,
     * has to carry the population it was true of or it is a claim about an unstated scope. The Odoo
     * connections are named because a legal entity's companies may sit in more than one, and a
     * reader of a consolidated legal figure is owed the knowledge of how many independent
     * accounting sources it came from.
     *
     * @return array<string, mixed>
     */
    private function scopeOf(LegalAuditRun $run): array
    {
        $companies = $run->companyIds();

        return [
            'legal_entity_id' => (int) $run->legal_entity_id,
            'subject' => (string) $run->subject,
            'company_ids' => $companies,
            'odoo_connection_ids' => $companies === [] ? [] : DB::table('companies')
                ->whereIn('id', $companies)
                ->distinct()
                ->pluck('odoo_connection_id')
                ->map(intval(...))
                ->sort()
                ->values()
                ->all(),
            'from' => $run->scope_from?->toDateString(),
            'to' => $run->scope_to?->toDateString(),
            'period_frequency' => (string) $run->period_frequency,
            'currency' => $run->currency_code,
        ];
    }

    /**
     * The entity's own recorded formation date, or null where nobody recorded one.
     *
     * Read from the entity's own column, which is where owner §5 puts it — `LegalFactKey`'s dated
     * facts hold shareholders, licences and fiscal periods and have no formation key, so there is
     * no second place to look and no reconciliation to do between two.
     *
     * Null rather than a guess. §1 forbids inventing the date a business began, and a from-formation
     * sweep anchored on an assumed year would report years of "not checked" about a business that
     * may not have existed then — or, worse, would skip years that did. Where there is no formation
     * date, {@see self::open()} falls back to the earliest document in the mirror and the run records
     * that it did.
     */
    private function formationDate(LegalEntity $entity): ?string
    {
        $recorded = $entity->formation_date;

        return $recorded !== null
            ? CarbonImmutable::parse((string) $recorded)->toDateString()
            : null;
    }

    /**
     * The date of the earliest posted document the mirror holds for these companies.
     *
     * Filtered on `company_id`, which is Premier's own key and therefore already isolates one Odoo
     * connection from another — the mirror's Odoo ids are unique only inside their own database and
     * a filter on one of those would read another account's books. Drafts and removed rows are
     * excluded for the reason every other engine excludes them: a draft is somebody's unfinished
     * work and a removed row is one Odoo no longer has, and neither is evidence that history reaches
     * back to its date.
     *
     * @param  list<int>  $companies
     */
    private function earliestMirroredDocument(array $companies): ?string
    {
        if ($companies === []) {
            return null;
        }

        $earliest = DB::table('invoices')
            ->whereIn('company_id', $companies)
            ->where('state', 'posted')
            ->whereNull('removed_at')
            // `invoice_date`, which is the document's own date and the column every tax figure in
            // this module is filtered on. `date` is the accounting date and the two differ on a
            // document posted in a later period than it was issued in — a coverage boundary read
            // from one and a tax total read from the other would disagree about which periods the
            // mirror reaches.
            ->whereNotNull('invoice_date')
            ->min('invoice_date');

        return is_string($earliest) && $earliest !== ''
            ? CarbonImmutable::parse($earliest)->toDateString()
            : null;
    }

    /**
     * @return array{
     *     run_id: int, state: string, periods_settled: int, periods_remaining: int,
     *     findings_recorded: int, complete: bool,
     * }
     */
    private function summary(LegalAuditRun $run, int $settled, int $recorded): array
    {
        return [
            'run_id' => (int) $run->id,
            'state' => (string) $run->state,
            'periods_settled' => $settled,
            'periods_remaining' => $run->periodsNotAttempted(),
            'findings_recorded' => $recorded,
            'complete' => $run->state === LegalAuditRun::COMPLETE,
        ];
    }
}
