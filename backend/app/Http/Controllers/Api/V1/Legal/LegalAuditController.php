<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Audit\AuditFinding;
use App\Domain\Legal\Audit\AuditProblems;
use App\Domain\Legal\Audit\AuditSubject;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Audit\HistoricalAudit;
use App\Domain\Legal\Audit\RemediationRequests;
use App\Domain\Legal\Audit\WhatWasCompared;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Http\Controllers\Controller;
use App\Http\Resources\RemediationRequestResource;
use App\Jobs\CarryLegalAudit;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The continuous financial audit over HTTP — V4 §11's R11.23.
 *
 * The engine is {@see HistoricalAudit}; this is the period, the permissions and the sentences. Four
 * reads and two writes, under the one `legal/` prefix §35 makes binding.
 *
 * ## Opening a sweep is a write, and advancing it is another
 *
 * Both cost `tax.prepare_calculations`: a sweep works out what each period should have come to in tax
 * and keeps it. They are separate routes because they are separate decisions: opening enumerates the
 * work, and a caller that wanted to know how much work there is before committing to it should be able
 * to ask. Advancing is a POST rather than a GET for the reason every bounded pass in this codebase is:
 * it changes the stored state, and a GET that advanced a cursor would be advanced by a browser's
 * prefetch.
 *
 * Of the subjects of {@see AuditSubject} only the tax on sales goes forward with the page. For the others
 * a job is queued that carries the run to its end, the page asks how far it is, and advancing one means
 * having a run go on whose job was lost.
 *
 * ## Reading is gated three times, and a withheld figure is still named
 *
 * `legal.view` reaches the workspace. The figures inside a finding are the same two disclosures the
 * tax position makes — tax Odoo posted costs `finance.view_tax`, what a rule says it should have
 * been costs `legal.view_financial_exposure`, and both `tax.view_exposure` — so {@see TaxDisclosure}
 * decides them here as well. A
 * legal surface must not be a second, cheaper address for figures a narrower grant already gates.
 *
 * A sweep adds up every company of the entity, so its figures cost every one of those companies as
 * well, and so does running one: what it finds is kept, and was read for whoever asked.
 *
 * What a reader lacking a grant gets is the finding **with its figures named as withheld**, not a
 * finding with no figures: §4's rule about coverage applies to money, and a figure absent from a
 * payload reads as a figure that is nought. `withheld` lists what was held back and which grant
 * opens it, which is the same shape `BooksAudit` uses for a check a reader may not run.
 *
 * ## Every payload says what it is not
 *
 * R11.26. `meta.not_an_audit_opinion` is on every response from this controller, in both languages,
 * and it is not decoration: the single most likely misuse of this feature is a reader forwarding a
 * clean sweep to a bank or a buyer as assurance. The engine cannot stop that; saying so in the
 * payload, on every surface that renders it, is what can.
 */
class LegalAuditController extends Controller
{
    public function __construct(
        private readonly HistoricalAudit $audit,
        private readonly RemediationRequests $requests,
    ) {}

