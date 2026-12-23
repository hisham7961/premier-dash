<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Models\SanctionsPotentialMatch;

/**
 * The parties of an entity that a named person confirmed to be on a sanctions list, while the mark
 * stands.
 *
 * A mark belongs to the name that was compared. It is found again wherever that name is recorded, and
 * a name nobody compared carries none, because saying it is the same party would be this platform's
 * own conclusion. A party without a mark is not thereby clear.
 *
 * Read once for each entity, so make one for an answer and let it go with it.
 */
final class ListedParties
{
    /** @var array<int, array<string, array<string, mixed>>> By entity, then by the name as names are compared. */
    private array $marks = [];

    /** @return array<string, mixed>|null */
    public function markOf(int $entityId, mixed $name): ?array
    {
        // Most entities have nobody marked, and then no name has to be reduced.
        if (! is_string($name) || trim($name) === '' || $this->standingIn($entityId) === []) {
            return null;
        }

        return $this->marks[$entityId][NameComparison::reduce($name)] ?? null;
    }

    /**
     * Those of several names that are marked, each with the name as it is written there.
     *
     * @return list<array<string, mixed>>
     */
    public function marksAmong(int $entityId, mixed $names): array
    {
        $found = [];

        foreach (is_array($names) ? $names : [$names] as $name) {
            $mark = $this->markOf($entityId, $name);

            if ($mark !== null) {
                $found[] = [...$mark, 'name' => $name];
            }
        }

        return $found;
    }

    /** How many parties of an entity stand marked. A figure for whoever may not read which. */
    public function countIn(int $entityId): int
    {
        return count($this->standingIn($entityId));
    }

    /** @return array<string, array<string, mixed>> */
    private function standingIn(int $entityId): array
    {
        if (! isset($this->marks[$entityId])) {
            $this->marks[$entityId] = [];

            $matches = SanctionsPotentialMatch::query()
                ->where('legal_entity_id', $entityId)
                ->marked()
                ->with(['run.listVersion', 'decider:id,name'])
                ->orderBy('decided_at')
                ->orderBy('id')
                ->get();

            foreach ($matches as $match) {
                $party = self::partyOf($match);
                // One party can stand on several lists. The last decision is what is shown, with the
                // risk whichever of them led to.
                $this->marks[$entityId][$party] = self::mark($match, $this->marks[$entityId][$party]['risk_id'] ?? null);
            }
        }

        return $this->marks[$entityId];
    }

    /** The party a likeness is about, as names are compared: the same whatever fact or list it came from. */
    public static function partyOf(SanctionsPotentialMatch $match): string
    {
        return NameComparison::reduce((string) $match->run?->subject_label);
    }

    /** @return array<string, mixed> */
    private static function mark(SanctionsPotentialMatch $match, ?int $riskId): array
    {
        $list = $match->run?->listVersion;

        return [
            'match_id' => (int) $match->id,
            'name_on_list' => $match->list_entry_label,
            'reference' => $match->list_entry_reference,
            'publisher' => $list?->publisher,
            'publisher_ar' => $list?->publisher_ar ?? $list?->publisher,
            'published_on' => $list?->published_at?->toDateString(),
            'confirmed_by' => $match->decider?->name,
            'confirmed_at' => $match->decided_at?->toIso8601String(),
            'risk_id' => $match->legal_risk_id === null ? $riskId : (int) $match->legal_risk_id,
        ];
    }
}
