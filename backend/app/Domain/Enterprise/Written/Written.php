<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\EnterpriseProcedureVersion;
use App\Models\EnterpriseRecoveryPlanVersion;

/** The two things that are written in versions and agreed by a second person, and in what they differ. */
enum Written: string
{
    case Plan = 'plan';
    case Procedure = 'procedure';

    public static function of(EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $one): self
    {
        return $one instanceof EnterpriseRecoveryPlanVersion ? self::Plan : self::Procedure;
    }

    public static function byOperation(string $operation): self
    {
        return $operation === ApprovalOperation::ENTERPRISE_PLAN_APPROVE ? self::Plan : self::Procedure;
    }

    public function operation(): string
    {
        return $this === self::Plan ? ApprovalOperation::ENTERPRISE_PLAN_APPROVE : ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE;
    }

    /** Who writes it holds this for the company, and so does who says yes. */
    public function permission(): string
    {
        return $this === self::Plan ? Permissions::ENTERPRISE_KEEP_CONTINUITY : Permissions::ENTERPRISE_KEEP_PROCEDURES;
    }

    /** The column that says of what it is a version. */
    public function head(): string
    {
        return $this === self::Plan ? 'enterprise_recovery_plan_id' : 'enterprise_procedure_id';
    }

    /** @return class-string<EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion> */
    public function model(): string
    {
        return $this === self::Plan ? EnterpriseRecoveryPlanVersion::class : EnterpriseProcedureVersion::class;
    }

    /**
     * What stands on the trail of it: which one, and never a word of it.
     *
     * @return array<string, mixed>
     */
    public static function named(EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $one): array
    {
        return [self::of($one)->value => (int) $one->{self::of($one)->head()}, 'version' => $one->version];
    }
}