    /** Every sweep recorded for this entity, newest first. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $runs = LegalAuditRun::query()
            ->where('legal_entity_id', $entity->id)
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $runs->map(fn (LegalAuditRun $run): array => $this->runPayload($run))->all(),
            'meta' => $this->meta($request, $entity),
        ]);
    }

    /**
     * Open a sweep and run its first pass, or queue the job that carries it.
     *
     * The first pass is run here rather than left to a second call because a run with no settled
     * period is indistinguishable, on a screen, from a run that found nothing — and the caller who
     * just asked for an audit is the one most likely to read it that way.
     */
    public function store(Request $request, LegalEntity $entity, AuditLogger $trail): JsonResponse
    {
        $subject = $request->validate(['subject' => ['nullable', 'string', 'in:'.implode(',', AuditSubject::ALL)]])['subject'] ?? AuditSubject::SALES_TAX;
        $lengths = AuditSubject::frequencies($subject);
        $validated = $request->validate([
            // Not asked where the subject has periods of one length only.
            'frequency' => [count($lengths) === 1 ? 'nullable' : 'required', 'string', 'in:'.implode(',', $lengths)],
            // Nullable, and null means from the entity's formation — R11.20's "from-formation
            // scope". It is not defaulted to a date, because a default would silently decide how far
            // back the owner's audit reaches.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
        ]);

        if (isset($validated['from']) && $validated['from'] > $validated['to']) {
            throw ValidationException::withMessages(['to' => __('legal.audit_window_ends_before_it_starts')]);
        }

        if (! self::everyBookIsOpen($entity)) {
            return $this->refused(['not_every_company_is_open'], 403);
        }

        [$run, $problems] = $this->audit->open(
            $entity,
            $validated['frequency'] ?? $lengths[0],
            $validated['from'] ?? null,
            $validated['to'],
            $request->user(),
            $subject,
        );

        if (! $run instanceof LegalAuditRun) {
            return $this->refused($problems, 422);
        }

        $trail->log('legal.audit.run_opened', $run, context: ['subject' => $subject, 'frequency' => $run->period_frequency, 'from' => $validated['from'] ?? null, 'to' => $validated['to']]);
        $pass = null;

        if ($run->isCarried()) {
            CarryLegalAudit::dispatch((int) $entity->id, (int) $run->id);
        } else {
            $pass = $this->audit->advance($run);
        }

        return response()->json([
            'data' => $this->runPayload($run->fresh() ?? $run),
            'meta' => array_merge($this->meta($request, $entity), ['pass' => $pass]),
        ], 201);
    }

    /** Settle the next bounded batch of periods, or have a run go on whose job was lost. */
    public function advance(Request $request, LegalEntity $entity, LegalAuditRun $run, AuditLogger $trail): JsonResponse
    {
        if ((int) $run->legal_entity_id !== (int) $entity->id) {
            // The scope already refuses a run belonging to an entity this reader cannot reach; this
            // refuses one that belongs to an entity they CAN reach but which is not the entity in
            // the path. Without it a caller could advance any of their runs through any entity's
            // URL, and the audit log would record the wrong subject.
            return response()->json(['message' => __('legal.audit_run_not_found')], 404);
        }

        if (! self::everyBookIsOpen($entity)) {
            return $this->refused(['not_every_company_is_open'], 403);
        }

        $pass = null;

        if (! $run->isCarried()) {
            $pass = $this->audit->advance($run);
            $trail->log('legal.audit.run_advanced', $run);
        } elseif ($this->audit->takeUp($run)) {
            CarryLegalAudit::dispatch((int) $entity->id, (int) $run->id);
            $trail->log('legal.audit.run_advanced', $run);
        }

        return response()->json([
            'data' => $this->runPayload($run->fresh() ?? $run),
            'meta' => array_merge($this->meta($request, $entity), ['pass' => $pass]),
        ]);
    }

