<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\CrossBorderReview;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Obligations\EarlierPeriods;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Tax\TaxStanding;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Work out what one legal entity owes, on a schedule.
 *
 * One entity per job, deliberately. An entity's evaluation walks its jurisdictions, their packs and
 * every rule in them, and a single job for the whole estate would be one timeout away from leaving
 * half the estate evaluated against this week's law and half against last week's. One per entity
 * means a failure is one entity's, and the next run picks it up.
 *
 * `$tries = 1`, like {@see CheckLegalSource}. A re-run is free — the engine writes nothing when
 * nothing has changed — so a retry buys nothing a scheduled run would not do anyway, and a retried
 * job competing with the next scheduled one is how the same obligation gets written twice in a
 * second.
 *
 * `ShouldBeUnique` on the entity and date, because the schedule and a manual run can coincide.
 * The unique index underneath makes a double write impossible rather than merely unlikely, but two
 * jobs racing would still have one of them throwing where nothing is wrong.
 *
 * The night's own pass takes its turn before it works, so a schedule that fires twice does the work
 * once. Somebody who asks for it, naming an entity or a day, is answered whether or not the turn was
 * taken.
 */
class EvaluateLegalObligations implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Its turn is taken before the work. What broke is on the run, and the next night follows. */
    public array $backoff = [];

    /** An estate with many packs and rules takes a while; an entity with none takes no time at all. */
    public int $timeout = 300;

    /**
     * Whether it takes the day's turn, and stops where that was taken.
     *
     * With a default of its own, so that one queued by the release before this can still be read.
     */
    public bool $takesItsTurn = false;

    public function __construct(
        public readonly int $legalEntityId,
        public readonly ?string $asOf = null,
        bool $takesItsTurn = false,
    ) {
        $this->takesItsTurn = $takesItsTurn;
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-obligations:'.$this->legalEntityId.':'.($this->asOf ?? 'today');
    }

    /**
     * Shorter than `$timeout` would suggest, and on purpose.
     *
     * A lock outliving the job blocks the next scheduled run for this entity, silently, because a
     * dropped unique lock looks exactly like a job that was never queued.
     */
    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(
        ObligationEngine $engine,
        LegalEntityContext $context,
        MonitoringRuns $runs,
        CrossBorderReview $crossBorder,
        TaxStanding $standing,
        LicenceRenewals $renewals,
        EarlierPeriods $earlier,
    ): void {
        // The queue runs as nobody, so the job says whose records it may read: this entity's, and no
        // other's, for as long as it runs.
        $summary = $context->runOnly($this->legalEntityId, function () use ($engine, $runs, $crossBorder, $standing, $renewals, $earlier): ?array {
            $entity = LegalEntity::query()->find($this->legalEntityId);

            // A planned entity is not yet a legal person and owes nothing. An obligation recorded
            // against one would be counted for a company nobody has formed.
            if (! $entity instanceof LegalEntity || $entity->isPlanned()) {
                return null;
            }

            $run = $this->takesItsTurn
                ? $runs->claim($entity, LegalMonitoringRun::RE_EVALUATION, $this->slot($entity), LegalMonitoringRun::BY_SCHEDULE)
                : $runs->begin($entity, LegalMonitoringRun::RE_EVALUATION, $this->slot($entity), LegalMonitoringRun::BY_SCHEDULE);

            if (! $run instanceof LegalMonitoringRun) {
                return null;
            }

            $summary = $engine->evaluateEntity($entity, $this->asOf === null ? null : CarbonImmutable::parse($this->asOf));
            $run->forceFill(['not_looked' => NotWorkedOut::in($summary)]);
            $runs->finish($run, $summary['recorded'] + $summary['refreshed'] + $summary['judged_again'], []);

            // Where a supply is taxed, what a presence abroad amounts to, and residence, nexus and
            // treaty claims: asked again as the rules and records stand on the day the engine worked
            // to. An answer that has not moved is not written twice, one that has moved has no
            // conclusion on it any more, and a run for a past period replaces nothing that stands today.
            $today = CarbonImmutable::parse($summary['as_of']);

            // A licence whose renewal a rule dates now has no second duty beside that one.
            if ($this->asOf === null) {
                $renewals->bringUpToDate($entity);

                // Periods that were over before anybody looked are asked for once, in a job of their own.
                if ($earlier->isDue($entity)) {
                    LookBackAtDuties::dispatch($this->legalEntityId);
                }
            }

            return [
                ...$summary,
                'cross_border_answers_changed' => $this->asOf === null ? $crossBorder->again($entity, $today) : 0,
                'tax_standing_answers_changed' => $this->asOf === null ? $standing->again($entity, $today) : 0,
            ];
        });

        if ($summary === null) {
            return;
        }

        if ($summary['declined'] !== []) {
            // Every refusal to derive is worth a line: a rule stating no period, a fiscal year for an
            // entity whose year nobody recorded. These are the gaps a curator can close, and an
            // engine that swallowed them would look like one with full coverage.
            Log::info('legal.obligations_declined', [
                'legal_entity_id' => $this->legalEntityId,
                'as_of' => $summary['as_of'],
                'declined' => $summary['declined'],
            ]);
        }

        if ($summary['incomplete'] !== []) {
            // A rule that could not be run at all, which is a different thing from a rule that
            // declined to produce an obligation: its obligation **is** recorded, as unknown, so a
            // curator has something to open — and this line is how they learn the rule needs
            // repairing. A warning rather than info, because what is wrong is a stored rule and not
            // a gap in somebody's facts.
            //
            // The exception's class travels; its message does not. A message names the validation
            // problems and a future one could quote a value, and a log is the last place to find
            // that out.
            Log::warning('legal.obligations_incomplete', [
                'legal_entity_id' => $this->legalEntityId,
                'as_of' => $summary['as_of'],
                'incomplete' => $summary['incomplete'],
            ]);
        }

        Log::info('legal.obligations_evaluated', [
            'legal_entity_id' => $this->legalEntityId,
            'as_of' => $summary['as_of'],
            'considered' => $summary['considered'],
            'recorded' => $summary['recorded'],
            'refreshed' => $summary['refreshed'],
            'unchanged' => $summary['unchanged'],
            'left_as_filed' => $summary['left_as_filed'],
            'judged_again' => $summary['judged_again'],
            // Stated on every line, not only on the bad ones: a reader scanning these is asking
            // whether this entity's position is fully known, and a flag that appears only when the
            // answer is no is a flag that has to be noticed to be read.
            'complete' => $summary['complete'],
            'cross_border_answers_changed' => $summary['cross_border_answers_changed'],
            'tax_standing_answers_changed' => $summary['tax_standing_answers_changed'],
        ]);
    }

    /** An evaluation that was cut off is on record as one, for whoever asks why a status is old. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            $entity = LegalEntity::query()->find($this->legalEntityId);
            $run = $entity === null ? null : LegalMonitoringRun::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->where('subject', LegalMonitoringRun::RE_EVALUATION)
                ->where('slot', $this->slot($entity))
                ->where('state', LegalMonitoringRun::RUNNING)
                ->first();

            if ($run instanceof LegalMonitoringRun) {
                app(MonitoringRuns::class)->fail($run);
            }
        });
    }

    /** The day it is for the entity, which is the day the engine works to. */
    private function slot(LegalEntity $entity): string
    {
        return 'day:'.($this->asOf ?? (new EntityClock)->today($entity)->toDateString());
    }
}
