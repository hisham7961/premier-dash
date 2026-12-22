<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligationEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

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
class ReevaluateAfterChange implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Its turn is taken before the work. What broke is on the run, and the nightly evaluation follows. */
    public array $backoff = [];

    public int $timeout = 300;

    public function __construct(
        public readonly int $legalEntityId,
        public readonly int $changeId,
    ) {
        $this->onQueue('legal');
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

    public function handle(LegalEntityContext $context, ObligationEngine $engine, MonitoringRuns $runs): void
    {
        // On nobody's behalf, and held to this one entity from the first line.
        $context->runOnly($this->legalEntityId, function () use ($engine, $runs): void {
            $change = LegalEntityChange::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->whereKey($this->changeId)
                ->whereNull('evaluated_at')
                ->first();
            $entity = LegalEntity::query()->find($this->legalEntityId);

            if (! $change instanceof LegalEntityChange || ! $entity instanceof LegalEntity || $entity->isPlanned()) {
                return;
            }

            $runs->once(
                $entity, LegalMonitoringRun::RE_EVALUATION, $this->slot(), LegalMonitoringRun::BY_FACT, ['asked_by' => $change->recorded_by],
                fn (): array => $this->answer($entity, $engine),
            );
        });
    }

    /** A worker that was killed never came back to close its record. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, fn () => app(MonitoringRuns::class)->wasCutOff(
            $this->legalEntityId, LegalMonitoringRun::RE_EVALUATION, $this->slot(),
        ));
    }

    /** @return list<array{kind: string, id: int}> the duties it moved */
    private function answer(LegalEntity $entity, ObligationEngine $engine): array
    {
        // Before the walk: a change recorded while it runs was not seen by it and asks again.
        $seen = LegalEntityChange::query()
            ->where('legal_entity_id', $entity->id)
            ->where('material', true)
            ->whereNull('evaluated_at')
            ->pluck('id')
            ->all();
        $before = LegalObligationEvaluation::latestFor($entity);

        $found = $engine->evaluateEntity($entity, null, LegalObligationEvaluation::FACT_CHANGE);

        LegalEntityChange::query()
            ->where('legal_entity_id', $entity->id)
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

        return LegalObligationEvaluation::dutiesMovedSince($entity, $before);
    }

    private function slot(): string
    {
        return 'record:'.$this->changeId;
    }
}