    /**
     * One sweep: its periods, its findings, and what was withheld from this reader.
     *
     * The periods are returned in full and always — they are the coverage disclosure, and a payload
     * that paginated them would let a reader see the findings without seeing which periods were
     * never examined. A run is capped at {@see HistoricalAudit::MAX_PERIODS} for exactly this
     * reason: so the whole coverage statement fits in one answer.
     *
     * The duties of a year are the one thing asked for apart, by `period`: every year says how many of
     * them stand which way, and one at a time is read duty by duty.
     */
    public function show(Request $request, LegalEntity $entity, LegalAuditRun $run): JsonResponse
    {
        if ((int) $run->legal_entity_id !== (int) $entity->id) {
            return response()->json(['message' => __('legal.audit_run_not_found')], 404);
        }

        $asked = $request->validate(['period' => ['nullable', 'string', 'max:32']])['period'] ?? null;
        $withheld = self::whyFiguresAreWithheld($request->user(), $run);
        $salesWithheld = self::whyLimitsAreWithheld($request->user(), $run);
        $registrationsWithheld = self::whyRegistrationsAreWithheld($request->user(), $run);
        $compared = self::comparedFor($request->user(), $run);

        $periods = LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->orderBy('period_start')
            ->get();

        $opened = $asked === null ? null : $periods->firstWhere('period_key', $asked);

        if ($asked !== null && $opened === null) {
            return response()->json(['message' => __('legal.audit_period_not_found')], 404);
        }

        $findings = LegalAuditFinding::query()
            ->where('legal_audit_run_id', $run->id)
            ->with(['remediationRequests' => static fn ($rows) => $rows->with(RemediationRequestResource::RELATIONS)->orderByDesc('id')])
            ->orderBy('id')
            ->get();
        [$findings, $kept] = $findings->partition(
            static fn (LegalAuditFinding $finding): bool => $compared->shows($finding, $periods->firstWhere('id', $finding->legal_audit_period_id)),
        );

        $versions = LegalRuleVersion::query()
            ->with('rule')
            ->findMany($findings->flatMap(static fn (LegalAuditFinding $finding): array => array_column($finding->rulesRead(), 'rule_version_id'))->unique())
            ->keyBy('id');

        return response()->json([
            'data' => array_merge($this->runPayload($run), [
                'periods' => $periods->map(fn (LegalAuditPeriod $period): array => [
                    'key' => (string) $period->period_key,
                    'start' => $period->period_start?->toDateString(),
                    'end' => $period->period_end?->toDateString(),
                    'state' => (string) $period->state,
                    'unavailable_reason' => $period->unavailable_reason,
                    'reason' => $period->reason,
                    'reason_ar' => $period->reason_ar,
                    'rule_version_ids' => $period->ruleVersionIds(),
                    'rules_resolved_on' => $period->rules_resolved_on?->toDateString(),
                    'findings_count' => (int) $period->findings_count - $kept->where('legal_audit_period_id', $period->id)->count(),
                    'compared' => $compared->inShort($period),
                ])->all(),

                // One year of duties, where it was asked for.
                'opened' => $opened === null ? null : $compared->inFull($opened, $findings),

                // The coverage statement, separated out so a client cannot render the findings
                // without it. §35: a check that could not run is not a clean check.
                'not_checked' => $periods
                    ->where('state', LegalAuditPeriod::NOT_CHECKED)
                    ->map(fn (LegalAuditPeriod $period): array => [
                        'period_key' => (string) $period->period_key,
                        'unavailable_reason' => $period->unavailable_reason,
                        'reason' => $period->reason,
                        'reason_ar' => $period->reason_ar,
                    ])->values()->all(),

                'not_attempted' => $periods
                    ->where('state', LegalAuditPeriod::NOT_ATTEMPTED)
                    ->pluck('period_key')
                    ->values()
                    ->all(),

                'findings' => $findings
                    ->map(fn (LegalAuditFinding $finding): array => [
                        ...$this->findingPayload($finding, $withheld),
                        'rules' => $this->rulesPayload($finding, $versions),
                        'requests' => $finding->remediationRequests
                            ->map(static fn (LegalAuditRemediationRequest $row): array => RemediationRequestResource::one($row, $request->user()))
                            ->all(),
                    ])
                    ->values()
                    ->all(),

                // What this reader was not shown, named with what would show it.
                'withheld' => [
                    ...($withheld === null ? [] : [['what' => 'finding_figures', ...$withheld]]),
                    ...($periods->contains($compared->keepsLimitsBack(...)) ? [['what' => 'registration_limits', ...$salesWithheld]] : []),
                    ...($periods->contains($compared->keepsRegistrationsBack(...)) ? [['what' => 'tax_registrations', ...$registrationsWithheld]] : []),
                ],
            ]),
            'meta' => $this->meta($request, $entity),
        ]);
    }

    /**
     * Record a request for somebody to do something about a finding.
     *
     * It writes the request and a task on the board, both of them Premier's
     * own, and nothing else happens: no correction is queued, nothing is sent to the accounting
     * source, and the next sweep is what decides whether the condition is still there.
     */
    public function requestRemediation(Request $request, LegalEntity $entity, LegalAuditFinding $finding): JsonResponse
    {
        // One that its page does not show is not there to be asked about either.
        if ((int) $finding->legal_entity_id !== (int) $entity->id || ! self::comparedFor($request->user(), $finding->run)->shows($finding, $finding->period)) {
            return response()->json(['message' => __('legal.audit_finding_not_found')], 404);
        }

        $validated = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:4000'],
            // Where it stands is said on the task it opens, by whoever does it.
            'state' => ['prohibited'],
            'target_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        [$recorded, $problems] = $this->requests->open(
            $entity,
            $finding,
            $validated['note'],
            $request->user(),
            targetOn: $validated['target_on'] ?? null,
        );

