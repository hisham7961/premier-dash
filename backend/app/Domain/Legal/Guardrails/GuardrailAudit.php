<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Domain\Access\AuditLogger;
use App\Models\LegalGuardrailPolicy;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The guardrails' acts, written to the one audit trail this platform has.
 *
 * Always inside the transaction that does the thing, so that an act and its record are one: an
 * emergency release that could succeed while its audit row failed would be a way out that leaves no
 * trace.
 *
 * It exists to answer one question the caller always forgets, which is whose trail the row belongs
 * in. A legal person's acts are filed under the lowest of its verified companies, the choice the
 * deadline notices make, and one with no company is filed under none.
 */
final class GuardrailAudit
{
    public const EVALUATED = 'legal.guardrail.evaluated';

    public const HELD = 'legal.guardrail.held';

    public const BLOCKED = 'legal.guardrail.blocked';

    public const HOLD_USED = 'legal.guardrail.release_used';

    public const OVERRIDDEN = 'legal.guardrail.overridden';

    public const CORRECTED = 'legal.guardrail.corrected';

    public const EMERGENCY = 'legal.guardrail.emergency_release';

    public const REVOKED = 'legal.guardrail.release_revoked';

    public const ESCALATED = 'legal.guardrail.escalated';

    public const POLICY_PROPOSED = 'legal.guardrail.policy_proposed';

    public const POLICY_IN_FORCE = 'legal.guardrail.policy_in_force';

    public const ENFORCEMENT_ON = 'legal.guardrail.enforcement_activated';

    public const ENFORCEMENT_OFF = 'legal.guardrail.enforcement_removed';

    /** @var list<string> */
    public const ACTIONS = [
        self::EVALUATED, self::HELD, self::BLOCKED, self::HOLD_USED, self::OVERRIDDEN, self::CORRECTED,
        self::EMERGENCY, self::REVOKED, self::ESCALATED, self::POLICY_PROPOSED, self::POLICY_IN_FORCE,
        self::ENFORCEMENT_ON, self::ENFORCEMENT_OFF,
    ];

    public function __construct(private readonly AuditLogger $log) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $action, Model $subject, array $context, ?User $actor, ?int $companyId, ?int $legalEntityId): void
    {
        $this->log->log(
            $action,
            $subject,
            context: $context + ($legalEntityId === null ? [] : ['legal_entity_id' => $legalEntityId]),
            actor: $actor,
            companyId: $companyId ?? self::companyOf($legalEntityId),
        );
    }

    /** @param  array<string, mixed>  $context */
    public function recordPolicy(string $action, LegalGuardrailPolicy $policy, array $context, User $actor): void
    {
        $this->record($action, $policy, $context, $actor, $policy->company_id, $policy->legal_entity_id);
    }

    private static function companyOf(?int $legalEntityId): ?int
    {
        if ($legalEntityId === null) {
            return null;
        }

        $company = DB::table('legal_entity_companies')
            ->where('legal_entity_id', $legalEntityId)
            ->where('link_state', 'verified')
            ->min('company_id');

        return $company === null ? null : (int) $company;
    }
}
