<?php

declare(strict_types=1);

namespace App\Providers\Access;

use App\Domain\Access\Recovery\SecondPerson;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\OnItsOwnPage;
use App\Models\AccountRecovery;
use App\Models\Approval;
use App\Models\User;
use LogicException;

/** The second person of a recovery, by way of the one gate every approval goes through. */
final class RecoveryApproval implements SecondPerson
{
    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly OnItsOwnPage $page,
    ) {}

    public function ask(AccountRecovery $recovery, User $by): int
    {
        [$request, $problems] = $this->gate->request(
            operation: ApprovalOperation::ACCOUNT_RECOVER,
            by: $by,
            payload: self::whatIsAsked($recovery),
            subjectType: AccountRecovery::class,
            subjectId: (int) $recovery->id,
        );

        return $request === null
            ? throw new LogicException('A recovery could not be put to a second person: '.implode(', ', $problems))
            : (int) $request->id;
    }

    public function digestOf(AccountRecovery $recovery): ?string
    {
        return $recovery->approval_id === null ? null : $this->here(
            static fn (): ?string => Approval::query()->whereKey($recovery->approval_id)->value('payload_digest'),
        );
    }

    public function answer(AccountRecovery $recovery, User $by, bool $agrees, string $seenDigest): array
    {
        $request = (int) $recovery->approval_id;

        [, $problems] = $this->here(fn (): array => $agrees
            ? $this->gate->approve($request, $by, $seenDigest)
            : $this->gate->reject($request, $by, $seenDigest));

        return $problems;
    }

    public function spend(AccountRecovery $recovery, User $by): array
    {
        [, $problems] = $this->here(fn (): array => $this->gate->consume(
            ApprovalOperation::ACCOUNT_RECOVER, (int) $recovery->approval_id, $by, self::whatIsAsked($recovery), 'account_recovery:'.$recovery->id,
        ));

        return $problems;
    }

    public function whoAgreed(AccountRecovery $recovery): ?User
    {
        $decided = $recovery->approval_id === null ? null : $this->here(
            static fn () => Approval::query()->whereKey($recovery->approval_id)
                ->where('status', Approval::APPROVED)->value('decided_by'),
        );

        return $decided === null ? null : User::query()->find($decided);
    }

    public function permissionsThatDecide(): array
    {
        return ApprovalOperation::permissionsOfASecondPerson();
    }

    public function drop(AccountRecovery $recovery, ?User $by): void
    {
        $this->here(fn (): array => $this->gate->supersede((int) $recovery->approval_id, $by, (string) $recovery->state));
    }

    /**
     * What the second person agrees to, said by codes and numbers.
     *
     * What was written about the check and about why goes in by its digest. The words are sealed on the
     * recovery, where whoever decides reads them, and an approval keeps what it was given in the open.
     *
     * @return array<string, mixed>
     */
    private static function whatIsAsked(AccountRecovery $recovery): array
    {
        return [
            'recovery_id' => (int) $recovery->id,
            'user_id' => (int) $recovery->user_id,
            'opened_by' => (int) $recovery->opened_by,
            'identity_method' => (string) $recovery->identity_method,
            'identity_channel' => (string) $recovery->identity_channel,
            'what_was_written' => hash('sha256', $recovery->identity_checked."\n".$recovery->reason),
            'password_mode' => (string) $recovery->password_mode,
            'second_person_because' => array_values($recovery->second_person_because),
            'usable_from' => $recovery->usable_from->toIso8601String(),
        ];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    private function here(callable $do): mixed
    {
        return $this->page->while(ApprovalOperation::ACCOUNT_RECOVER, $do);
    }
}
