<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Approvals\ApprovalDigest;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\ClosingChecklistItem;
use App\Models\ClosingPeriod;

/**
 * Whether a period is ready, what is holding it, and the sentence that keeps the answer honest —
 * V4 §12 R12.15, R12.16, R12.17.
 *
 * Derived per request, never stored. A readiness computed last night and read this morning is a
 * statement about a mirror that has moved, and the first time it disagrees with the ledger the owner
 * has two answers and no way to tell which is the business. `TaxPosition` (in `Domain\Legal\Tax`)
 * records the same decision in the same words, and the Control Tower before it.
 *
 * ## The two rules that matter more than the feature
 *
 * **A close is never presented as complete while a blocking item is unresolved.** Every blocking
 * input is collected, each one that is not satisfied is named, and `state` cannot leave
 * {@see self::BLOCKED} while that list is non-empty. The list is built from absences — a checklist
 * item with no completion row, a blocker whose status is still open, a check that did not run — so
 * the default for anything nobody has touched is *holding the close back*.
 *
 * **Unknown never reads as clear.** A check that was not run is not a check that found nothing.
 * {@see LedgerReview} returns `BooksAudit`'s shape, where `clean` is `$ran > 0 && $found === []`,
 * and this class treats `checks_run === 0` as its own blocking reason rather than as an empty
 * findings list. §35: "unknown is not compliant, missing is not zero, and incomplete evidence is not
 * confirmed compliance."
 *
 * ## No score, no percentage
 *
 * V3 §30 forbids one and `DataQualityCoverageTest::the_four_states_stay_four_and_none_of_them_is_a_score`
 * enforces its absence one page over. What is published instead is the same methodology block the
 * Quality Center publishes: how many blocking inputs there were, how many are satisfied, how many
 * are unknown, and the explicit note that no score is given. A "72% ready" on a close is the single
 * most misleading number this module could print, because the missing 28% is exactly the part that
 * would stop a filing.
 *
 * ## Why none of these states is `compliant`, `audited` or `filed`
 *
 * R12.17 forbids the three words in the closing vocabulary, and §12's own sentence says a completed
 * checklist is neither a legally compliant filing nor an audited financial statement. The strongest
 * state here is {@see self::APPROVAL_RECORDED}, which means precisely that a person holding the
 * approval authority decided, against a payload whose digest is on the approval row. Every payload
 * carries {@see self::disclaimer()} in both languages so the sentence survives a screenshot, an
 * export and a file read months later.
 */
final class ClosingReadiness
{
    /** Something blocking is outstanding, unknown, or withheld. */
    public const BLOCKED = 'blocked';

    /** Nothing blocking is outstanding and no accountant review has been recorded yet. */
    public const READY_FOR_REVIEW = 'ready_for_review';

    /** An accountant review is recorded against this exact period state. */
    public const REVIEW_RECORDED = 'review_recorded';

    /** A final approval is recorded and its digest still matches what the period says now. */
    public const APPROVAL_RECORDED = 'approval_recorded';

    /**
     * An approval existed and no longer stands: the period was reopened, or the figures moved.
     *
     * A state of its own rather than a fall back to {@see self::BLOCKED}, because R12.13 requires
     * the superseded approval to be kept and marked rather than deleted, and a reader is owed the
     * difference between "nobody has approved this" and "this was approved and the ground moved".
     */
    public const APPROVAL_INVALIDATED = 'approval_invalidated';

    /** @var list<string> */
    public const STATES = [
        self::BLOCKED,
        self::READY_FOR_REVIEW,
        self::REVIEW_RECORDED,
        self::APPROVAL_RECORDED,
        self::APPROVAL_INVALIDATED,
    ];

    public function __construct(private readonly LedgerReview $ledger = new NoLedgerReview) {}

    /**
     * The bilingual sentence every readiness payload and every exported package carries — R12.17.
     *
     * @return array{en: string, ar: string}
     */
    public static function disclaimer(): array
    {
        return [
            'en' => 'A completed closing checklist is not a legally compliant filing and not an audited '
                .'financial statement. It records what this business did and what it still owes before a '
                .'qualified accountant or auditor reaches their own conclusion.',
            'ar' => 'قائمة الإقفال المكتملة ليست إقراراً مستوفياً للنظام وليست قوائم مالية مُدقَّقة. فهي تسجّل '
                .'ما قام به هذا العمل وما لا يزال مطلوباً منه قبل أن يصل محاسب أو مدقق مؤهَّل إلى نتيجته.',
        ];
    }

