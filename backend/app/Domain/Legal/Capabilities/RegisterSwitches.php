<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\WaitingChange;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A register of tax is turned off, or on again, when a second person agrees.
 *
 * Whoever runs the centre asks, with the reason whoever opens the register afterwards reads. Until
 * somebody who may approve tax settings says yes, the register is what it was. The other parts of the
 * centre are turned on and off at once, by {@see CapabilitySwitches}.
 */
final readonly class RegisterSwitches implements DecisionRule
{
    public function __construct(
        private CapabilitySwitches $switches,
        private ApprovalGate $gate,
    ) {}

    /** Whether turning this part on or off waits for somebody else. */
    public static function waits(string $key): bool
    {
        return CapabilityRegister::find($key)?->keepsRecords === true;
    }

    /**
     * @return array{0: ?Approval, 1: list<string>} nothing and no problem where it is so already
     */
    public function ask(string $key, ?bool $on, User $by, ?int $legalEntityId, ?int $jurisdictionId, ?string $reason, bool $stopsEstimates): array
    {
        $problems = $this->switches->problemsWith($key, $on, $by, $legalEntityId, $jurisdictionId, $reason);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($key, $on, $by, $legalEntityId, $jurisdictionId, $reason, $stopsEstimates): array {
            DB::statement("select pg_advisory_xact_lock(hashtext('legal.module_switches'))");
            $was = CapabilitySwitches::decidedAt($key, $legalEntityId, $jurisdictionId);

            if ($was === $on) {
                return [null, []];
            }

            $asked = [
                'module' => $key, 'legal_entity_id' => $legalEntityId, 'jurisdiction_id' => $jurisdictionId,
                'from' => $was, 'to' => $on,
                'reason' => trim((string) $reason) === '' ? null : trim((string) $reason),
                'stops_estimates' => $on === false && $stopsEstimates && $key === CapabilityRegister::TAX_LEDGER,
            ];

            if (self::waiting()->contains(static fn (Approval $one): bool => self::placeOf((array) $one->payload) === self::placeOf($asked))) {
                return [null, [WaitingChange::ALREADY_WAITING]];
            }

            return $this->gate->request(
                ApprovalOperation::TAX_REGISTER_SWITCH, $by, $asked,
                legalEntityId: $legalEntityId,
                jurisdictionId: $jurisdictionId,
                subjectType: match (true) {
                    $legalEntityId !== null => LegalEntity::class,
                    $jurisdictionId !== null => Jurisdiction::class,
                    default => null,
                },
                subjectId: $legalEntityId ?? $jurisdictionId,
            );
        });
    }

    /** @return Collection<int, Approval> what waits for the parts this reader's scope reaches, the latest first */
    public static function waiting(): Collection
    {
        return Approval::query()->pending()->forOperation(ApprovalOperation::TAX_REGISTER_SWITCH)
            ->with('requester:id,name')->orderByDesc('id')->get();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    /** Whoever agrees is asked what whoever asked was: they have to be able to see what stays owed. */
    public function objections(Approval $request, User $by, string $decision): array
    {
        $asked = (array) $request->payload;
        [$module, $entity, $place] = self::placeOf($asked);

        return match (true) {
            $decision !== Approval::APPROVED => [],
            CapabilitySwitches::decidedAt($module, $entity, $place) !== $asked['from'] => [WaitingChange::MOVED_SINCE],
            default => $this->switches->problemsWith($module, $asked['to'], $by, $entity, $place, $asked['reason']),
        };
    }

    /** It is written as decided by whoever asked, whose reason it is, and the trail says who agreed. */
    public function decided(Approval $decided, User $by): void
    {
        if (! $decided->isApproved()) {
            return;
        }

        $asked = (array) $decided->payload;
        [$module, $entity, $place] = self::placeOf($asked);
        $problems = $this->switches->decide(
            $module, $asked['to'], $decided->requester ?? $by, $entity, $place, $asked['reason'], $asked['stops_estimates'] === true, agreedBy: $by,
        );

        if ($problems !== []) {
            // It was asked a moment ago, so this is a fault and the yes is not kept either.
            throw new LogicException('An approved switch of a register was not written: '.implode(', ', $problems));
        }

        $this->gate->consume(ApprovalOperation::TAX_REGISTER_SWITCH, (int) $decided->id, $by, $asked, 'legal_module:'.$module);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{0: string, 1: ?int, 2: ?int} which part, and for whom
     */
    private static function placeOf(array $asked): array
    {
        return [
            (string) $asked['module'],
            $asked['legal_entity_id'] === null ? null : (int) $asked['legal_entity_id'],
            $asked['jurisdiction_id'] === null ? null : (int) $asked['jurisdiction_id'],
        ];
    }
}
