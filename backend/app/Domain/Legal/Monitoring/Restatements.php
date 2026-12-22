<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Access\AuditLogger;
use App\Models\LegalAuditPeriod;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRestatement;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What was already settled under a version of a rule that another version now governs.
 *
 * A rule corrected backwards in time does not reach back and change a return that was filed. The
 * return stays as filed, naming the version it was filed under, and a question is raised beside it.
 */
final readonly class Restatements
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * For a caller that already holds the entity and has lifted the scope around this one.
     *
     * @return list<int> the ids of what was raised now
     */
    public function noticeFor(LegalEntity $entity, LegalRuleVersion $now): array
    {
        $earlier = LegalRuleVersion::query()
            ->where('legal_rule_id', $now->legal_rule_id)
            ->whereKeyNot($now->id)
            ->whereIn('status', LegalRuleVersion::READABLE)
            ->get()
            ->reject(static fn (LegalRuleVersion $version): bool => $version->saysTheSameAs($now))
            ->keyBy('id');

        if ($earlier->isEmpty() || $now->effective_from === null) {
            return [];
        }

        $from = $now->effective_from->toDateString();
        $to = $now->effective_to?->toDateString();
        $found = [];

        $filed = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('determined_rule_version_id', $earlier->modelKeys())
            ->whereIn('lifecycle_state', LegalObligation::FILED_STATES)
            ->whereNotNull('period_end')
            ->whereDate('period_end', '>=', $from)
            ->when($to !== null, fn ($q) => $q->whereDate('period_start', '<=', $to))
            ->get(['id', 'determined_rule_version_id', 'period_key']);

        foreach ($filed as $duty) {
            $found[] = [LegalRestatement::OBLIGATION, (int) $duty->id, (int) $duty->determined_rule_version_id, (string) $duty->period_key];
        }

        $swept = LegalAuditPeriod::query()
            ->where('legal_entity_id', $entity->id)
            ->where('state', LegalAuditPeriod::EXAMINED)
            ->whereDate('period_end', '>=', $from)
            ->when($to !== null, fn ($q) => $q->whereDate('period_start', '<=', $to))
            ->get(['id', 'rule_version_ids', 'period_key']);

        foreach ($swept as $period) {
            foreach (array_intersect(array_map(intval(...), $period->rule_version_ids ?? []), $earlier->modelKeys()) as $was) {
                $found[] = [LegalRestatement::AUDIT_PERIOD, (int) $period->id, $was, (string) $period->period_key];
            }
        }

        return $this->write($entity, $now, $found);
    }

    /** @return array{0: ?LegalRestatement, 1: list<string>} */
    public function answer(LegalRestatement $row, User $by, string $answer, string $note): array
    {
        if (! in_array($answer, LegalRestatement::ANSWERS, true)) {
            return [null, ['unknown:answer']];
        }

        if (trim($note) === '') {
            return [null, ['missing:reason']];
        }

        if ($row->state !== LegalRestatement::OPEN) {
            return [null, ['already:'.$row->state]];
        }

        $row->forceFill([
            'state' => $answer,
            'reviewed_by' => $by->id,
            'reviewed_at' => CarbonImmutable::now(),
            'review_note' => trim($note),
        ])->save();

        $this->audit->log('legal.restatement.answered', $row, ['state' => ['from' => LegalRestatement::OPEN, 'to' => $answer]], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'subject_type' => $row->subject_type,
            'subject_id' => (int) $row->subject_id,
            'note' => trim($note),
        ], $by);

        return [$row, []];
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3: string}>  $found
     * @return list<int>
     */
    private function write(LegalEntity $entity, LegalRuleVersion $now, array $found): array
    {
        $raised = [];

        foreach ($found as [$type, $id, $was, $period]) {
            $row = LegalRestatement::query()->createOrFirst([
                'subject_type' => $type,
                'subject_id' => $id,
                'was_under_version_id' => $was,
                'now_under_version_id' => $now->id,
            ], [
                'legal_entity_id' => $entity->id,
                'period_key' => $period === '' ? null : $period,
                'noticed_at' => CarbonImmutable::now(),
                'state' => LegalRestatement::OPEN,
            ]);

            if ($row->wasRecentlyCreated) {
                $raised[] = (int) $row->id;
            }
        }

        return $raised;
    }
}