    /**
     * The readiness of one period.
     *
     * @return array<string, mixed>
     */
    public function for(ClosingPeriod $period): array
    {
        $checklist = $this->checklist($period);
        $blockers = $this->blockers($period);
        $ledger = $this->ledger->for($period);

        $holding = [
            ...$this->checklistHolds($checklist),
            ...$this->blockerHolds($blockers),
            ...$this->ledgerHolds($ledger),
        ];

        $fingerprint = $this->fingerprint($period, $checklist, $blockers, $ledger);
        $approval = $this->approvalFor($period, $fingerprint);

        return [
            'state' => $this->state($holding, $approval),
            // Named, every one of them, in both languages. R12.16: "the blocking reason is named".
            'holding_the_close' => $holding,
            'checklist' => $checklist,
            'missing_data' => $blockers,
            'reconciliation' => $ledger,
            'approval' => $approval,
            // R12.14's artifact key, as far as this workstream can honestly produce one. See
            // `fingerprint()` for what it does and does not cover.
            'source_fingerprint' => $fingerprint,
            'how_this_was_measured' => $this->howMeasured($holding, $checklist, $blockers, $ledger),
            'disclaimer' => self::disclaimer(),
        ];
    }

    /**
     * The checklist as a reader sees it: every declared item, with its completion or without one.
     *
     * The outstanding set is the registry minus the stored completions, so it cannot drift from what
     * is stored — there is nowhere for an outstanding item to be recorded wrongly.
     *
     * @return array<string, mixed>
     */
    public function checklist(ClosingPeriod $period): array
    {
        /** @var array<string, ClosingChecklistItem> $completions */
        $completions = ClosingChecklistItem::query()
            ->where('closing_period_id', '=', $period->id)
            ->with('completer')
            ->get()
            ->keyBy('item_key')
            ->all();

        $items = [];

        foreach (ChecklistRegistry::forScope((string) $period->scope) as $key => $definition) {
            $row = $completions[$key] ?? null;

            $items[] = [
                ...$definition->toArray(),
                'complete' => $row !== null,
                'completed_by' => $row?->completer?->signInLabel(),
                'completed_at' => $row?->completed_at?->toIso8601String(),
                'evidence_reference' => $row?->evidence_reference,
                'note' => $row?->note,
            ];

            unset($completions[$key]);
        }

        /*
         * Completions whose key the registry no longer declares. Reported rather than dropped: a
         * person recorded this on a date, and a close whose history silently loses steps is one
         * nobody can reconstruct. They hold nothing back — an item the registry has withdrawn is not
         * something this close still asks for.
         */
        $retired = [];

        foreach ($completions as $key => $row) {
            $retired[] = [
                'key' => (string) $key,
                'completed_by' => $row->completer?->signInLabel(),
                'completed_at' => $row->completed_at?->toIso8601String(),
            ];
        }

        return ['items' => $items, 'retired' => $retired];
    }

    /**
     * The missing-data register for this period.
     *
     * No amount anywhere, because the table holds none — see `ClosingBlocker`'s docblock for why.
     *
     * @return list<array<string, mixed>>
     */
    public function blockers(ClosingPeriod $period): array
    {
        return ClosingBlocker::query()
            ->where('closing_period_id', '=', $period->id)
            ->with(['raiser', 'answerer'])
            ->orderBy('id')
            ->get()
            ->map(static fn (ClosingBlocker $row): array => [
                'id' => (int) $row->id,
                'subject' => (string) $row->subject,
                'subject_ar' => (string) $row->subject_ar,
                'affects' => (string) $row->affects,
                'affects_ar' => (string) $row->affects_ar,
                'requested_from' => $row->requested_from,
                'due_on' => $row->due_on?->toDateString(),
                'status' => (string) $row->status,
                'blocking' => (bool) $row->blocking,
                'raised_by' => $row->raiser?->signInLabel(),
                'raised_at' => $row->raised_at?->toIso8601String(),
                'answered_by' => $row->answerer?->signInLabel(),
                'answered_at' => $row->answered_at?->toIso8601String(),
                'answer' => $row->answer,
            ])
            ->all();
    }

