<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\RecordPage;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringFinding;
use App\Models\LegalMonitoringRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One subject, looked at once for one entity in one turn, with a record of what was and was not seen.
 *
 * The record is the point. A pass that finds nothing leaves the same row as one that finds something,
 * naming the companies whose books it read, the ones it left out and why, and what it could not look
 * at, so silence can be told from work that was never done.
 */
final class MonitoringPass
{
    /** How far back to go for the last look that could say whether something was already there. */
    private const LOOK_BACK = 10;

    public function __construct(
        private readonly MonitoringRuns $runs,
        private readonly Watchers $watchers,
        private readonly PaidResearch $research,
        private readonly EntityClock $clock,
    ) {}

    /**
     * @param  array{read: list<int>, left_out: list<array{company_id: int, why: string}>}  $companies
     * @return LegalMonitoringRun|null null where this turn was already taken
     */
    public function look(LegalEntity $entity, string $subject, WatchTurn $turn, array $companies): ?LegalMonitoringRun
    {
        $run = $this->runs->claim($entity, $subject, $turn->slot, LegalMonitoringRun::BY_SCHEDULE);

        if (! $run instanceof LegalMonitoringRun) {
            return null;
        }

        try {
            $today = $this->clock->today($entity);
            $earlier = $this->finishedBefore($run);
            $at = new Look(
                $entity,
                $companies['read'],
                $today->toDateString(),
                $turn->from,
                $turn->to,
                $earlier === [] ? null : CarbonImmutable::instance($earlier[0]->started_at)->setTimezone($today->getTimezone()),
            );

            $seen = $this->watchers->for($subject)->look($at);
            $research = $subject === MonitoringSubjects::REGULATORY_CHANGES
                ? $this->research->during($at)
                : (PaidResearch::isOn() ? LegalMonitoringRun::RESEARCH_NOT_NEEDED : LegalMonitoringRun::RESEARCH_OFF);

            DB::transaction(function () use ($run, $at, $seen, $companies, $earlier, $research): void {
                // An earlier attempt at this turn that was cut off may have written some of them.
                $run->findings()->delete();

                foreach ($seen->found() as $sighting) {
                    $this->keep($run, $sighting, $earlier);
                }

                $run->forceFill([
                    'company_ids' => $companies['read'],
                    'read_own_entries' => $at->readsOwnEntries(),
                    'left_out' => $companies['left_out'],
                    'not_looked' => $seen->notLooked(),
                ]);

                $this->runs->finish($run, count($seen->found()), [], $research);
            });
        } catch (Throwable $e) {
            $this->runs->fail($run);

            throw $e;
        }

        return $run;
    }

    /** @param  list<LegalMonitoringRun>  $earlier */
    private function keep(LegalMonitoringRun $run, Sighting $sighting, array $earlier): void
    {
        $known = $sighting->lasts ? $this->alreadyThere($sighting, $earlier) : [];
        $fresh = array_filter($sighting->about, static fn (array $record): bool => ! in_array(self::named($record), $known, true));

        LegalMonitoringFinding::query()->create([
            'legal_monitoring_run_id' => $run->id,
            'legal_entity_id' => $run->legal_entity_id,
            'company_id' => $sighting->companyId,
            'subject' => $run->subject,
            'code' => $sighting->code,
            'how_many' => $sighting->count(),
            'how_many_new' => $known === [] ? $sighting->count() : count($fresh),
            'about' => array_slice($sighting->about, 0, Sighting::LISTED),
            'needs' => $sighting->needs,
            'needs_companies' => $sighting->needsCompanies,
            'link' => RecordPage::of($sighting->link, (int) $run->legal_entity_id),
        ]);
    }

    /**
     * What of this the last look that could tell had seen already.
     *
     * A look that could not read this company's records proves nothing either way, so it is passed
     * over and the one before it is asked.
     *
     * @param  list<LegalMonitoringRun>  $earlier
     * @return list<string>
     */
    private function alreadyThere(Sighting $sighting, array $earlier): array
    {
        foreach ($earlier as $run) {
            $finding = $run->findings->first(static fn (LegalMonitoringFinding $was): bool => $was->code === $sighting->code
                && $was->company_id === $sighting->companyId);

            if ($finding instanceof LegalMonitoringFinding) {
                return array_map(self::named(...), $finding->about);
            }

            $blind = array_filter($run->not_looked, static fn (array $gap): bool => $gap['company_id'] === null
                || $gap['company_id'] === $sighting->companyId);

            if ($blind === []) {
                return [];
            }
        }

        return [];
    }

    /** @return list<LegalMonitoringRun> the latest first */
    private function finishedBefore(LegalMonitoringRun $run): array
    {
        return LegalMonitoringRun::query()
            ->where('legal_entity_id', $run->legal_entity_id)
            ->where('subject', $run->subject)
            ->where('state', LegalMonitoringRun::FINISHED)
            ->where('id', '!=', $run->id)
            ->with('findings')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(self::LOOK_BACK)
            ->get()
            ->all();
    }

    /** @param  array{kind: string, id: int|string}  $record */
    private static function named(array $record): string
    {
        return $record['kind'].':'.$record['id'];
    }
}
