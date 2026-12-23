<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\ClosingChecklistItem;
use App\Models\ClosingDocument;
use App\Models\ClosingException;
use App\Models\ClosingExplanation;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalAdviceRequest;
use App\Models\User;
use Illuminate\Support\Collection;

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
 * {@see LedgerReview} says of every check whether it ran and what it found, and this class treats
 * `checks_run === 0` as its own blocking reason rather than as an empty findings list. §35: "unknown
 * is not compliant, missing is not zero, and incomplete evidence is not confirmed compliance."
 *
 * ## One state for everybody, shown to each reader as far as they may see
 *
 * {@see self::for()} is the whole answer: the state, what holds it and the digest an approval binds
 * to are worked out from everything, so they are the same whoever asks. It is for this module's own
 * use. {@see self::readFor()} is the only form that leaves the server, and takes out what the reader
 * may not see without changing the state it reports.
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
     * The whole readiness of one period, the same whoever is asking.
     *
     * Not for a response: it holds every total the checks read. {@see self::readFor()} is.
     *
     * @return array<string, mixed>
     */
    public function for(ClosingPeriod $period): array
    {
        $checklist = $this->checklist($period);
        $blockers = $this->blockers($period);
        $unanswered = AdviceAwaited::holds(AdviceAwaited::tiedTo([$period]));
        $ledger = $this->explained($period, $this->ledger->for($period));

        $holding = self::identified([
            ...$this->calendarHolds($period),
            ...$this->checklistHolds($checklist),
            ...$this->blockerHolds($blockers),
            ...$unanswered,
        ], $ledger);
        $noticed = self::identified($this->ledgerHolds($ledger), $ledger);

        $exceptions = ClosingExceptions::onRecord($period);
        $everything = [...$holding, ...$noticed];
        // Accepted as it is. It is still missing, it is said so on its own, and it holds nothing.
        $accepted = self::lifted($everything, $exceptions);

        $fingerprint = $this->fingerprint($period, $ledger);
        $approval = $this->approvalFor($period, $fingerprint);
        $signed = $this->isSignedOff($approval);

        /*
         * What the checks report about a period already signed off on these same figures is news, not
         * a hold. A customer paying a November invoice in January can leave a November line looking
         * inconsistent without moving a single November figure, and that does not undo November. It
         * is listed on its own so nobody reads the approval as covering it.
         */
        if (! $signed) {
            $holding = $everything;
        }

        $holding = self::without($holding, $accepted);
        $open = self::without($noticed, $accepted);
        $since = [...$open, ...self::ranOut($everything, $noticed, $exceptions)];

        return [
            'state' => $signed ? self::APPROVAL_RECORDED : $this->state($holding, $approval),
            // Named, every one of them, in both languages. R12.16: "the blocking reason is named".
            'holding_the_close' => $signed ? [] : $holding,
            'accepted_as_missing' => $accepted,
            'noticed_since_approval' => $signed ? $since : [],
            'checklist' => self::heldByChecks($checklist, $signed ? [] : $open),
            'missing_data' => $blockers,
            'reconciliation' => $ledger,
            'exceptions' => ClosingExceptions::described($period, array_column($everything, 'digest')),
            'approval' => $approval,
            'source_fingerprint' => $fingerprint,
            'how_this_was_measured' => $this->howMeasured($signed ? [] : $holding, $checklist, $blockers, $ledger, count($unanswered))
                + ['accepted_as_missing' => count($accepted)],
            'disclaimer' => self::disclaimer(),
        ];
    }

    /**
     * Whether a check of the books speaks against this step, and nobody has answered for what it found.
     */
    public function isHeld(ClosingPeriod $period, string $itemKey): bool
    {
        $items = array_column($this->for($period)['checklist']['items'], null, 'key');

        return ($items[$itemKey]['held_by'] ?? null) !== null;
    }

    /**
     * The checklist, each step with the finding that stands against it.
     *
     * A step that was recorded before the check found anything stays recorded: somebody did it on that
     * day. What was found since is said beside it.
     *
     * @param  array<string, mixed>  $checklist
     * @param  list<array<string, mixed>>  $open  what the ledger checks hold against the period, neither explained nor accepted
     * @return array<string, mixed>
     */
    private static function heldByChecks(array $checklist, array $open): array
    {
        $found = array_column(array_filter($open, static fn (array $hold): bool => $hold['reason'] === 'reconciliation_finding'), null, 'subject');

        return array_replace($checklist, ['items' => array_map(static function (array $item) use ($found): array {
            $hold = $item['check'] === null ? null : ($found[$item['check']] ?? null);

            return array_replace($item, ['held_by' => $hold === null ? null : [
                'check' => (string) $hold['subject'],
                'detail' => $hold['detail'],
                'detail_ar' => $hold['detail_ar'],
            ]]);
        }, $checklist['items'])]);
    }

    /**
     * Each hold with the digest that identifies it, and whether it is one that may be accepted.
     *
     * A finding is identified by what was found and not only by the check that found it, so that
     * accepting three entries accepts those three.
     *
     * @param  list<array<string, mixed>>  $holds
     * @param  array<string, mixed>  $ledger
     * @return list<array<string, mixed>>
     */
    private static function identified(array $holds, array $ledger): array
    {
        $found = array_column($ledger['findings'], 'finding_digest', 'key');

        return array_map(static fn (array $hold): array => [
            ...$hold,
            'digest' => ApprovalDigest::of([
                'reason' => (string) $hold['reason'],
                'subject' => (string) $hold['subject'],
                'finding' => $hold['reason'] === 'reconciliation_finding' ? ($found[$hold['subject']] ?? null) : null,
            ]),
            'may_be_accepted' => ! in_array($hold['reason'], ClosingExceptions::NEVER, true),
        ], $holds);
    }

    /**
     * The holds two approvers accepted as they are, each with the exception that says so.
     *
     * @param  list<array<string, mixed>>  $holds
     * @param  Collection<int, ClosingException>  $exceptions
     * @return list<array<string, mixed>>
     */
    private static function lifted(array $holds, Collection $exceptions): array
    {
        $lifted = [];

        foreach ($holds as $hold) {
            $by = $exceptions->first(static fn (ClosingException $one): bool => $one->lifts((string) $hold['digest']));

            if ($by !== null) {
                $lifted[] = [...$hold, 'exception_id' => (int) $by->id, 'until' => $by->until->toDateString()];
            }
        }

        return $lifted;
    }

    /**
     * @param  list<array<string, mixed>>  $holds
     * @param  list<array<string, mixed>>  $accepted
     * @return list<array<string, mixed>>
     */
    private static function without(array $holds, array $accepted): array
    {
        $gone = array_column($accepted, 'digest');

        return array_values(array_filter($holds, static fn (array $hold): bool => ! in_array($hold['digest'], $gone, true)));
    }

    /**
     * What was accepted until a day that has passed and is still not there. Of what the ledger checks
     * found nothing is added, because that is noticed already.
     *
     * @param  list<array<string, mixed>>  $holds
     * @param  list<array<string, mixed>>  $noticed
     * @param  Collection<int, ClosingException>  $exceptions
     * @return list<array<string, mixed>>
     */
    private static function ranOut(array $holds, array $noticed, Collection $exceptions): array
    {
        $late = $exceptions->filter(static fn (ClosingException $one): bool => $one->state() === ClosingException::RAN_OUT)->keyBy('hold_digest');

        return array_map(static function (array $hold) use ($late): array {
            /** @var ClosingException $exception */
            $exception = $late[$hold['digest']];
            $until = $exception->until->toDateString();

            return [
                ...$hold,
                'reason' => 'exception_ran_out',
                'detail' => 'It was accepted without this until '.PeriodName::day($until, 'en').', and it is still missing. '.$hold['detail'],
                'detail_ar' => 'قُبل النقص حتى '.PeriodName::day($until, 'ar').' وما زال قائماً. '.$hold['detail_ar'],
            ];
        }, array_values(array_filter(self::without($holds, $noticed), static fn (array $hold): bool => $late->has($hold['digest']))));
    }

    /**
     * The same readiness as far as one reader may see it.
     *
     * Every ledger check costs the financial permission, and one that reads what costs more costs that
     * as well. A reader without it is told that the checks exist, that something in them is holding the
     * close if it is, and what they would need to read it. The state itself is not changed: a close that
     * is held is held for everybody.
     *
     * @return array<string, mixed>
     */
    public function readFor(ClosingPeriod $period, User $reader): array
    {
        $readiness = $this->for($period);
        $ledger = $readiness['reconciliation'];

        // The totals behind the digest, account by account. Never in a response.
        unset($ledger['figures']);

        $readiness['reconciliation'] = $reader->hasPermission(Permissions::FINANCE_VIEW)
            ? self::ledgerShownTo($reader, $ledger, $period->company)
            : [
                'clean' => null,
                'checks_run' => null,
                'findings' => [],
                'not_checked' => [],
                'withheld' => array_map(self::named(...), [...$ledger['findings'], ...$ledger['not_checked'], ...$ledger['withheld']]),
                'gaps' => $ledger['gaps'] ?? [],
                'read_at' => $ledger['read_at'] ?? null,
                'reason' => 'What these checks found is shown to people who may see the company\'s financial figures.',
                'reason_ar' => 'تظهر نتائج هذه الفحوص لمن يملك صلاحية الاطلاع على الأرقام المالية للشركة.',
            ];

        foreach (['holding_the_close', 'noticed_since_approval', 'accepted_as_missing'] as $list) {
            $readiness[$list] = self::withoutWhatIsWithheld($readiness[$list], $reader);
        }

        $readiness['exceptions'] = array_map(static fn (array $one): array => ClosingExceptions::shownTo($reader, $one), $readiness['exceptions']);
        $readiness['checklist']['items'] = array_map(static fn (array $item): array => self::stepShownTo($reader, $item), $readiness['checklist']['items']);
        $signed = $readiness['state'] === self::APPROVAL_RECORDED;
        $readiness['missing_data'] = InformationAsked::shownTo($reader, $period, $readiness['missing_data'], $signed);
        $readiness += AdviceAwaited::shownTo($reader, $period, $signed);
        $readiness['how_this_was_measured']['reasons_holding_the_close'] = count($readiness['holding_the_close']);

        if (! $reader->hasPermission(Permissions::FINANCE_VIEW)) {
            $readiness['how_this_was_measured']['reconciliation_checks_run'] = null;
            $readiness['how_this_was_measured']['findings_explained'] = null;
        }

        return $readiness;
    }

    /**
     * What the checks found, less what this reader may not see the figures of: that is named and no more.
     *
     * Why a check could not be made is no figure, and is said to everybody who may read the ledger.
     *
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>
     */
    private static function ledgerShownTo(User $reader, array $ledger, ?Company $books): array
    {
        $shown = [];
        $shut = [];

        foreach ($ledger['findings'] as $finding) {
            if (ChecklistRegistry::mayReadCheck($reader, (string) ($finding['key'] ?? ''))) {
                $shown[] = self::toPrint($finding, $books);
            } else {
                $shut[] = self::named($finding);
            }
        }

        return array_replace($ledger, [
            // Whether all of it was clean is not for somebody who may not be told what one of them found.
            'clean' => $shut === [] ? $ledger['clean'] : null,
            'findings' => $shown,
            'withheld' => [...$ledger['withheld'], ...$shut],
        ]);
    }

    /**
     * @param  array<string, mixed>  $check
     * @return array{key: mixed, label: mixed, label_ar: mixed}
     */
    private static function named(array $check): array
    {
        return ['key' => $check['key'] ?? null, 'label' => $check['label'] ?? null, 'label_ar' => $check['label_ar'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function stepShownTo(User $reader, array $item): array
    {
        return $item['held_by'] === null || ChecklistRegistry::mayReadCheck($reader, (string) $item['held_by']['check'])
            ? $item
            : array_replace($item, ['held_by' => [
                'check' => null,
                'detail' => 'A check of the books found something about this. Reading it needs permission to see the figures it is about.',
                'detail_ar' => 'وجد فحص الدفاتر أمراً يخص هذه الخطوة، والاطلاع عليه يحتاج صلاحية رؤية الأرقام التي يتعلق بها.',
            ]]);
    }

    /**
     * A finding with the number of decimals its currency is written in, on it, on each record behind
     * it and on each value of a record. Added for a screen and after the digest, which is of what was
     * found.
     *
     * @param  array<string, mixed>  $finding
     * @return array<string, mixed>
     */
    public static function toPrint(array $finding, ?Company $books): array
    {
        $scaled = static fn (array $row): array => [
            ...$row,
            'decimals' => ($row['currency'] ?? '') === '' ? null : CurrencyPrecision::for((string) $row['currency'], $books),
        ];

        return $scaled([...$finding, 'evidence' => array_map(
            static fn (array $row): array => $scaled([...$row, 'values' => array_map($scaled, $row['values'] ?? [])]),
            $finding['evidence'] ?? [],
        )]);
    }

    /**
     * The digest that identifies one finding: which check, and what it found.
     *
     * Not how many records it looked at. A correct entry posted later raises that number and leaves
     * the finding exactly as it was.
     *
     * @param  array<string, mixed>  $finding
     */
    public static function findingDigest(array $finding): string
    {
        return ApprovalDigest::of([
            'check' => (string) ($finding['key'] ?? ''),
            'status' => (string) ($finding['status'] ?? ''),
            'affected' => $finding['affected'] ?? null,
            'amount' => $finding['amount'] ?? null,
            'currency' => $finding['currency'] ?? null,
            'evidence' => $finding['evidence'] ?? [],
        ]);
    }

    /**
     * The same findings, each with the explanation somebody gave for it.
     *
     * An explained finding is still a finding: it keeps its status and its evidence and is never
     * reported as clean. It stops holding the close, and only while it is the finding that was
     * explained. One that has changed since carries the earlier words beside it, unanswered.
     *
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>
     */
    private function explained(ClosingPeriod $period, array $ledger): array
    {
        $given = ClosingExplanation::query()
            ->where('closing_period_id', '=', $period->id)
            ->with('explainer')
            ->orderByDesc('explained_at')
            ->orderByDesc('id')
            ->get();

        $said = static fn (?ClosingExplanation $row): ?array => $row === null ? null : [
            'id' => (int) $row->id,
            'explanation' => (string) $row->explanation,
            'explained_by' => $row->explainer?->name,
            'explained_at' => $row->explained_at?->toIso8601String(),
        ];

        $ledger['findings'] = array_map(static function (array $finding) use ($given, $said): array {
            if (($finding['status'] ?? null) === LedgerReview::CLEAN) {
                return [...$finding, 'finding_digest' => null, 'explanation' => null, 'explained_before' => null];
            }

            $digest = self::findingDigest($finding);
            $forCheck = $given->where('check_key', (string) ($finding['key'] ?? ''));
            $match = $forCheck->firstWhere('finding_digest', $digest);

            return [
                ...$finding,
                'finding_digest' => $digest,
                'explanation' => $said($match),
                'explained_before' => $match === null ? $said($forCheck->first()) : null,
            ];
        }, $ledger['findings']);

        return $ledger;
    }

    /**
     * Every hold that came from a check this reader may not read, folded into one that says only that.
     *
     * @param  list<array<string, mixed>>  $holds
     * @return list<array<string, mixed>>
     */
    private static function withoutWhatIsWithheld(array $holds, User $reader): array
    {
        $rest = array_values(array_filter(
            $holds,
            static fn (array $hold): bool => ClosingExceptions::mayRead((string) $hold['reason'], (string) $hold['subject'], $reader),
        ));

        if (count($rest) === count($holds)) {
            return $rest;
        }

        return [...$rest, [
            'reason' => 'reconciliation_withheld',
            'subject' => 'ledger',
            'detail' => 'The ledger checks have something to say about this period. Reading it needs permission to see the figures it is about.',
            'detail_ar' => 'لدى فحوص دفتر الأستاذ ما تقوله عن هذه الفترة، والاطلاع عليه يحتاج صلاحية رؤية الأرقام التي يتعلق بها.',
            // Nobody accepts what they may not read.
            'digest' => null,
            'may_be_accepted' => false,
        ]];
    }

    /**
     * The checklist as a reader sees it: every declared item, with its completion or without one.
     *
     * The outstanding set is the registry minus the stored completions, so it cannot drift from what
     * is stored — there is nowhere for an outstanding item to be recorded wrongly.
     *
     * No check is run for it, so `held_by` is null here and is written by {@see self::for()}.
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
                ...$definition->toArray($period->book()->isOwn()),
                'complete' => $row !== null,
                'completed_by' => $row?->completer?->name,
                'completed_at' => $row?->completed_at?->toIso8601String(),
                'evidence_reference' => $row?->evidence_reference,
                'note' => $row?->note,
                'held_by' => null,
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
                'completed_by' => $row->completer?->name,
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
     * Who was asked is one of two: `requested_from`, a bank or anybody else outside, in the words
     * somebody wrote, or `asked_of`, the colleague who has it on their list now.
     *
     * @return list<array<string, mixed>>
     */
    public function blockers(ClosingPeriod $period): array
    {
        $entries = ClosingBlocker::query()
            ->where('closing_period_id', '=', $period->id)
            ->with(['raiser', 'answerer'])
            ->orderBy('id')
            ->get();
        $work = InformationAsked::workOf($entries->modelKeys());

        return $entries
            ->map(static fn (ClosingBlocker $row): array => [
                'id' => (int) $row->id,
                'subject' => (string) $row->subject,
                'subject_ar' => (string) $row->subject_ar,
                'affects' => (string) $row->affects,
                'affects_ar' => (string) $row->affects_ar,
                'requested_from' => $row->requested_from,
                'asked_of' => $work->get($row->id)?->assignee?->name,
                'due_on' => $row->due_on?->toDateString(),
                'status' => (string) $row->status,
                'blocking' => (bool) $row->blocking,
                'raised_by' => $row->raiser?->name,
                'raised_at' => $row->raised_at?->toIso8601String(),
                'answered_by' => $row->answerer?->name,
                'answered_at' => $row->answered_at?->toIso8601String(),
                'answer' => $row->answer,
            ])
            ->all();
    }

    /**
     * How much of what a person has to do is still open in each period: steps nobody has recorded as
     * done, and information that was asked for, here or by an adviser from outside, and has not come.
     * Only what holds the close, and without running the checks on the ledger, so a list of periods can
     * say it.
     *
     * @param  iterable<ClosingPeriod>  $periods
     * @return array<int, array{steps: int, missing: int}> by period
     */
    public function openWork(iterable $periods): array
    {
        $periods = collect($periods);
        $ids = $periods->pluck('id')->all();

        $done = ClosingChecklistItem::query()
            ->whereIn('closing_period_id', $ids)
            ->get(['closing_period_id', 'item_key'])
            ->groupBy('closing_period_id');
        $missing = ClosingBlocker::query()
            ->whereIn('closing_period_id', $ids)
            ->where('status', '=', ClosingBlocker::OPEN)
            ->where('blocking', '=', true)
            ->get(['closing_period_id'])
            ->countBy('closing_period_id');
        $unanswered = AdviceAwaited::tiedTo($periods)->where('state', LegalAdviceRequest::OPEN)->countBy('closing_period_id');

        return $periods->mapWithKeys(static fn (ClosingPeriod $period): array => [(int) $period->id => [
            'steps' => count(array_filter(
                array_diff_key(ChecklistRegistry::forScope((string) $period->scope), ($done->get($period->id) ?? collect())->keyBy('item_key')->all()),
                static fn (ChecklistItem $item): bool => $item->blocking,
            )),
            'missing' => (int) ($missing[$period->id] ?? 0) + (int) ($unanswered[$period->id] ?? 0),
        ]])->all();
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
     * A period that has not ended yet.
     *
     * Not a formality: every figure in it is still moving, and a signature on a month with days to
     * run is a signature on something else by the time anybody reads it.
     *
     * @return list<array<string, mixed>>
     */
    private function calendarHolds(ClosingPeriod $period): array
    {
        $end = $period->period_end?->toDateString();

        if ($end !== null && $end < BusinessTime::today()->toDateString()) {
            return [];
        }

        return [[
            'reason' => 'period_not_over',
            'subject' => 'calendar',
            'detail' => 'This period runs to the end of '.PeriodName::day($period->period_end->toDateString(), 'en').', so it cannot be signed off yet.',
            'detail_ar' => 'تمتد هذه الفترة حتى نهاية يوم '.PeriodName::day($period->period_end->toDateString(), 'ar').'، فلا يمكن اعتمادها بعد.',
        ]];
    }

    /**
     * What the ledger is holding back: where the books fall short, checks that did not run, and
     * checks that found something.
     *
     * A check that ran and found nothing is in `findings` too, and holds nothing. Neither does one
     * whose finding has been explained. A row that does not say it is clean is a finding.
     *
     * A check a close is asked against only where the business keeps what it needs holds nothing when it
     * could not be made. That it was not made is said on the page.
     *
     * @param  array<string, mixed>  $ledger
     * @return list<array<string, mixed>>
     */
    private function ledgerHolds(array $ledger): array
    {
        $holds = [];

        /** @var list<array{key: string, reason: string, reason_ar: string}> $gaps */
        $gaps = $ledger['gaps'] ?? [];

        foreach ($gaps as $gap) {
            $hold = [
                'reason' => $gap['key'],
                'subject' => 'ledger',
                'detail' => $gap['reason'],
                'detail_ar' => $gap['reason_ar'],
            ];

            // Books nobody has read explain every check that could not run, so they are said once.
            if ($gap['key'] === LedgerReview::NEVER_READ) {
                return [$hold];
            }

            $holds[] = $hold;
        }

        /** @var list<array<string, mixed>> $notChecked */
        $notChecked = array_values(array_filter($ledger['not_checked'], static fn (array $row): bool => ($row['required'] ?? true) === true));
        $empty = array_filter($notChecked, static fn (array $row): bool => ($row['nothing_to_check'] ?? false) === true);

        // A company that did nothing all month was looked at, and there was nothing to find.
        if ((int) $ledger['checks_run'] === 0 && $empty === []) {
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
            if (($finding['status'] ?? null) === LedgerReview::CLEAN || ($finding['explanation'] ?? null) !== null) {
                continue;
            }

            $label = (string) ($finding['label'] ?? 'A reconciliation check');
            $labelAr = (string) ($finding['label_ar'] ?? 'فحص تسوية');
            $counted = isset($finding['affected'], $finding['examined']);

            $holds[] = [
                'reason' => 'reconciliation_finding',
                'subject' => (string) ($finding['key'] ?? 'unknown'),
                'detail' => $counted
                    ? $label.': '.$finding['affected'].' of '.$finding['examined'].' records need a look.'
                    : $label.' found something that needs a look.',
                'detail_ar' => $counted
                    ? $labelAr.': '.$finding['affected'].' من أصل '.$finding['examined'].' سجل تحتاج إلى مراجعة.'
                    : $labelAr.': وجد الفحص ما يحتاج إلى مراجعة.',
            ];
        }

        foreach ($notChecked as $row) {
            // It looked, and the period holds nothing of the kind it examines. Nothing is missing.
            if (($row['nothing_to_check'] ?? false) === true) {
                continue;
            }

            $holds[] = [
                'reason' => 'reconciliation_not_checked',
                'subject' => (string) ($row['key'] ?? 'unknown'),
                'detail' => (string) ($row['reason'] ?? $row['label'] ?? 'This check did not produce a result.'),
                'detail_ar' => (string) ($row['reason_ar'] ?? $row['label_ar'] ?? 'لم يُنتج هذا الفحص نتيجة.'),
            ];
        }

        /*
         * A check the review itself could not show anybody. Held in its own right, because the
         * alternative is a close that reads as reconciled for want of the one check that failed.
         */
        /** @var list<array<string, mixed>> $withheld */
        $withheld = $ledger['withheld'];

        foreach ($withheld as $row) {
            $holds[] = [
                'reason' => 'reconciliation_withheld',
                'subject' => (string) ($row['key'] ?? 'unknown'),
                'detail' => (string) ($row['label'] ?? 'One check').' was not shown to this review.',
                'detail_ar' => (string) ($row['label_ar'] ?? 'أحد الفحوص').' لم يُعرض على هذه المراجعة.',
            ];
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
        $rows = Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->with(['requester', 'decider', 'takenBack.actor'])
            ->orderByDesc('id')
            ->get();
        // An approval that was undone does not come back by itself because the figures did.
        $undone = $period->versions()->whereNotNull('ended_at')->pluck('approval_id')->map(intval(...))->all();
        // The second name beside each approval that takes two: the newest one asked for.
        $beside = $rows->where('operation', ClosingApproval::COUNTERSIGN)
            ->unique(static fn (Approval $second): int => (int) ($second->payload['signs'] ?? 0))
            ->keyBy(static fn (Approval $second): int => (int) ($second->payload['signs'] ?? 0));

        $chain = [];
        $standing = null;
        $wasGiven = false;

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
            $entry = [...self::signature($row), 'binds_current_state' => $matches];
            $chain[] = $entry;

            // What a period rests on is a review or an approval, by everybody it takes. A year with
            // one of its two names is a year that was reviewed.
            $second = $beside[(int) $row->id] ?? null;

            if (! ClosingApproval::isAStage((string) $row->operation) || ! ClosingApproval::isWhole($row, $second)) {
                continue;
            }

            $wasGiven = true;

            if ($standing === null && $matches && ! in_array((int) $row->id, $undone, true)) {
                $standing = [...$entry, 'second' => $second === null ? null : self::signature($second)];
            }
        }

        return [
            'standing' => $standing,
            'invalidated' => $standing === null && $wasGiven,
            'chain' => $chain,
            'reviewer' => $period->reviewer === null ? null : [
                'id' => (int) $period->reviewer->id,
                'name' => $period->reviewer->name,
                'assigned_by' => $period->reviewerAssigner?->name,
                'assigned_at' => $period->reviewer_assigned_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * One request about the period and its answer, as the record of a close shows it.
     *
     * @return array<string, mixed>
     */
    private static function signature(Approval $row): array
    {
        $about = ClosingApproval::subjectOf($row);
        [$label, $labelAr] = ClosingApproval::named($about, $row->operation === ClosingApproval::COUNTERSIGN);

        return [
            'id' => (int) $row->id,
            'operation' => (string) $row->operation,
            'label' => $label,
            'label_ar' => $labelAr,
            // Of a second signature: what the first was given to, and which it stands beside.
            'about' => $about,
            'beside' => isset($row->payload['signs']) ? (int) $row->payload['signs'] : null,
            'approvers' => ClosingApproval::approversOf($row),
            'status' => (string) $row->status,
            'requested_by' => $row->requester?->name,
            'requested_at' => $row->requested_at?->toIso8601String(),
            'decided_by' => $row->decider?->name,
            'decided_at' => $row->decided_at?->toIso8601String(),
            'qualification' => $row->decider_qualification ?? null,
            'note' => $row->decision_note,
            // Given, and then no longer stood behind. It stays in the record as it was given.
            'taken_back' => $row->takenBack === null ? null : [
                'by' => $row->takenBack->actor?->name,
                'at' => $row->takenBack->occurred_at?->toIso8601String(),
                'why' => $row->takenBack->note,
            ],
            // What was shown to whoever decided, and which stored figures it was drawn from.
            'payload_digest' => (string) $row->payload_digest,
            'figures_digest' => $row->payload['figures_digest'] ?? null,
        ];
    }

    /**
     * Whether the final approval stands against this exact state.
     *
     * @param  array<string, mixed>  $approval
     */
    private function isSignedOff(array $approval): bool
    {
        return ($approval['standing']['operation'] ?? null) === ClosingApproval::APPROVE;
    }

    /**
     * The state of a period that is not signed off: what holds it first, the review second.
     *
     * An outstanding item keeps the state at {@see self::BLOCKED} whatever has been reviewed. A
     * sign-off that no longer matches is {@see self::APPROVAL_INVALIDATED}, because a reader is owed
     * the difference between "nobody has approved this" and "this was approved and something moved".
     *
     * @param  list<array<string, mixed>>  $holding
     * @param  array<string, mixed>  $approval
     */
    private function state(array $holding, array $approval): string
    {
        return match (true) {
            $approval['invalidated'] === true => self::APPROVAL_INVALIDATED,
            $holding !== [] => self::BLOCKED,
            $approval['standing'] !== null => self::REVIEW_RECORDED,
            default => self::READY_FOR_REVIEW,
        };
    }

    /**
     * The digest of the state an approval is taken on — R12.13, R12.14.
     *
     * It covers the period's identity and bounds, the fiscal anchor they were resolved from, every
     * checklist completion with who recorded it, every register entry with its status, every
     * explanation given, everything accepted as missing, and every total the ledger checks read. So
     * reopening, un-completing, a new entry in the register, an exception that is taken back and an
     * invoice posted into the month each change it, and the approval stops standing.
     *
     * Of what an adviser from outside asked for it covers which questions there were, and not how each
     * of them stands. That is between the business and its adviser, who may have done with an answer
     * long after the period was signed.
     *
     * It does not cover how the checks came out. A finding can appear on figures nobody has touched,
     * and `noticed_since_approval` is where that is said.
     *
     * Everything in it is read from the rows and not from what was prepared for display: a person
     * who changes the name they sign in with has not un-reviewed anything, and an installation that
     * later asks for one more step has not reopened last year.
     *
     * `ApprovalDigest` rather than a local `hash()`: one canonicalisation, recursively key-sorted,
     * floats refused outright.
     *
     * @param  array<string, mixed>  $ledger
     */
    public function fingerprint(ClosingPeriod $period, array $ledger): string
    {
        $accepted = ClosingExceptions::onRecord($period)->pluck('id')->map(intval(...))->sort()->values()->all();
        $asked = AdviceAwaited::tiedTo([$period])->pluck('id')->map(intval(...))->all();
        // By which files they are and the step they stand under, and never by what they hold: one that a
        // scan sets aside later takes nothing from a period that was signed.
        $papers = ClosingDocument::query()
            ->where('closing_period_id', '=', $period->id)
            ->orderBy('id')
            ->get(['id', 'item_key'])
            ->map(static fn (ClosingDocument $row): array => ['id' => (int) $row->id, 'step' => $row->item_key])
            ->all();

        return ApprovalDigest::of([
            'closing_period_id' => (int) $period->id,
            ...$period->book()->named(),
            'scope' => (string) $period->scope,
            'period_start' => $period->period_start?->toDateString(),
            'period_end' => $period->period_end?->toDateString(),
            'fiscal_year_start_month' => $period->fiscal_year_start_month,
            'fiscal_year_start_day' => $period->fiscal_year_start_day,
            /*
             * `status` is deliberately NOT in here: marking a period approved would change the
             * digest and invalidate the approval that authorised it. `reopened_at` is, because that
             * one records that the ground moved under a sign-off, and it stops a reopened and
             * re-reviewed period landing back on a digest an earlier approval already holds.
             */
            'reopened_at' => $period->reopened_at?->toIso8601String(),
            'checklist' => ClosingChecklistItem::query()
                ->where('closing_period_id', '=', $period->id)
                ->orderBy('item_key')
                ->get()
                ->map(static fn (ClosingChecklistItem $row): array => [
                    'key' => (string) $row->item_key,
                    'completed_at' => $row->completed_at?->toIso8601String(),
                    'completed_by' => $row->completed_by === null ? null : (int) $row->completed_by,
                ])
                ->all(),
            'missing_data' => ClosingBlocker::query()
                ->where('closing_period_id', '=', $period->id)
                ->orderBy('id')
                ->get()
                ->map(static fn (ClosingBlocker $row): array => [
                    'id' => (int) $row->id,
                    'status' => (string) $row->status,
                    'blocking' => (bool) $row->blocking,
                ])
                ->all(),
            // Which findings somebody has answered for. Whether a check still reports one is not in
            // here, for the reason above.
            'explanations' => ClosingExplanation::query()
                ->where('closing_period_id', '=', $period->id)
                ->orderBy('check_key')
                ->orderBy('finding_digest')
                ->get()
                ->map(static fn (ClosingExplanation $row): array => [
                    'check' => (string) $row->check_key,
                    'finding' => (string) $row->finding_digest,
                    'explained_by' => $row->explained_by === null ? null : (int) $row->explained_by,
                    // What the reviewer read. The same words saved again change nothing.
                    'words' => hash('sha256', (string) $row->explanation),
                ])
                ->all(),
            // Null where the figures could not be read, which is a different state from having read
            // them and found nothing posted.
            'figures' => $ledger['figures'] ?? null,
            // Named only where there is one, so that a period approved before there could be any is
            // still the period that was approved.
            ...($accepted === [] ? [] : ['accepted_as_missing' => $accepted]),
            ...($asked === [] ? [] : ['adviser_requests' => $asked]),
            ...($papers === [] ? [] : ['documents' => $papers]),
        ]);
    }

    /**
     * Whether the final approval of a period still matches its figures, without running the checks.
     *
     * For whoever looks at many periods at once. A signed period's checklist and register cannot be
     * edited, so the figures are the only part of the digest that can move under it.
     */
    public function approvalStillStands(ClosingPeriod $period): bool
    {
        return $this->isSignedOff($this->approvalFor($period, $this->stateNow($period)));
    }

    /**
     * The fingerprint of the period as it is at this moment, without running the checks.
     *
     * Equal to the one something was made or signed on exactly when nothing has moved since.
     */
    public function stateNow(ClosingPeriod $period): string
    {
        return $this->fingerprint($period, ['figures' => $this->ledger->figures($period)]);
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
    private function howMeasured(array $holding, array $checklist, array $blockers, array $ledger, int $unanswered): array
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
            )) + $unanswered,
            'reconciliation_checks_run' => (int) $ledger['checks_run'],
            'findings_explained' => count(array_filter(
                $ledger['findings'],
                static fn (array $finding): bool => ($finding['explanation'] ?? null) !== null,
            )),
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
