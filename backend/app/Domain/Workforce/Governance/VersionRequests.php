<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Support\CanonicalJson;
use App\Domain\Workforce\Staff\StaffPlaces;
use App\Domain\Workforce\Staff\Terms;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceEmployee;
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

    /**
     * Called where the name or the place of an employee changed. What waits for a yes is asked for again as it is now,
     * so that nobody says yes to what they did not read.
     */
    public function renew(WorkforceOffice $office, WorkforceDeployment $employee): void
    {
        $version = V::query()->whateverTheOffice()->where('deployment_id', $employee->id)->where('state', V::IN_REVIEW)->first();
        $version === null || $this->ask($office, $employee, $version);
    }

    /** What somebody is called and where they stand, as one digest. How they look is not decided on. */
    public static function who(WorkforceDeployment $employee): string
    {
        $row = WorkforceDeployment::query()->whateverTheOffice()->findOrFail($employee->id);
        $place = array_replace($row->only(StaffPlaces::KEYS), ['from_on' => $row->from_on?->toDateString(), 'until_on' => $row->until_on?->toDateString()]);

        return CanonicalJson::digest([
            'words' => WorkforceEmployee::query()->whateverTheOffice()->findOrFail($row->employee_id)->only(['name_en', 'name_ar', 'title_en', 'title_ar', 'about_en', 'about_ar']),
            'place' => array_map(static fn (mixed $one): ?string => $one === null ? null : (string) $one, $place),
        ]);
    }

    /** @return Approval|null the request that waits, made now where there was none */
    public function ask(WorkforceOffice $office, WorkforceDeployment $employee, V $version): ?Approval
    {
        return $this->gate->ask($office, ApprovalOperation::WORKFORCE_VERSION_APPROVE, $version, (string) $version->number, self::payload($employee, $version), $version->maker()->firstOrFail(), about: ['deployment' => (int) $employee->id])[0];
    }

    /** @return array<string, mixed> what a yes is given to: the words themselves by their digest, whose they are and where, and what weighs in them */
    public static function payload(WorkforceDeployment $employee, V $version): array
    {
        $terms = Terms::read($version->terms);

        return [
            'deployment' => (int) $employee->id, 'version' => (int) $version->number, 'digest' => trim((string) $version->digest), 'level' => $terms->level,
            'permissions' => $terms->permissions, 'skills' => array_keys($terms->skills), 'who' => self::who($employee), 'may_begin' => $terms->mayBegin, 'budget' => $terms->budget,
        ];
    }
}
