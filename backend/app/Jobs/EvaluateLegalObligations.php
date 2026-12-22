<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\CrossBorderReview;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Tax\TaxStanding;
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
 */
class EvaluateLegalObligations implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** An estate with many packs and rules takes a while; an entity with none takes no time at all. */
    public int $timeout = 300;

    public function __construct(
        public readonly int $legalEntityId,
        public readonly ?string $asOf = null,
    ) {
        $this->onQueue('default');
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
    ): void {
        // The queue runs as nobody, so the entity this job was given could not be read at all under
        // the scope. Lifted around the lookup only; the engine lifts again around its own walk, and
        // `LegalEntityScopeOptOutTest` holds both sites to naming the one entity they were handed.
        $entity = $context->runUnscoped(fn () => LegalEntity::query()->find($this->legalEntityId));

        if (! $entity instanceof LegalEntity) {
            return;
        }

        if ($entity->isPlanned()) {
            // §9's obligations are things a legal person owes. A planned entity is not yet a legal
            // person, and an obligation recorded against one would be counted in the Control Tower's
            // denominator for a company nobody has formed.
            return;
        }

        $run = $context->runUnscoped(fn (): LegalMonitoringRun => $runs->begin(
            $entity, LegalMonitoringRun::RE_EVALUATION, $this->slot(), LegalMonitoringRun::BY_SCHEDULE,
        ));

        $summary = $engine->evaluateEntity(
            $entity,
            $this->asOf === null ? null : CarbonImmutable::parse($this->asOf),
        );

        $context->runUnscoped(fn () => $runs->finish($run, $summary['recorded'] + $summary['refreshed'] + $summary['judged_again'], []));

        // The day the engine worked to, which is the entity's own and not the server's.
        $today = CarbonImmutable::parse($summary['as_of']);

        if ($summary['declined'] !== []) {
            // Every refusal to derive is worth a line: a rule stating no period, a fiscal year for an
            // entity whose year nobody recorded. These are the gaps a curator can close, and an
            // engine that swallowed them would look like one with full coverage.
            Log::info('legal.obligations_declined', [
                'legal_entity_id' => $entity->id,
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
                'legal_entity_id' => $entity->id,
                'as_of' => $summary['as_of'],
                'incomplete' => $summary['incomplete'],
            ]);
        }

        Log::info('legal.obligations_evaluated', [
            'legal_entity_id' => $entity->id,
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
            // Where a supply is taxed and what a presence abroad amounts to, asked again under
            // today's rules. An answer that has not moved is not written twice, and a run for a past
            // period does not replace the answers that stand today.
            'cross_border_answers_changed' => $this->asOf === null ? $crossBorder->again($entity, $today) : 0,
            // The same for residence, nexus and treaty claims. One that has moved has no conclusion
            // on it any more, and whoever concluded has to look again.
            'tax_standing_answers_changed' => $this->asOf === null
                ? $context->runUnscoped(static fn (): int => $standing->again($entity, $today))
                : 0,
        ]);
    }

    /** An evaluation that was cut off is on record as one, for whoever asks why a status is old. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runUnscoped(function (): void {
            $run = LegalMonitoringRun::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->where('subject', LegalMonitoringRun::RE_EVALUATION)
                ->where('slot', $this->slot())
                ->where('state', LegalMonitoringRun::RUNNING)
                ->first();

            if ($run instanceof LegalMonitoringRun) {
                app(MonitoringRuns::class)->fail($run);
            }
        });
    }

    private function slot(): string
    {
        return 'day:'.($this->asOf ?? CarbonImmutable::now()->toDateString());
    }
}
