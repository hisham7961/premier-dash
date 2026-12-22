<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;

/**
 * How many requirements of each status and how many entries each module holds, counted once for
 * all of them. Counts and never names: which entry ran out is on the module's own page.
 */
final class ModuleStanding
{
    /** What a register nobody has written in holds. Entries that have ended are kept, and counted apart. */
    public const NONE = ['live' => 0, 'expired' => 0, 'expiring' => 0, 'ended' => 0];

    /**
     * @param  list<string>  $modules
     * @return array<string, array{requirements: array<string, int>, entries: array{live: int, expired: int, expiring: int, ended: int}}>
     */
    public static function of(LegalEntity $entity, array $modules): array
    {
        $standing = array_fill_keys($modules, [
            'requirements' => array_fill_keys(RequirementVocabulary::STATUSES, 0),
            'entries' => self::NONE,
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

        return $standing;
    }

    /**
     * What each register of these modules holds.
     *
     * @param  list<string>  $modules
     * @return array<string, array{0: string, 1: string, 2: array{live: int, expired: int, expiring: int, ended: int}}> By kind.
     */
    public static function entries(LegalEntity $entity, array $modules): array
    {
        $today = BusinessTime::today();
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
                ['live' => (int) $row->live, 'expired' => (int) $row->expired, 'expiring' => (int) $row->expiring, 'ended' => (int) $row->ended],
            ]])
            ->all();
    }
}