    /**
     * Every blocking checklist item with no completion recorded.
     *
     * @param  array<string, mixed>  $checklist
     * @return list<array<string, mixed>>
     */
    private function checklistHolds(array $checklist): array
    {
        $holds = [];

        /** @var list<array<string, mixed>> $items */
        $items = $checklist['items'];

        foreach ($items as $item) {
            if ($item['blocking'] !== true || $item['complete'] === true) {
                continue;
            }

            $holds[] = [
                'reason' => 'checklist_item_outstanding',
                'subject' => (string) $item['key'],
                'detail' => 'Nobody has recorded that this step was done: '.$item['label'].'.',
                'detail_ar' => 'لم يسجّل أحد إتمام هذه الخطوة: '.$item['label_ar'].'.',
            ];
        }

        return $holds;
    }

    /**
     * Every open entry in the register that was declared to hold the close back.
     *
     * @param  list<array<string, mixed>>  $blockers
     * @return list<array<string, mixed>>
     */
    private function blockerHolds(array $blockers): array
    {
        $holds = [];

        foreach ($blockers as $row) {
            if ($row['status'] !== ClosingBlocker::OPEN || $row['blocking'] !== true) {
                continue;
            }

            $holds[] = [
                'reason' => 'missing_data_unanswered',
                'subject' => 'blocker:'.$row['id'],
                'detail' => 'Financial data the close needs has not arrived: '.$row['subject'].'.',
                'detail_ar' => 'بيانات مالية يحتاجها الإقفال لم تصل بعد: '.$row['subject_ar'].'.',
            ];
        }

        return $holds;
    }

    /**
     * What the ledger checks are holding back — including, first, their not having run.
     *
     * @param  array<string, mixed>  $ledger
     * @return list<array<string, mixed>>
     */
    private function ledgerHolds(array $ledger): array
    {
        $holds = [];

        if ((int) $ledger['checks_run'] === 0) {
            $holds[] = [
                'reason' => 'reconciliation_not_checked',
                'subject' => 'ledger',
                'detail' => (string) ($ledger['reason'] ?? 'No reconciliation check has been run for this period.'),
                'detail_ar' => (string) ($ledger['reason_ar'] ?? 'لم يُجرَ أي فحص تسوية لهذه الفترة.'),
            ];
        }

        /** @var list<array<string, mixed>> $findings */
        $findings = $ledger['findings'];

        foreach ($findings as $finding) {
            $holds[] = [
                'reason' => 'reconciliation_finding',
                'subject' => (string) ($finding['key'] ?? 'unknown'),
                'detail' => (string) ($finding['label'] ?? 'A reconciliation check found something.'),
                'detail_ar' => (string) ($finding['label_ar'] ?? 'وجد فحص تسوية أمراً يستدعي النظر.'),
            ];
        }

        /*
         * A check that could not run for want of data, and a check withheld from this reader, each
         * hold the close back in their own right. The second is not a disclosure: the reader is told
         * that a check exists and was not shown to them, which they can already infer from the
         * permission catalogue, and the alternative is a close that reads as reconciled because the
         * reader could not see the one check that failed.
         */
        foreach (['not_checked' => 'reconciliation_not_checked', 'withheld' => 'reconciliation_withheld'] as $key => $reason) {
            /** @var list<array<string, mixed>> $rows */
            $rows = $ledger[$key];

            foreach ($rows as $row) {
                $holds[] = [
                    'reason' => $reason,
                    'subject' => (string) ($row['key'] ?? 'unknown'),
                    'detail' => (string) ($row['said']['detail'] ?? $row['label'] ?? 'This check did not produce a result.'),
                    'detail_ar' => (string) ($row['said']['detail_ar'] ?? $row['label_ar'] ?? 'لم يُنتج هذا الفحص نتيجة.'),
                ];
            }
        }

        return $holds;
    }

