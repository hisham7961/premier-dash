<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * What one reader may do to a period as it stands, what waits for a decision, and whose turn it is.
 *
 * Told to the page rather than worked out there: who may review depends on who was named and on who
 * did the work, and what may be asked depends on what already stands. Every act is checked again when
 * it is done.
 */
final readonly class ClosingOffers
{
    /** What a waiting request is called on the page, by what it is and what it is about. */
    public const STAGES = ['review', 'approval', 'second_approval', 'reopening', 'second_reopening'];

    public function __construct(private ApprovalGate $gate, private ClosingPeople $people) {}

    /**
     * @param  array<string, mixed>  $readiness
     * @return array{waiting: array<string, mixed>|null, may: array<string, mixed>, steps: list<array<string, mixed>>, next: array<string, mixed>|null}
     */
    public function for(ClosingPeriod $period, array $readiness, User $reader): array
    {
        $company = (int) $period->company_id;
        $waiting = Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->pending()
            ->with('requester')
            ->orderByDesc('id')
            ->first();

        // The period has moved since it was asked about: it can be sent back and not signed, and keeps
        // nobody from asking again.
        $overtaken = $waiting !== null && ! hash_equals((string) $waiting->subject_version, (string) $readiness['source_fingerprint']);
        $free = $waiting === null || $overtaken;

        $signed = $readiness['state'] === ClosingReadiness::APPROVAL_RECORDED;
        $reviewed = $readiness['state'] === ClosingReadiness::REVIEW_RECORDED;
        $inReview = in_array((string) $period->status, ClosingLifecycle::approvable(), true);
        $notTheirs = ClosingDuties::whyNotPrepare($period, $reader) !== null;
        $works = ! $signed && ! $notTheirs && CompanyAuthority::holds($reader, Permissions::LEGAL_PREPARE_CLOSING, $company);
        $asks = ClosingExceptions::mayAsk($reader, $company);

        return [
            'waiting' => $waiting === null ? null : [
                'id' => (int) $waiting->id,
                'stage' => self::stageOf($waiting),
                'digest' => (string) $waiting->payload_digest,
                'requested_by' => $waiting->requester?->name,
                'requested_at' => $waiting->requested_at?->toIso8601String(),
                'overtaken' => $overtaken,
                // Why somebody wants it opened again. A review and an approval are asked for without one.
                'because' => $waiting->payload['because'] ?? null,
                'first_signed' => $this->firstOf($waiting),
                ...$this->answers($reader, $waiting),
            ],
            'may' => [
                'work' => $works,
                // Each step costs what the figure behind it costs, and nothing else.
                'steps' => $signed || $notTheirs ? [] : array_keys(array_filter(
                    ChecklistRegistry::forScope((string) $period->scope),
                    static fn (ChecklistItem $item): bool => ChecklistRegistry::mayComplete($reader, $item),
                )),
                // Asked again after a refusal as well, where nothing was changed because of it.
                'request_review' => $works && $free && ! ($reviewed && $inReview),
                'request_approval' => $works && $free && $reviewed && $inReview,
                'ask_exception' => ! $signed && $asks,
                'reopen' => $signed && $free && $asks,
                'take_back' => $this->takeable($period, $readiness, $reader),
            ],
            'steps' => $this->people->steps($period, $readiness, $waiting, $reader),
            'next' => $this->people->next($period, $readiness, $waiting),
        ];
    }

    /**
     * The exceptions of a period, each with what this reader may do about it.
     *
     * @param  list<array<string, mixed>>  $exceptions
     * @return list<array<string, mixed>>
     */
    public function exceptions(ClosingPeriod $period, array $exceptions, User $reader): array
    {
        $ids = array_filter([
            ...array_column(array_filter(array_column($exceptions, 'waiting')), 'approval_id'),
            ...array_merge(...array_map(static fn (array $one): array => array_column($one['accepted_by'], 'approval_id'), $exceptions) ?: [[]]),
        ]);
        $requests = $ids === [] ? collect() : Approval::query()->whereKey($ids)->with(['requester', 'takenBack'])->get()->keyBy('id');

        return array_map(function (array $one) use ($requests, $reader, $period): array {
            /** @var Approval|null $waiting */
            $waiting = $requests->get($one['waiting']['approval_id'] ?? 0);
            $given = array_filter(array_map(static fn (array $by): ?Approval => $requests->get($by['approval_id']), $one['accepted_by']));

            return [
                ...$one,
                'waiting' => $waiting === null ? null : [
                    ...$one['waiting'],
                    'first_signed' => $this->firstOf($waiting),
                    'who' => $this->people->names($this->people->couldAgree($period, $waiting)),
                    ...$this->answers($reader, $waiting),
                ],
                'may_take_back' => $one['ended_at'] === null ? array_values(array_map(
                    static fn (Approval $mine): int => (int) $mine->id,
                    array_filter($given, fn (Approval $one): bool => $this->isTheirs($reader, $one)),
                )) : [],
            ];
        }, $exceptions);
    }

    /** What a request is about, in the words of the page. */
    public static function stageOf(Approval $waiting): string
    {
        $second = $waiting->operation === ClosingApproval::COUNTERSIGN;

        return match (ClosingApproval::subjectOf($waiting)) {
            ClosingApproval::REVIEW => 'review',
            ClosingApproval::REOPEN => $second ? 'second_reopening' : 'reopening',
            default => $second ? 'second_approval' : 'approval',
        };
    }

    /**
     * Whether this reader can answer it, and what keeps them from a yes.
     *
     * @return array{may_decide: bool, may_send_back: bool, why_not: array{code: string, en: string, ar: string}|null}
     */
    private function answers(User $reader, Approval $waiting): array
    {
        $holds = $this->gate->mayDecideThis($reader, $waiting);
        $why = match (true) {
            ! $holds => $waiting->operation === ClosingApproval::REVIEW ? 'not_a_reviewer' : 'not_an_approver',
            default => $this->gate->whyNotTheirs($reader, $waiting),
        };

        return [
            'may_decide' => $this->gate->mayAnswer($reader, $waiting),
            // Turning something down is open to whoever prepared it as well: it signs nothing.
            'may_send_back' => $holds,
            'why_not' => $why === null ? null : ClosingProblems::explain([$why])[0],
        ];
    }

    /** @return array{by: string|null, at: string|null, qualification: string|null}|null the name a second one stands beside */
    private function firstOf(Approval $waiting): ?array
    {
        $first = $waiting->operation === ClosingApproval::COUNTERSIGN ? ClosingApproval::firstOf($waiting)?->loadMissing('decider') : null;

        return $first === null ? null : [
            'by' => $first->decider?->name,
            'at' => $first->decided_at?->toIso8601String(),
            'qualification' => $first->decider_qualification,
        ];
    }

    /**
     * Which of the signatures on the period this reader could take back now.
     *
     * @param  array<string, mixed>  $readiness
     * @return list<int>
     */
    private function takeable(ClosingPeriod $period, array $readiness, User $reader): array
    {
        $given = array_column(array_filter(
            $readiness['approval']['chain'],
            static fn (array $one): bool => $one['status'] === Approval::APPROVED && $one['taken_back'] === null,
        ), 'id');

        return $given === [] ? [] : array_values(Approval::query()
            ->whereKey($given)
            ->with('takenBack')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Approval $one): bool => $this->isTheirs($reader, $one)
                && ClosingDecision::whyItStays($one, $period, static fn (): string => (string) $readiness['source_fingerprint']) === null)
            ->map(static fn (Approval $one): int => (int) $one->id)
            ->all());
    }

    private function isTheirs(User $reader, Approval $given): bool
    {
        return ! $given->wasTakenBack() && $this->gate->mayTakeBack($reader, $given);
    }
}
