<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Legal\Modules\Records\RecordPosition;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Modules\Sanctions\ListedParties;
use App\Models\ComplianceControlException;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;
use App\Models\SanctionsPotentialMatch;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * How many requirements of each status and how many entries each module holds, and what in it waits
 * for a person, counted once for all of them. Counts and never names: which entry ran out is on the
 * module's own page.
 */
final class ModuleStanding
{
    /** What a register nobody has written in holds. Entries that have ended are kept, and counted apart. */
    public const NONE = ['live' => 0, 'expired' => 0, 'expiring' => 0, 'not_counted' => 0, 'ended' => 0];

    /**
     * @param  list<string>  $modules
     * @return array<string, array{requirements: array<string, int>, entries: array{live: int, expired: int, expiring: int, not_counted: int, ended: int}, waiting: array{names: int, listed: int, faults: int}}>
     */
    public static function of(LegalEntity $entity, array $modules): array
    {
        $standing = array_fill_keys($modules, [
            'requirements' => array_fill_keys(RequirementVocabulary::STATUSES, 0),
            'entries' => self::NONE,
            'waiting' => ['names' => 0, 'listed' => 0, 'faults' => 0],
        ]);

        $requirements = ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('module_key', $modules)
            ->current()
            ->selectRaw('module_key, status, count(*) as n')
            ->groupBy('module_key', 'status')
            ->toBase()
            ->get();

        foreach ($requirements as $row) {
            $standing[$row->module_key]['requirements'][$row->status] = (int) $row->n;
        }

        foreach (self::entries($entity, $modules) as [$module, , $counts]) {
            foreach ($counts as $name => $n) {
                $standing[$module]['entries'][$name] += $n;
            }
        }

        if (isset($standing['sanctions_screening'])) {
            $standing['sanctions_screening']['waiting']['names'] = SanctionsPotentialMatch::query()
                ->where('legal_entity_id', $entity->id)->pending()->count();
            // Parties and not decisions: one party can stand on several lists.
            $standing['sanctions_screening']['waiting']['listed'] = (new ListedParties)->countIn((int) $entity->id);
        }

        if (isset($standing['internal_controls'])) {
            $standing['internal_controls']['waiting']['faults'] = ComplianceControlException::query()
                ->where('legal_entity_id', $entity->id)->stillOpen()->count();
        }

        return $standing;
    }

    /**
     * What each register of these modules holds.
     *
     * @param  list<string>  $modules
     * @return array<string, array{0: string, 1: string, 2: array{live: int, expired: int, expiring: int, not_counted: int, ended: int}}> By kind.
     */
    public static function entries(LegalEntity $entity, array $modules): array
    {
        $today = (new EntityClock)->today($entity);
        $notCounted = self::notCounted($entity, $modules);
        $live = 'status in ('.implode(', ', array_fill(0, count(RecordVocabulary::LIVE), '?')).')';

        return ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('module_key', $modules)
            ->selectRaw("module_key, kind, count(*) filter (where {$live}) as live, count(*) filter (where not {$live}) as ended,"
                ." count(*) filter (where {$live} and ends_on < ?) as expired, count(*) filter (where {$live} and ends_on between ? and ?) as expiring", [
                    ...RecordVocabulary::LIVE, ...RecordVocabulary::LIVE,
                    ...RecordVocabulary::LIVE, $today->toDateString(),
                    ...RecordVocabulary::LIVE, $today->toDateString(), $today->addDays(RecordVocabulary::WARNING_DAYS)->toDateString(),
                ])
            ->groupBy('module_key', 'kind')
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [$row->kind => [
                $row->module_key,
                $row->kind,
                [
                    'live' => (int) $row->live, 'expired' => (int) $row->expired, 'expiring' => (int) $row->expiring,
                    'not_counted' => $notCounted[$row->kind] ?? 0, 'ended' => (int) $row->ended,
                ],
            ]])
            ->all();
    }

    /**
     * Entries nobody has approved, or confirmed where a machine read them. Read one by one and not
     * counted in SQL, because an approval stops covering an entry that was changed after it.
     *
     * @param  list<string>  $modules
     * @return array<string, int> By kind.
     */
    private static function notCounted(LegalEntity $entity, array $modules): array
    {
        $today = (new EntityClock)->today($entity);

        return ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('module_key', $modules)
            ->whereIn('status', RecordVocabulary::LIVE)
            ->where(static fn (Builder $either): Builder => $either
                ->whereIn('kind', RecordKindRegistry::decided())
                ->orWhere(static fn (Builder $read): Builder => $read->where('provenance', RecordVocabulary::EXTRACTED)->whereNull('confirmed_at')))
            ->with(['approval', 'amounts', 'links'])
            ->get()
            ->filter(static fn (ComplianceRecord $record): bool => RecordPosition::of($record, $today)->standing === RecordVocabulary::STANDING_NOT_COUNTED)
            ->countBy('kind')
            ->all();
    }
}