    /**
     * The approval chain, and whether it still stands.
     *
     * Read through `ApprovalGate`'s own table rather than through a second one: §2 forbids a
     * legal-only workflow engine, and `Approval` carries the digest, the decider, the instant and
     * the invalidation that R12.11 and R12.12 ask for. What this adds is the comparison R12.13
     * needs — the state the approval was taken on against the state the period is in now.
     *
     * @return array<string, mixed>
     */
    private function approvalFor(ClosingPeriod $period, string $fingerprint): array
    {
        /** @var list<Approval> $rows */
        $rows = Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->orderByDesc('id')
            ->get()
            ->all();

        $chain = [];
        $standing = null;

        foreach ($rows as $row) {
            /*
             * `subject_version` and not `payload_digest`, and the difference is a bug this shipped
             * with for an afternoon. `payload_digest` is `ApprovalGate`'s: the digest of the payload
             * the *decider was shown*, which carries the readiness state and the counts and is what
             * the gate compares when somebody decides. The question here is a different one — is
             * this approval about the state the period is in *now* — and the answer to that is the
             * state fingerprint the stage was raised against, which the request stores in
             * `subject_version`. Comparing the payload digest instead made every approval read as
             * invalidated the moment it was granted, because no payload ever hashes to its own
             * fingerprint.
             */
            $matches = hash_equals((string) $row->subject_version, $fingerprint);

            $entry = [
                'id' => (int) $row->id,
                'operation' => (string) $row->operation,
                'status' => (string) $row->status,
                'decided_at' => $row->decided_at?->toIso8601String(),
                'qualification' => $row->decider_qualification ?? null,
                // The comparison R12.13 turns on. An approved row whose digest no longer matches the
                // period is kept and marked, never deleted — §12 is explicit about that.
                'binds_current_state' => $matches,
            ];

            $chain[] = $entry;

            if ($standing === null && $row->isApproved() && $matches) {
                $standing = $entry;
            }
        }

        $hadOne = array_filter($chain, static fn (array $e): bool => $e['status'] === Approval::APPROVED);

        return [
            'standing' => $standing,
            'invalidated' => $standing === null && $hadOne !== [],
            'chain' => $chain,
        ];
    }

    /**
     * The state, which is a function of the holding list first and the approval chain second.
     *
     * Order matters and is the requirement: a blocking item outstanding holds the state at
     * {@see self::BLOCKED} *even where an approval is on the row*. An approval that outlived the
     * thing it approved is the failure §12's reopening rule exists to prevent, and letting the
     * approval win here would be that failure with extra steps.
     *
     * @param  list<array<string, mixed>>  $holding
     * @param  array<string, mixed>  $approval
     */
    private function state(array $holding, array $approval): string
    {
        if ($holding !== []) {
            return $approval['invalidated'] === true ? self::APPROVAL_INVALIDATED : self::BLOCKED;
        }

        if ($approval['standing'] !== null) {
            return $approval['standing']['operation'] === ClosingApproval::APPROVE
                ? self::APPROVAL_RECORDED
                : self::REVIEW_RECORDED;
        }

        return $approval['invalidated'] === true ? self::APPROVAL_INVALIDATED : self::READY_FOR_REVIEW;
    }

