<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who prepared, reviewed and approved a period, who could take the next step, and why this reader may
 * not take one.
 *
 * Told by name, because the answer to "it waits for an approver" is whom to go and ask.
 */
final class ClosingPeople
{
    /** The permission each part of a close takes, for the company whose books they are. */
    public const PERMISSION = [
        ClosingDuties::PREPARE => Permissions::LEGAL_PREPARE_CLOSING,
        ClosingDuties::REVIEW => Permissions::LEGAL_REVIEW_CLOSING,
        ClosingDuties::APPROVE => Permissions::LEGAL_APPROVE_CLOSING,
    ];

    /** What is said to somebody who holds none of it. */
    private const WITHOUT_IT = [
        ClosingDuties::PREPARE => 'not_a_preparer',
        ClosingDuties::REVIEW => 'not_a_reviewer',
        ClosingDuties::APPROVE => 'not_an_approver',
    ];

    public const DONE = 'done';

    public const NOW = 'now';

    public const LATER = 'later';

    /** @var list<string> */
    public const STATES = [self::DONE, self::NOW, self::LATER];

    /** What happens next to a period, or null where it is signed and nothing is asked. */
    public const NEXT = [
        'work', 'send_to_review', 'review', 'ask_for_approval', 'approve', 'sign_second',
        'decide_reopening', 'agree_to_reopening',
    ];

    /**
     * The three parts in their order, each with who did it and who could.
     *
     * @param  array<string, mixed>  $readiness
     * @return list<array<string, mixed>>
     */
    public function steps(ClosingPeriod $period, array $readiness, ?Approval $waiting, User $reader): array
    {
        $given = $this->given($readiness);
        $first = self::firstSigner($waiting);
        $signed = $readiness['state'] === ClosingReadiness::APPROVAL_RECORDED;
        $handedIn = $signed || $given[ClosingDuties::REVIEW] !== [] || $period->status === ClosingLifecycle::IN_REVIEW;

        return array_map(fn (string $part): array => [
            'step' => $part,
            'state' => match ($part) {
                ClosingDuties::PREPARE => $handedIn ? self::DONE : self::NOW,
                ClosingDuties::REVIEW => $given[$part] !== [] || $signed ? self::DONE : ($handedIn ? self::NOW : self::LATER),
                default => $signed ? self::DONE : ($given[ClosingDuties::REVIEW] === [] ? self::LATER : self::NOW),
            },
            'takes' => $part === ClosingDuties::APPROVE ? ClosingApproval::approversFor(ClosingApproval::APPROVE, $period) : 1,
            'done_by' => $part === ClosingDuties::PREPARE ? $this->preparers($period) : $given[$part],
            'named' => $part === ClosingDuties::REVIEW ? $period->reviewer?->name : null,
            'could' => $this->names($this->whoCould($part, $period, $first)),
            'why_not' => $this->whyNot($part, $period, $first, $reader),
        ], ClosingDuties::ALL);
    }

    /**
     * What happens next, and who can do it. An empty list of names says that nobody can: everybody who
     * holds the permission has another part of this period already.
     *
     * @param  array<string, mixed>  $readiness
     * @return array{act: string, who: list<string>}|null
     */
    public function next(ClosingPeriod $period, array $readiness, ?Approval $waiting): ?array
    {
        $signed = $readiness['state'] === ClosingReadiness::APPROVAL_RECORDED;
        $moved = $waiting !== null && ! hash_equals((string) $waiting->subject_version, (string) $readiness['source_fingerprint']);

        [$act, $part] = match (true) {
            $waiting !== null && ! $moved => match ([(string) $waiting->operation, ClosingApproval::subjectOf($waiting)]) {
                [ClosingApproval::REVIEW, ClosingApproval::REVIEW] => ['review', ClosingDuties::REVIEW],
                [ClosingApproval::APPROVE, ClosingApproval::APPROVE] => ['approve', ClosingDuties::APPROVE],
                [ClosingApproval::COUNTERSIGN, ClosingApproval::APPROVE] => ['sign_second', ClosingDuties::APPROVE],
                [ClosingApproval::REOPEN, ClosingApproval::REOPEN] => ['decide_reopening', ClosingDuties::APPROVE],
                default => ['agree_to_reopening', ClosingDuties::APPROVE],
            },
            $signed => [null, null],
            $readiness['state'] === ClosingReadiness::REVIEW_RECORDED && in_array((string) $period->status, ClosingLifecycle::approvable(), true) => ['ask_for_approval', ClosingDuties::PREPARE],
            $readiness['holding_the_close'] === [] => ['send_to_review', ClosingDuties::PREPARE],
            default => ['work', ClosingDuties::PREPARE],
        };

        if ($act === null) {
            return null;
        }

        return ['act' => $act, 'who' => $this->names(match (true) {
            // The one who was named, for as long as somebody is.
            $act === 'review' && $period->reviewer !== null => collect([$period->reviewer]),
            in_array($act, ['decide_reopening', 'agree_to_reopening'], true) => $this->couldAgree($period, $waiting),
            default => $this->whoCould($part, $period, self::firstSigner($waiting)),
        })];
    }

