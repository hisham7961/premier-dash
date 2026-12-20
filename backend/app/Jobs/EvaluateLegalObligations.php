<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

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

    public function handle(ObligationEngine $engine, LegalEntityContext $context): void
    {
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

        $summary = $engine->evaluateEntity(
            $entity,
            $this->asOf === null ? null : CarbonImmutable::parse($this->asOf),
        );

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

        Log::info('legal.obligations_evaluated', [
            'legal_entity_id' => $entity->id,
            'as_of' => $summary['as_of'],
            'considered' => $summary['considered'],
            'recorded' => $summary['recorded'],
            'refreshed' => $summary['refreshed'],
            'unchanged' => $summary['unchanged'],
            'left_as_filed' => $summary['left_as_filed'],
        ]);
    }
}
