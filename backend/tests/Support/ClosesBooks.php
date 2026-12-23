<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingScope;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;

/**
 * A period taken from opened to signed through the wire, for tests about what comes after.
 *
 * Whoever opens it does the work and asks for each signature. Somebody else reviews it and somebody
 * else again approves it, two of them where it is a year: nobody can do all of it, the owner included.
 */
trait ClosesBooks
{
    use SignsInAfresh;

    /** @var array<string, User> who reviews and who approves, by their part and the company */
    private array $closers = [];

    private function openedPeriod(User $by, Company $company, string $scope, string $asOf): int
    {
        return (int) $this->callAs($by, 'POST', '/api/v1/legal/closing/periods', [
            'company_id' => $company->id, 'scope' => $scope, 'as_of' => $asOf,
        ])->assertCreated()->json('data.id');
    }

    /** Opened, with every step of its checklist done. */
    private function readiedPeriod(User $by, Company $company, string $scope, string $asOf): int
    {
        $id = $this->openedPeriod($by, $company, $scope, $asOf);

        foreach (array_keys(ChecklistRegistry::forScope($scope)) as $key) {
            $this->callAs($by, 'PUT', '/api/v1/legal/closing/periods/'.$id.'/checklist/'.$key)->assertOk();
        }

        return $id;
    }

    private function signedPeriod(User $by, Company $company, string $scope, string $asOf): int
    {
        $id = $this->readiedPeriod($by, $company, $scope, $asOf);
        $this->signPeriod($by, $id);

        return $id;
    }

    private function signPeriod(User $by, int $id): void
    {
        $this->callAs($by, 'POST', '/api/v1/legal/closing/periods/'.$id.'/review')->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_REVIEW_CLOSING));

        $this->callAs($by, 'POST', '/api/v1/legal/closing/periods/'.$id.'/approval')->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING));

        if (ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->scope === ClosingScope::YEAR) {
            $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING, second: true));
        }
    }

    /** Asked for with a reason, and agreed to by two approvers. */
    private function reopenPeriod(User $by, int $id, string $reason): void
    {
        $this->callAs($by, 'POST', '/api/v1/legal/closing/periods/'.$id.'/reopening', ['reason' => $reason])->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING));
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING, second: true));
    }

    /** Says yes to whatever waits on the period, having seen exactly that. */
    private function agreesTo(int $period, User $by): void
    {
        $waiting = $this->approvalWaitingOn($period);

        $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', [
            'seen_digest' => $waiting->payload_digest, 'qualification' => 'Chartered accountant',
        ])->assertOk();
    }

    /** Somebody who holds this one part of a close, for the company of the period, and did none of the work. */
    private function closer(int $period, string $permission, bool $second = false): User
    {
        $company = (int) ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($period)->company_id;

        return $this->closers[$permission.($second ? ' second ' : ' ').$company] ??= $this->userWith([Permissions::LEGAL_VIEW, $permission], [$company]);
    }

    private function approvalWaitingOn(int $period): Approval
    {
        return Approval::query()->withoutGlobalScopes()
            ->where('subject_type', ClosingPeriod::class)->where('subject_id', $period)
            ->where('status', Approval::PENDING)->orderByDesc('id')->firstOrFail();
    }
}
