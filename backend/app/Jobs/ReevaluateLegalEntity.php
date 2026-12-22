<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Monitoring\Restatements;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalRuleVersion;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Work out again what one entity owes, because a rule, a source or a fact behind it moved.
 *
 * What it changed is in the obligation's own history, with the cause. What was already filed is not
 * touched: where another version now governs its dates, a question is raised beside it instead.
 */
class ReevaluateLegalEntity implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Its turn is taken before the work. What broke is on the run, and the nightly evaluation follows. */
    public array $backoff = [];

    public int $timeout = 300;

    /** @param  string  $slot  the event it answers, so that being asked twice is answered once */
    public function __construct(
        public readonly int $legalEntityId,
        public readonly string $cause,
        public readonly string $slot,
        public readonly ?int $ruleVersionId = null,
        public readonly ?int $changeId = null,
        public readonly ?int $askedBy = null,
    ) {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-re-evaluation:'.$this->legalEntityId.':'.$this->slot;
    }

    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(LegalEntityContext $context, ObligationEngine $engine, MonitoringRuns $runs, Restatements $restatements): void
    {
        $context->runOnly($this->legalEntityId, function () use ($engine, $runs, $restatements): void {
            $entity = LegalEntity::query()->find($this->legalEntityId);

            if (! $entity instanceof LegalEntity || $entity->isPlanned()) {
                return;
            }

            $run = $runs->claim($entity, LegalMonitoringRun::RE_EVALUATION, $this->slot, $this->cause, [
                'legal_rule_version_id' => $this->ruleVersionId,
                'legal_source_change_id' => $this->changeId,
                'asked_by' => $this->askedBy,
            ]);

            if (! $run instanceof LegalMonitoringRun) {
                return;
            }

            try {
                $before = LegalObligationEvaluation::latestFor($entity);

                $summary = $engine->evaluateEntity($entity, null, match ($this->cause) {
                    LegalMonitoringRun::BY_FACT => LegalObligationEvaluation::FACT_CHANGE,
                    LegalMonitoringRun::BY_DAYS_OFF => LegalObligationEvaluation::DAYS_OFF_CHANGE,
                    default => LegalObligationEvaluation::RULE_CHANGE,
                });
                $run->forceFill(['not_looked' => NotWorkedOut::in($summary)]);

                $touched = LegalObligationEvaluation::dutiesMovedSince($entity, $before);

                $rule = $this->ruleVersionId === null ? null : LegalRuleVersion::query()->find($this->ruleVersionId);

                if ($rule instanceof LegalRuleVersion && $rule->isReadable()) {
                    foreach ($restatements->noticeFor($entity, $rule) as $id) {
                        $touched[] = ['kind' => 'legal_restatement', 'id' => $id];
                    }
                }

                $runs->finish($run, count($touched), $touched);
            } catch (Throwable $e) {
                $runs->fail($run);

                throw $e;
            }
        });
    }

    /** A worker that was killed never reached the catch above, so the record is closed here. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            $run = LegalMonitoringRun::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->where('subject', LegalMonitoringRun::RE_EVALUATION)
                ->where('slot', $this->slot)
                ->where('state', LegalMonitoringRun::RUNNING)
                ->first();

            if ($run instanceof LegalMonitoringRun) {
                app(MonitoringRuns::class)->fail($run);
            }
        });
    }
}
