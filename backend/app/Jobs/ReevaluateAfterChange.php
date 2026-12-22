<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Work out again what one entity owes, because something recorded about it changed.
 *
 * The change is the record of it: which one asked, when it was answered, and what came of it. A
 * change already answered is not answered twice, so delivering this again does nothing. Several
 * changes made together are answered by the first of them to run, and each says which that was.
 *
 * Nothing is carried from the moment of the change. The entity, its companies and its facts are all
 * read again here, so a link taken back in between is already gone.
 */
class ReevaluateAfterChange implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** The word the obligation's own history gives for this, where it keeps one. */
    public const CAUSE = 'fact_change';

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $legalEntityId,
        public readonly int $changeId,
    ) {
        $this->onQueue('default');
    }

    /**
     * Ask, where something written about the entity is still unanswered.
     *
     * Called once a request or an import has written everything it is going to. Asking again about
     * the same change asks nothing.
     */
    public static function ask(int $legalEntityId): void
    {
        $change = LegalEntityChange::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('material', true)
            ->whereNull('evaluated_at')
            ->max('id');

        if ($change !== null) {
            self::dispatch($legalEntityId, (int) $change)->afterCommit();
        }
    }

    public function uniqueId(): string
    {
        return 'legal-entity-change:'.$this->changeId;
    }

    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(LegalEntityContext $context, ObligationEngine $engine): void
    {
        $context->runUnscoped(function () use ($engine): void {
            $change = LegalEntityChange::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->whereKey($this->changeId)
                ->whereNull('evaluated_at')
                ->first();
            $entity = LegalEntity::query()->find($this->legalEntityId);

            if (! $change instanceof LegalEntityChange || ! $entity instanceof LegalEntity || $entity->isPlanned()) {
                return;
            }

            // Before the walk: a change recorded while it runs was not seen by it and asks again.
            $seen = LegalEntityChange::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->where('material', true)
                ->whereNull('evaluated_at')
                ->pluck('id')
                ->all();

            $found = $engine->evaluateEntity($entity, null, self::CAUSE);

            LegalEntityChange::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->whereIn('id', $seen)
                ->whereNull('evaluated_at')
                ->update([
                    'evaluated_at' => CarbonImmutable::now(),
                    'evaluation' => json_encode([
                        'as_of' => $found['as_of'],
                        'because_of' => $this->changeId,
                        'considered' => $found['considered'],
                        'recorded' => $found['recorded'],
                        'refreshed' => $found['refreshed'],
                        'unchanged' => $found['unchanged'],
                        'declined' => count($found['declined']),
                        'complete' => $found['complete'],
                    ], JSON_THROW_ON_ERROR),
                ]);
        });
    }
}
