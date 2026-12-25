<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Staff\Terms;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceOffice;

/**
 * A version that came to its review waits at the one gate, in the name of whoever made it. Decided there or on the
 * page of the employee, it is the same decision: `StaffDesk` takes it over, and what waited is closed with it.
 */
final readonly class VersionRequests
{
    public function __construct(private AtTheGate $gate) {}

    /** Called by the desk of the employees after each move of a version, in the same transaction. */
    public function follow(WorkforceOffice $office, WorkforceDeployment $employee, V $version, User $by, ?int $decided = null): void
    {
        $version->state === V::IN_REVIEW ? $this->ask($office, $employee, $version) : $this->gate->drop(ApprovalOperation::WORKFORCE_VERSION_APPROVE, $version, $by, $decided);
    }

    /** @return Approval|null the request that waits, made now where there was none */
    public function ask(WorkforceOffice $office, WorkforceDeployment $employee, V $version): ?Approval
    {
        return $this->gate->ask($office, ApprovalOperation::WORKFORCE_VERSION_APPROVE, $version, (string) $version->number, self::payload($employee, $version), $version->maker()->firstOrFail(), about: ['deployment' => (int) $employee->id])[0];
    }

    /** @return array<string, mixed> what a yes is given to: the words themselves by their digest, and what weighs in them */
    public static function payload(WorkforceDeployment $employee, V $version): array
    {
        $terms = Terms::read($version->terms);

        return [
            'deployment' => (int) $employee->id, 'version' => (int) $version->number, 'digest' => trim((string) $version->digest), 'level' => $terms->level,
            'permissions' => $terms->permissions, 'skills' => array_keys($terms->skills), 'may_begin' => $terms->mayBegin, 'budget' => $terms->budget,
        ];
    }
}