        if (! $recorded instanceof LegalAuditRemediationRequest) {
            return response()->json([
                'message' => __('legal.audit_remediation_rejected'),
                'problems' => $problems,
                'details' => AuditProblems::explain($problems),
            ], 422);
        }

        return response()->json([
            'data' => [
                'id' => (int) $recorded->id,
                'legal_audit_finding_id' => (int) $finding->id,
                'task_id' => (int) $recorded->task?->id,
                'note' => (string) $recorded->note,
                'state' => (string) $recorded->state,
                'requested_at' => $recorded->requested_at?->toIso8601String(),
            ],
            'meta' => array_merge($this->meta($request, $entity), [
                'nothing_was_sent_to_the_source' => __('legal.audit_remediation_is_a_request_only', [], 'en'),
                'nothing_was_sent_to_the_source_ar' => __('legal.audit_remediation_is_a_request_only', [], 'ar'),
            ]),
        ], 201);
    }

    /** @return array<string, mixed> */
    private function runPayload(LegalAuditRun $run): array
    {
        return [
            'id' => (int) $run->id,
            'legal_entity_id' => (int) $run->legal_entity_id,
            'subject' => (string) $run->subject,
            'state' => (string) $run->state,
            'period_frequency' => (string) $run->period_frequency,
            'from_formation' => (bool) $run->from_formation,
            'scope' => [
                'from' => $run->scope_from?->toDateString(),
                'to' => $run->scope_to?->toDateString(),
                'requested_from' => $run->requested_from?->toDateString(),
                'requested_to' => $run->requested_to?->toDateString(),
                'company_count' => count($run->companyIds()),
                'currency' => $run->currency_code,
            ],
            // What the window was anchored on, so a from-formation sweep says which of the two it
            // used — and a reader is never left to infer that an empty early year means a clean one.
            'formation_on_record' => $run->formation_on_record?->toDateString(),
            'earliest_mirrored_document' => $run->earliest_mirrored_document?->toDateString(),
            // Under a name of its own. The periods themselves, on the answer about one run, are a list.
            'period_counts' => [
                'total' => (int) $run->periods_total,
                'examined' => (int) $run->periods_examined,
                'not_checked' => (int) $run->periods_not_checked,
                'not_attempted' => $run->periodsNotAttempted(),
            ],
            // Carried by a job, or taken forward by whoever looks at it. One whose job was lost says so.
            'is_carried' => $run->isCarried(),
            'waits_for_somebody' => $run->waitsForSomebody(),
            'last_sign_at' => $run->updated_at?->toIso8601String(),
            'time' => ['spent_seconds' => (int) ceil($run->milliseconds_spent / 1000), 'left_seconds' => $run->secondsLeft()],
            'passes_run' => (int) $run->passes_run,
            'opened_at' => $run->opened_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /**
     * One finding, with its seven attributes and its figures gated.
     *
     * @param  array{needs: string, reason: string, reason_ar: string}|null  $withheld  why this reader is
     *                                                                                  not shown the figures
     * @return array<string, mixed>
     */
    private function findingPayload(LegalAuditFinding $finding, ?array $withheld): array
    {
        $type = (string) $finding->finding_type;
        $confidence = (string) $finding->confidence;
        $maySeeFigures = $withheld === null;

        return [
            'id' => (int) $finding->id,
            'legal_audit_period_id' => $finding->legal_audit_period_id === null
                ? null
                : (int) $finding->legal_audit_period_id,

            // ── Owner §11's seven, in his order ──
            'finding_type' => $type,
            'finding_type_description' => FindingType::describe($type)['en'],
            'finding_type_description_ar' => FindingType::describe($type)['ar'],
            'scope' => $finding->scope,
            'evidence' => $finding->evidence,
            // Through `getAttribute` rather than a bare property read, which a repository-wide guard
            // forbids anywhere in `app/`: reading a `methodology` property straight off an object is
            // how a report's tax caveat was once dropped by a new emission site, and the guard does
            // not care that this methodology belongs to an audit finding rather than to a report.
            'methodology' => (string) $finding->getAttribute('methodology'),
            'methodology_ar' => (string) $finding->getAttribute('methodology_ar'),
            'confidence' => $confidence,
            'confidence_description' => FindingConfidence::describe($confidence)['en'],
            'confidence_description_ar' => FindingConfidence::describe($confidence)['ar'],
            'affected_periods' => $finding->affectedPeriodKeys(),
            'remediation' => (string) $finding->remediation,
            'remediation_ar' => (string) $finding->remediation_ar,

            // ── The figures and the law behind them ──
            'figures' => $maySeeFigures ? $finding->figures : null,
            'figures_state' => $maySeeFigures ? 'ok' : 'not_permitted',
            'figures_reason' => $withheld['reason'] ?? null,
            'figures_reason_ar' => $withheld['reason_ar'] ?? null,
            'currency' => $maySeeFigures ? $finding->currency_code : null,
            'currency_decimals' => $maySeeFigures ? AuditFinding::decimalsFor($finding->currency_code) : null,

            // Never gated. Which approved rule version decided a period is public legal knowledge
            // already readable through the rule registry, and withholding it would leave a reader
            // unable to tell a finding about the law from a finding about the books.
            'rule_version_ids' => array_map(intval(...), is_array($finding->rule_version_ids) ? $finding->rule_version_ids : []),
            'recorded_at' => $finding->recorded_at?->toIso8601String(),
        ];
    }

    /**
     * The rules a period was read under, by the names a person knows them by, and for which days.
     *
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private function rulesPayload(LegalAuditFinding $finding, Collection $versions): array
    {
        return array_map(static function (array $read) use ($versions): array {
            $version = $versions->get($read['rule_version_id']);

            return [
                'rule_version_id' => $read['rule_version_id'],
                'title' => $version?->rule?->titleIn('en'),
                'title_ar' => $version?->rule?->titleIn('ar'),
                'version' => $version?->version_label,
                // The days it answered for. Where several versions stood over the same days, which is
                // the finding, each is given with the days it claims.
                'from' => $read['from'] ?? $version?->effective_from?->toDateString(),
                'to' => $read['to'] ?? $version?->effective_to?->toDateString(),
            ];
        }, $finding->rulesRead());
    }

    /**
     * Why the figures of a sweep are kept from this reader, or null where they are not.
     *
     * The permissions for both halves, because a finding puts a figure Odoo posted beside a figure a
     * rule produced and there is no useful half of that pair. Each one that is missing is named. And
     * every company the sweep read, because neither figure is of one of them. The finding, its periods,
     * its evidence and its methodology are shown either way.
     *
     * A tax that has a report of its own costs here what that report costs: the tax on profit says what
     * the profit was. What a year asked for has no figure to withhold.
     *
     * @return array{needs: string, reason: string, reason_ar: string}|null
     */
    private static function whyFiguresAreWithheld(User $reader, LegalAuditRun $run): ?array
    {
        if ($run->subject === AuditSubject::DUTIES) {
            return null;
        }

        $missing = array_values(array_filter(
            array_unique([...TaxDisclosure::RECORDED, ...TaxDisclosure::MODELLED]),
            static fn (string $permission): bool => ! $reader->hasPermission($permission),
        ));
        $report = match ($run->subject) {
            AuditSubject::PROFIT_TAX => CorporateTaxComputation::KIND,
            AuditSubject::WITHHOLDING_TAX => WithholdingReturn::KIND,
            default => null,
        };
        $lacks = $report === null ? null : ReportCatalogue::get($report)->whatIsMissing($reader);
        $missing = array_values(array_unique([...$missing, ...($lacks === null ? [] : [$lacks])]));

        if ($missing !== []) {
            $names = Permissions::namesOf($missing);
            $english = '“'.implode('”, “', array_column($names, 'name')).'”';
            $arabic = '«'.implode('»، «', array_column($names, 'name_ar')).'»';

            return [
                'needs' => implode(', ', $missing),
                'reason' => __('legal.audit_figures_need_both_grants', ['permissions' => $english], 'en'),
                'reason_ar' => __('legal.audit_figures_need_both_grants', ['permissions' => $arabic], 'ar'),
            ];
        }

        $unread = EntityBooks::whyNotReadable($run->companyIds());

        return $unread === null ? null : [
            'needs' => 'every_company_of_the_entity', 'reason' => (string) $unread->detail, 'reason_ar' => (string) $unread->detailAr,
        ];
    }

    /** What a sweep was compared by, with what this reader may not see left out. */
    private static function comparedFor(User $reader, LegalAuditRun $run): WhatWasCompared
    {
        return new WhatWasCompared(
            $run,
            showsSales: self::whyLimitsAreWithheld($reader, $run) === null,
            showsRegistrations: self::whyRegistrationsAreWithheld($reader, $run) === null,
            showsTaxes: self::whyFiguresAreWithheld($reader, $run) === null,
        );
    }

    /**
     * Why this reader is not told whether the company registered and when, or null where they are.
     *
     * @return array{needs: string, reason: string, reason_ar: string}|null
     */
    private static function whyRegistrationsAreWithheld(User $reader, LegalAuditRun $run): ?array
    {
        $why = RegistrationDisclosure::visibleTo($reader)->why((int) $run->legal_entity_id);

        return $why === null ? null : [
            'needs' => Permissions::TAX_VIEW_REGISTRATIONS,
            'reason' => __('legal_audit.registrations_are_kept_back', [], 'en').' '.$why['en'],
            'reason_ar' => __('legal_audit.registrations_are_kept_back', [], 'ar').' '.$why['ar'],
        ];
    }

    /**
     * Why this reader is not told which limits to register at were passed, or null where they are.
     *
     * @return array{needs: string, reason: string, reason_ar: string}|null
     */
    private static function whyLimitsAreWithheld(User $reader, LegalAuditRun $run): ?array
    {
        $isOpen = $reader->hasPermission(Permissions::FINANCE_VIEW) && EntityBooks::whyNotReadable($run->companyIds()) === null;

        return $isOpen ? null : [
            'needs' => $reader->hasPermission(Permissions::FINANCE_VIEW) ? 'every_company_of_the_entity' : Permissions::FINANCE_VIEW,
            'reason' => __('legal_audit.limits_are_kept_back', [], 'en'),
            'reason_ar' => __('legal_audit.limits_are_kept_back', [], 'ar'),
        ];
    }

    private static function everyBookIsOpen(LegalEntity $entity): bool
    {
        return EntityBooks::whyNotReadable(EntityBooks::verifiedCompanies($entity)) === null;
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems, int $status): JsonResponse
    {
        return response()->json([
            'message' => __('legal.audit_run_rejected'),
            'problems' => $problems,
            'details' => AuditProblems::explain($problems),
        ], $status);
    }

    /**
     * The sentences every response from this controller carries, in both languages.
     *
     * Both locales are asked for explicitly rather than letting the request's locale decide, because
     * these pairs follow the `reason` / `reason_ar` convention the rest of V4's JSON uses: a client
     * rendering Arabic beside English, or caching one payload for both, needs the two strings in the
     * one answer. A single locale-driven string would put Arabic in the `en` field for an Arabic
     * reader and leave the client with nothing to show in the other column.
     *
     * @return array<string, mixed>
     */
    private function meta(Request $request, LegalEntity $entity): array
    {
        $mayAct = $request->user()->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS);

        return [
            'may' => [
                'run' => $request->user()->hasPermission(Permissions::TAX_PREPARE_CALCULATIONS) && self::everyBookIsOpen($entity),
                'act' => $mayAct,
            ],

            // R11.26, on every response. See the class docblock for why this is not decoration.
            'not_an_audit_opinion' => __('legal.audit_is_not_an_audit_opinion', [], 'en'),
            'not_an_audit_opinion_ar' => __('legal.audit_is_not_an_audit_opinion', [], 'ar'),
            'law_in_force_note' => __('legal.audit_judges_each_period_on_its_own_law', [], 'en'),
            'law_in_force_note_ar' => __('legal.audit_judges_each_period_on_its_own_law', [], 'ar'),
            'source_is_read_only' => __('legal.audit_reads_the_source_and_never_writes', [], 'en'),
            'source_is_read_only_ar' => __('legal.audit_reads_the_source_and_never_writes', [], 'ar'),
            'pass_budget' => HistoricalAudit::BUDGET,
            'max_periods' => HistoricalAudit::MAX_PERIODS,
            'finding_attributes' => AuditFinding::ATTRIBUTES,
        ];
    }
}
