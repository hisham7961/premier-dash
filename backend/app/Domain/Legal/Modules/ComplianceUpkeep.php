<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Modules\Records\RecordClock;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Legal\Modules\Records\RecordRetention;
use App\Domain\Legal\Modules\Requirements\RequirementDerivation;
use App\Domain\Legal\Modules\Workflows\ComplianceWorkflows;
use App\Models\ComplianceRecord;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What time alone changes in one entity's registers, once a day.
 *
 * Erasing comes first and is owed for every entity, a dissolved or a planned one included: a person
 * whose data is past its last day is not concerned with the state of the business holding it. The
 * rest is for a business that exists, because no law reaches one that does not, and for which the
 * registers are turned on.
 */
final readonly class ComplianceUpkeep
{
    public function __construct(
        private RecordRetention $retention,
        private ComplianceWorkflows $workflows,
        private RecordClock $clock,
        private RequirementDerivation $derivation,
        private CapabilityStates $parts,
    ) {}

    /** @return array{erased: array{records: int, notices: int, drafts: int}, runs_opened: int, clocks_moved: int, requirements: array<string, int>|null} */
    public function of(LegalEntity $entity, ?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone((new EntityClock)->zoneOf($entity)['zone'])->startOfDay();

        $erased = $this->retention->eraseWhatIsPast($entity, $today);

        if (! $entity->isRegisteredAndLive() || ! $this->isKept((int) $entity->id)) {
            return ['erased' => $erased, 'runs_opened' => 0, 'clocks_moved' => 0, 'requirements' => null];
        }

        return [
            'erased' => $erased,
            'runs_opened' => $this->workflows->openWhatIsDue($entity, $today),
            'clocks_moved' => $this->clocks($entity),
            'requirements' => $this->derivation->refresh($entity, null, CarbonImmutable::parse($today->toDateString())),
        ];
    }

    private function isKept(int $entityId): bool
    {
        return array_filter(ComplianceModule::WORKSPACES, fn (string $page): bool => $this->parts->isOn($page, $entityId)) !== [];
    }

    /** A rule approved this week can date an incident of last week. */
    private function clocks(LegalEntity $entity): int
    {
        $timed = array_keys(array_filter(RecordKindRegistry::all(), static fn (RecordKind $kind): bool => $kind->clock !== null));
        $moved = 0;

        ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->live()
            ->whereIn('kind', $timed)
            ->whereNotNull('known_at')
            ->select('id')
            ->orderBy('id')
            ->pluck('id')
            // One at a time, because each walks its own countries.
            ->each(function (int $id) use (&$moved): void {
                $record = ComplianceRecord::query()->find($id);
                $moved += $record !== null && $this->clock->refresh($record) ? 1 : 0;
            });

        return $moved;
    }
}