    /**
     * The digest of the state an approval is taken on — R12.13, R12.14.
     *
     * What it covers: the period's identity and exact bounds, the fiscal anchor those bounds were
     * resolved from, every checklist completion with who recorded it, every register entry with its
     * status, and the ledger-check outcome. An approval binds to this, so reopening the period,
     * un-completing an item, raising a new blocking entry, or a sync that moves a figure the ledger
     * checks read all change the digest and the approval stops standing.
     *
     * What it does **not** cover, said plainly because the Lead Architect merges on this: the
     * closing figures themselves. Reading a balance or a tax position would mean importing
     * `Analytics` or `Intelligence`, which `ARCHITECTURE.md` §2 does not give this module. The
     * figures reach the digest *through* the ledger-check outcome once a {@see LedgerReview} adapter
     * is bound, because a check's result changes when its inputs do — and until one is bound the
     * outcome says "not checked", which holds the close at {@see self::BLOCKED} anyway. So the
     * digest is never claiming to have seen figures it has not.
     *
     * `ApprovalDigest` rather than a local `hash()`: one canonicalisation, recursively key-sorted,
     * floats refused outright. Two spellings of "the digest of this payload" is how an approval comes
     * to be invalidated by the order somebody built an array in.
     *
     * @param  array<string, mixed>  $checklist
     * @param  list<array<string, mixed>>  $blockers
     * @param  array<string, mixed>  $ledger
     */
    public function fingerprint(ClosingPeriod $period, array $checklist, array $blockers, array $ledger): string
    {
        return ApprovalDigest::of([
            'closing_period_id' => (int) $period->id,
            'company_id' => (int) $period->company_id,
            'scope' => (string) $period->scope,
            'period_start' => $period->period_start?->toDateString(),
            'period_end' => $period->period_end?->toDateString(),
            'fiscal_year_start_month' => $period->fiscal_year_start_month,
            'fiscal_year_start_day' => $period->fiscal_year_start_day,
            /*
             * `status` is deliberately NOT in here, and the reason is a bug this nearly shipped
             * with. The lifecycle column is workflow metadata, not a figure — and if it were part
             * of the digest then the very act of marking a period approved would change the digest
             * and invalidate the approval that authorised the move. Every approval would be stale
             * the instant it was acted on.
             *
             * `reopened_at` is in here, because that one is not metadata: it is the record that the
             * ground moved under a sign-off, and §12 requires exactly that to invalidate it. It also
             * stops a reopened-then-re-reviewed period landing back on a digest an earlier approval
             * already holds.
             */
            'reopened_at' => $period->reopened_at?->toIso8601String(),
            'checklist' => array_map(
                static fn (array $i): array => [
                    'key' => $i['key'],
                    'complete' => $i['complete'],
                    'completed_at' => $i['completed_at'],
                    'completed_by' => $i['completed_by'],
                ],
                $checklist['items'],
            ),
            'missing_data' => array_map(
                static fn (array $b): array => [
                    'id' => $b['id'],
                    'status' => $b['status'],
                    'blocking' => $b['blocking'],
                ],
                $blockers,
            ),
            'reconciliation' => [
                'clean' => $ledger['clean'],
                'checks_run' => $ledger['checks_run'],
                'findings' => count($ledger['findings']),
                'not_checked' => count($ledger['not_checked']),
                'withheld' => count($ledger['withheld']),
            ],
        ]);
    }

    /**
     * The denominator, the coverage and the unknown count — and the explicit refusal of a score.
     *
     * Deliberately the same shape `QualityCenter::howThisWasMeasured()` publishes, so that the two
     * pages read identically to somebody comparing them, and `why_no_score` says the same thing in
     * both places.
     *
     * @param  list<array<string, mixed>>  $holding
     * @param  array<string, mixed>  $checklist
     * @param  list<array<string, mixed>>  $blockers
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>
     */
    private function howMeasured(array $holding, array $checklist, array $blockers, array $ledger): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = $checklist['items'];

        $blockingItems = array_filter($items, static fn (array $i): bool => $i['blocking'] === true);

        return [
            'blocking_checklist_items' => count($blockingItems),
            'blocking_checklist_items_complete' => count(array_filter(
                $blockingItems,
                static fn (array $i): bool => $i['complete'] === true,
            )),
            'missing_data_entries_open' => count(array_filter(
                $blockers,
                static fn (array $b): bool => $b['status'] === ClosingBlocker::OPEN,
            )),
            'reconciliation_checks_run' => (int) $ledger['checks_run'],
            'reasons_holding_the_close' => count($holding),
            'score' => null,
            'why_no_score' => 'No readiness score is published. A single number would average the part '
                .'that is done with the part that would stop a filing, and the second is the one that '
                .'matters. Each reason holding the close is named instead.',
            'why_no_score_ar' => 'لا تُنشر درجة جاهزية. فالرقم الواحد يخلط ما أُنجز بما قد يمنع التقديم، '
                .'والثاني هو المهم. وتُسمَّى بدلاً من ذلك كل أسباب تعليق الإقفال.',
        ];
    }
}
