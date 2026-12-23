<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\ClosingException;
use App\Models\ClosingPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Closing a period although something in it is missing, which is said and not hidden.
 *
 * An exception names the one thing that holds the close, why the business goes on without it and
 * until when. Two approvers accept it, neither of whom prepared the period. It lifts that one thing
 * and nothing else, the review after it is of a period in which it is known to be missing, and it is
 * named with the close from then on.
 */
final class ClosingExceptions
{
    public const ASKED = 'legal.closing_exception_asked';

    public const ENDED = 'legal.closing_exception_ended';

    /**
     * What nobody can accept: a period that is still running has no end to sign, and of books that
     * were never read there is nothing to sign.
     *
     * @var list<string>
     */
    public const NEVER = ['period_not_over', LedgerReview::NEVER_READ];

    /** What was found in the ledger is read by whoever may see the figures it is about. */
    private const FROM_THE_LEDGER = 'reconciliation_';

    private readonly ClosingGuard $guard;

    public function __construct(
        CompanyContext $companies,
        private readonly ClosingReadiness $readiness,
        private readonly ApprovalGate $gate,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {
        $this->guard = new ClosingGuard($companies, $readiness);
    }

    /**
     * Ask two approvers to accept that this is missing.
     *
     * Asking is not work on the period: an approver who did none of it may ask, and may be the first
     * of the two who agree.
     *
     * @param  string  $seen  digest of the hold the person was looking at
     * @return array{0: ClosingException|null, 1: list<string>}
     */
    public function ask(ClosingPeriod $period, string $seen, string $because, CarbonImmutable $until, User $by): array
    {
        $problems = $this->guard->problemsWriting($period);

        if (! self::mayAsk($by, $period)) {
            $problems[] = 'not_permitted';
        }

        if (trim($because) === '') {
            $problems[] = 'missing:because';
        }

        if ($until->toDateString() < BusinessTime::today()->toDateString()) {
            $problems[] = 'day_has_passed';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $readiness = $this->readiness->for($period);
        $hold = collect($readiness['holding_the_close'])->firstWhere('digest', strtolower($seen));

        if ($hold === null) {
            return [null, ['hold_gone']];
        }

        if ($hold['may_be_accepted'] !== true) {
            return [null, ['cannot_be_accepted']];
        }

        if (! self::mayRead((string) $hold['reason'], (string) $hold['subject'], $by)) {
            return [null, ['cannot_read_what_is_missing']];
        }

        return DB::transaction(function () use ($period, $hold, $because, $until, $by): array {
            // Two people asking about the same thing at once meet here and not at the constraint.
            ClosingPeriod::query()->whereKey($period->id)->lockForUpdate()->first();

            $before = ClosingException::query()
                ->where('closing_period_id', '=', $period->id)
                ->where('hold_digest', '=', $hold['digest'])
                ->whereNull('ended_at')
                ->first();

            if ($before !== null && $before->state() !== ClosingException::RAN_OUT) {
                return [null, [$before->accepted_at === null ? 'asked_already' : 'accepted_already']];
            }

            $before?->forceFill(['ended_at' => now(), 'ended_because' => ClosingException::RAN_OUT])->save();

            $row = ClosingException::query()->create([
                ...$period->book()->columns(),
                'closing_period_id' => $period->id,
                'hold_reason' => $hold['reason'],
                'hold_subject' => $hold['subject'],
                'hold_digest' => $hold['digest'],
                'missing' => $hold['detail'],
                'missing_ar' => $hold['detail_ar'],
                'because' => trim($because),
                'until' => $until->toDateString(),
                'asked_by' => $by->id,
                'asked_at' => now(),
            ]);

            [$approval, $problems] = $this->gate->request(
                operation: ClosingApproval::EXCEPTION,
                by: $by,
                payload: $this->payloadFor($period, $row),
                companyId: $period->book()->companyId,
                legalEntityId: $period->book()->entityId,
                subjectType: ClosingException::class,
                subjectId: (int) $row->id,
                subjectVersion: (string) $row->hold_digest,
                idempotencyKey: 'closing-exception:'.$row->id,
            );

            if ($approval === null) {
                $row->delete();

                return [null, $problems];
            }

            $this->audit->log(self::ASKED, $row, [
                'closing_period_id' => (int) $period->id,
                'about' => (string) $row->hold_reason,
                'subject' => (string) $row->hold_subject,
                'until' => $row->until->toDateString(),
                'approval_id' => (int) $approval->id,
            ], actor: $by, companyId: $period->book()->companyId);

            return [$row, []];
        });
    }

    /** Whoever may prepare the books of this company or approve their close may ask. */
    public static function mayAsk(User $person, ClosingPeriod $period): bool
    {
        return CompanyAuthority::holdsAt($person, Permissions::LEGAL_PREPARE_CLOSING, $period->book())
            || CompanyAuthority::holdsAt($person, Permissions::LEGAL_APPROVE_CLOSING, $period->book());
    }

    /**
     * What was accepted and has not been ended by anybody, its last day passed or not.
     *
     * @return Collection<int, ClosingException>
     */
    public static function onRecord(ClosingPeriod $period): Collection
    {
        return ClosingException::query()
            ->where('closing_period_id', '=', $period->id)
            ->whereNotNull('accepted_at')
            ->whereNull('ended_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Every exception that was asked for, the newest first, with who accepted it and what it waits for.
     *
     * @param  list<string>  $holds  the digests of what holds the period or was accepted now
     * @return list<array<string, mixed>>
     */
    public static function described(ClosingPeriod $period, array $holds): array
    {
        $rows = ClosingException::query()
            ->where('closing_period_id', '=', $period->id)
            ->with(['asker', 'ender'])
            ->orderByDesc('id')
            ->get();
        $approvals = self::approvalsOf($rows);

        return $rows->map(static function (ClosingException $row) use ($approvals, $holds): array {
            $theirs = $approvals->get($row->id) ?? collect();
            $waiting = $theirs->first(static fn (Approval $one): bool => $one->isPending());

            return [
                'id' => (int) $row->id,
                'about' => (string) $row->hold_reason,
                'subject' => (string) $row->hold_subject,
                'missing' => (string) $row->missing,
                'missing_ar' => (string) $row->missing_ar,
                'because' => (string) $row->because,
                'until' => $row->until->toDateString(),
                'state' => $row->state(),
                // What it was about may have been done since. It is then said, and nothing rests on it.
                'still_missing' => in_array($row->hold_digest, $holds, true),
                'asked_by' => $row->asker?->name,
                'asked_at' => $row->asked_at?->toIso8601String(),
                'accepted_at' => $row->accepted_at?->toIso8601String(),
                'accepted_by' => $theirs
                    ->filter(static fn (Approval $one): bool => $one->isApproved())
                    ->sortBy('id')
                    ->map(static fn (Approval $one): array => [
                        'approval_id' => (int) $one->id,
                        'name' => $one->decider?->name,
                        'at' => $one->decided_at?->toIso8601String(),
                        'qualification' => $one->decider_qualification,
                        'taken_back' => $one->takenBack === null ? null : [
                            'by' => $one->takenBack->actor?->name,
                            'at' => $one->takenBack->occurred_at?->toIso8601String(),
                            'why' => $one->takenBack->note,
                        ],
                    ])->values()->all(),
                'waiting' => $waiting === null ? null : ['approval_id' => (int) $waiting->id, 'digest' => (string) $waiting->payload_digest],
                'refused_because' => $theirs->first(static fn (Approval $one): bool => $one->status === Approval::REJECTED)?->decision_note,
                'ended_at' => $row->ended_at?->toIso8601String(),
                'ended_by' => $row->ender?->name,
            ];
        })->all();
    }

    /**
     * The same as far as this reader may see it. Of what the ledger checks found they are told that
     * there is something, who accepted it and until when, and what it says only where they may read it.
     *
     * @param  array<string, mixed>  $exception  one as it is described, or what was asked about it
     * @return array<string, mixed>
     */
    public static function shownTo(User $reader, array $exception): array
    {
        return self::mayRead((string) $exception['about'], $exception['subject'] ?? null, $reader) ? $exception : array_replace($exception, array_intersect_key([
            'missing' => 'Something the ledger checks found. Reading it needs permission to see the figures it is about.',
            'missing_ar' => 'أمر وجدته فحوص دفتر الأستاذ، والاطلاع عليه يحتاج صلاحية رؤية الأرقام التي يتعلق بها.',
            'because' => null,
            'refused_because' => null,
        ], $exception));
    }

    /**
     * Nobody asks for, or agrees to, what they may not read.
     *
     * @param  ?string  $subject  the check that found it. One asked about before that was kept with the
     *                            request is about the books themselves
     */
    public static function mayRead(string $about, ?string $subject, User $person): bool
    {
        return ! self::isFromTheLedger($about) || ChecklistRegistry::mayReadCheck($person, (string) $subject);
    }

    /** Whether what holds the close is something the ledger checks found. */
    public static function isFromTheLedger(string $about): bool
    {
        return str_starts_with($about, self::FROM_THE_LEDGER);
    }

    /** Both signatures are given: it lifts what it names from here on. */
    public static function accept(ClosingException $exception): void
    {
        $exception->forceFill(['accepted_at' => now()])->save();
    }

    public static function end(ClosingException $exception, string $because, ?User $by): void
    {
        $exception->forceFill(['ended_at' => now(), 'ended_because' => $because, 'ended_by' => $by?->id])->save();
    }

    /**
     * @param  Rows<int, ClosingException>  $rows
     * @return Collection<int, Collection<int, Approval>> by exception, the newest first
     */
    private static function approvalsOf(Rows $rows): Collection
    {
        return $rows->isEmpty() ? collect() : Approval::query()
            ->where('subject_type', '=', ClosingException::class)
            ->whereIn('subject_id', $rows->modelKeys())
            ->with(['decider', 'takenBack.actor'])
            ->orderByDesc('id')
            ->get()
            ->groupBy('subject_id');
    }

    /**
     * What the two approvers are shown, in the words the close itself used for what is missing.
     *
     * @return array<string, mixed>
     */
    private function payloadFor(ClosingPeriod $period, ClosingException $row): array
    {
        return [
            'closing_exception_id' => (int) $row->id,
            'closing_period_id' => (int) $period->id,
            ...$period->book()->named(),
            'scope' => (string) $period->scope,
            'label' => (string) $period->label,
            'period_start' => $period->period_start?->toDateString(),
            'period_end' => $period->period_end?->toDateString(),
            'about' => (string) $row->hold_reason,
            'subject' => (string) $row->hold_subject,
            'missing' => (string) $row->missing,
            'missing_ar' => (string) $row->missing_ar,
            'because' => (string) $row->because,
            'until' => $row->until->toDateString(),
            'approvers' => ClosingApproval::approversFor(ClosingApproval::EXCEPTION, $period),
        ];
    }
}
