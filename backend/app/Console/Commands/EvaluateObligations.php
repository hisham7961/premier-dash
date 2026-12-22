<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Jobs\EvaluateLegalObligations;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

/**
 * Queue an obligation evaluation for every entity the law applies to.
 *
 * The scheduled half of §9, and the twin of `premier:check-legal-sources`: this decides *which*
 * entities to look at and queues one job each; the job and the engine decide what they owe. Split
 * that way because the choice of entities is a cheap query that must run on one server, and the
 * evaluation is slow work that should not.
 *
 * `registered()` *and* `live()`, because neither is enough alone and the two read as if either were.
 * `live()` filters on status — not dissolved, not an unfinished draft — and says nothing about kind,
 * so a planned entity whose status is `active` passes it. `registered()` filters on kind and says
 * nothing about whether the company still exists. §9's obligations are owed by legal persons, so
 * both have to hold: a planned entity is a company nobody has formed, and an obligation against one
 * would sit in §4's denominator making the estate look less compliant than it is.
 *
 * Runs unscoped, which is the same decision {@see ObligationEngine}
 * makes and for the same reason: a schedule has no signed-in caller, so the scope would fail closed
 * and the command would find no entities at all — and report success having done nothing. One lift
 * around the whole choice, rather than `withoutLegalEntityScope()` per query: inside the lift the
 * scope is already gone, so the per-query opt-out would read as a second boundary where there is
 * one. `LegalEntityScopeOptOutTest` holds this site to writing nothing at all.
 */
final class EvaluateObligations extends Command
{
    protected $signature = 'premier:evaluate-obligations
        {--dry-run : List the entities that would be evaluated, and queue nothing}
        {--entity= : Evaluate one legal entity by id}
        {--as-of= : Evaluate as of a date rather than today, for a past period}
        {--again : Work it out again for every entity, even where today\'s turn was taken}';

    protected $description = 'Work out what each legal entity owes, from the rules in force and the facts on record';

    public function handle(LegalEntityContext $context): int
    {
        $asOf = $this->option('as-of');
        $asOf = is_string($asOf) && $asOf !== '' ? $asOf : null;

        $named = $this->option('entity') !== null;

        /** @var list<LegalEntity> $entities */
        $entities = $context->runUnscoped(fn (): array => $named
            ? $this->oneEntity()
            : LegalEntity::query()->registered()->live()->orderBy('id')->get()->all());

        if ($entities === []) {
            if ($named) {
                // `oneEntity()` has already said what was wrong. Exiting 0 here would report success
                // for a run that evaluated nothing, which is what a cron wrapper reads.
                return self::FAILURE;
            }

            $this->info('No legal entity is due an obligation evaluation.');

            return self::SUCCESS;
        }

        foreach ($entities as $entity) {
            if ($this->option('dry-run')) {
                $this->line(sprintf('%d  %s', $entity->id, $entity->displayName()));

                continue;
            }

            // The schedule takes the day's turn, once. Whoever names an entity or a day, or asks for
            // it again, is answered.
            EvaluateLegalObligations::dispatch((int) $entity->id, $asOf, ! $named && $asOf === null && ! $this->option('again'));
        }

        $this->info(sprintf(
            $this->option('dry-run') ? '%d legal entities would be evaluated.' : '%d legal entities queued.',
            count($entities),
        ));

        return self::SUCCESS;
    }

    /**
     * The one entity `--entity` names, or none with the reason said out loud.
     *
     * @return list<LegalEntity>
     */
    private function oneEntity(): array
    {
        $id = (int) $this->option('entity');
        $entity = LegalEntity::query()->find($id);

        if (! $entity instanceof LegalEntity) {
            $this->error('No legal entity with id '.$id.'.');

            return [];
        }

        if ($entity->isPlanned()) {
            // Named explicitly rather than skipped quietly: somebody asking for this entity by id
            // should be told why nothing happened, not left reading an empty success.
            $this->error('Legal entity '.$id.' is planned, so no obligation applies to it yet.');

            return [];
        }

        return [$entity];
    }
}