    /**
     * Everybody who may say yes to opening the period again or to an exception from it, less whoever
     * prepared it and whoever has said yes already.
     *
     * @return Collection<int, User>
     */
    public function couldAgree(ClosingPeriod $period, ?Approval $waiting): Collection
    {
        $first = $waiting?->operation === ClosingApproval::COUNTERSIGN ? ClosingApproval::firstOf($waiting)?->decided_by : null;

        return CompanyAuthority::peopleHolding(Permissions::LEGAL_APPROVE_CLOSING, (int) $period->company_id)
            ->reject(static fn (User $person): bool => ClosingDuties::prepared($period, $person) || (int) $person->id === (int) $first)
            ->values();
    }

    /** @param  Collection<int, User>  $people @return list<string> */
    public function names(Collection $people): array
    {
        return array_values($people->map(static fn (User $person): string => (string) $person->name)->unique()->all());
    }

    /**
     * @param  int|null  $first  whoever gave the first of two signatures, while the second is waited for
     * @return Collection<int, User>
     */
    private function whoCould(string $part, ClosingPeriod $period, ?int $first): Collection
    {
        return CompanyAuthority::peopleHolding(self::PERMISSION[$part], (int) $period->company_id)
            ->filter(static fn (User $person): bool => ClosingDuties::whyNot($part, $period, $person) === null
                && ($part !== ClosingDuties::APPROVE || (int) $person->id !== $first))
            ->values();
    }

    /** @return array{code: string, en: string, ar: string}|null */
    private function whyNot(string $part, ClosingPeriod $period, ?int $first, User $reader): ?array
    {
        $holds = CompanyAuthority::holds($reader, self::PERMISSION[$part], (int) $period->company_id)
            || ($part === ClosingDuties::REVIEW && (int) $period->reviewer_id === (int) $reader->id);

        $code = match (true) {
            // Whoever has the first signature is told that before being told about their role.
            $part === ClosingDuties::APPROVE && $first === (int) $reader->id => 'you_signed_first',
            ! $holds => self::WITHOUT_IT[$part],
            default => ClosingDuties::whyNot($part, $period, $reader),
        };

        return $code === null ? null : ClosingProblems::explain([$code])[0];
    }

    /**
     * Whose names stand on the period as it is now.
     *
     * @param  array<string, mixed>  $readiness
     * @return array{review: list<array<string, mixed>>, approve: list<array<string, mixed>>}
     */
    private function given(array $readiness): array
    {
        /** @var list<array<string, mixed>> $chain */
        $chain = $readiness['approval']['chain'];
        $standing = array_values(array_filter($chain, static fn (array $one): bool => $one['status'] === Approval::APPROVED
            && $one['taken_back'] === null
            && $one['binds_current_state'] === true));
        $newest = static fn (string $operation): ?array => array_values(array_filter($standing, static fn (array $one): bool => $one['operation'] === $operation))[0] ?? null;

        $review = $newest(ClosingApproval::REVIEW);
        $first = $newest(ClosingApproval::APPROVE);
        $second = $first === null ? null : (array_values(array_filter($standing, static fn (array $one): bool => $one['beside'] === $first['id']))[0] ?? null);

        // One name of two counts while the other is still waited for, and not once that was turned down.
        $counts = $first !== null && ($first['approvers'] < 2 || $second !== null || $this->isWaitedFor($chain, (int) $first['id']));

        return [
            ClosingDuties::REVIEW => $review === null ? [] : [self::name($review)],
            ClosingDuties::APPROVE => $counts ? array_map(self::name(...), array_values(array_filter([$first, $second]))) : [],
        ];
    }

    /** @param  list<array<string, mixed>>  $chain */
    private function isWaitedFor(array $chain, int $first): bool
    {
        return array_filter($chain, static fn (array $one): bool => $one['beside'] === $first && $one['status'] === Approval::PENDING) !== [];
    }

    /** Whoever signed asks for the other signature, so the request for it says who that was. */
    private static function firstSigner(?Approval $waiting): ?int
    {
        return $waiting?->operation === ClosingApproval::COUNTERSIGN && ClosingApproval::subjectOf($waiting) === ClosingApproval::APPROVE
            ? (int) $waiting->requested_by
            : null;
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private static function name(array $given): array
    {
        return ['name' => $given['decided_by'], 'at' => $given['decided_at'], 'qualification' => $given['qualification']];
    }

    /** @return list<array<string, mixed>> */
    private function preparers(ClosingPeriod $period): array
    {
        return User::query()
            ->withTrashed()
            ->whereKey($period->preparers())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $person): array => ['name' => (string) $person->name, 'at' => null, 'qualification' => null])
            ->values()
            ->all();
    }
}
