<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The legal requirements of one entity, from the approved rules that reach it.
 *
 * Only laws are derived: a contract, a platform's rule or a policy is recorded by a person who has
 * read it. A derived requirement starts as "not assessed" and never as met. When its rule changes
 * after somebody assessed it, the conclusion is set aside for review rather than carried over, and
 * when its rule stops governing the row is retired and kept.
 */
final readonly class RequirementDerivation
{
    public function __construct(
        private ModuleRules $rules,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{applies: int, does_not_apply: int, undecided: int, added: int, changed: int, retired: int}
     */
    public function refresh(LegalEntity $entity, ?User $by = null, ?CarbonImmutable $asOf = null): array
    {
        $asOf = ($asOf ?? CarbonImmutable::now())->startOfDay();

        /** @var array<string, list<RuleAnswer>> $grouped One requirement per rule, country and record. */
        $grouped = [];

        foreach ($this->rules->answersFor($entity, $asOf) as $answer) {
            $grouped[self::keyFor($answer)][] = $answer;
        }

        $unsettled = $this->unsettled($entity, $asOf);

        return DB::transaction(function () use ($entity, $by, $asOf, $grouped, $unsettled): array {
            $held = ComplianceRequirement::query()
                ->where('legal_entity_id', $entity->id)
                ->where('origin', Words::DERIVED)
                ->lockForUpdate()
                ->get()
                ->keyBy('derived_key');

            $summary = [
                Words::APPLIES => 0, Words::DOES_NOT_APPLY => 0, Words::UNDECIDED => 0,
                'added' => 0, 'changed' => 0, 'retired' => 0,
            ];

            foreach ($grouped as $key => $answers) {
                $applicability = self::combine($answers);
                $summary[$applicability]++;

                $row = $held->get($key);
                $what = $this->write($entity, $row, $key, $answers, $applicability, $by);

                if ($what !== null) {
                    $summary[$what]++;
                }
            }

            foreach ($held as $key => $row) {
                if (! isset($grouped[$key]) && $row->retired_at === null) {
                    if (in_array((int) $row->legal_rule_id, $unsettled, true)) {
                        $summary[Words::UNDECIDED]++;
                        $summary['changed'] += $this->setAside($row, $by) ? 1 : 0;

                        continue;
                    }

                    $row->forceFill([
                        'retired_at' => now(),
                        'retired_because' => Words::RULE_NO_LONGER_GOVERNS,
                    ])->save();

                    $summary['retired']++;
                    $this->note($row, 'legal.requirement.retired', $row->status, $row->status, $by);
                }
            }

            $this->audit->log('legal.requirement.derived', $entity, [], [
                'as_of' => $asOf->toDateString(), ...$summary,
            ], $by);

            return $summary;
        });
    }

    /** @return list<int> The rules two approved versions both claim, in any country that reaches this entity. */
    private function unsettled(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $rules = [];

        foreach ($this->rules->jurisdictionsOf($entity, $asOf, ComplianceModuleRegistry::PRIVACY) as $id) {
            foreach ($this->rules->contested($id, $asOf) as [$rule]) {
                $rules[] = (int) $rule->id;
            }
        }

        return $rules;
    }

    /** The duty may stand and may have changed. It is kept, undecided, and says so. */
    private function setAside(ComplianceRequirement $row, ?User $by): bool
    {
        $before = (string) $row->status;
        [$status, $reason] = self::statusAfter($row, Words::UNDECIDED, false);

        $row->forceFill([
            'applicability' => Words::UNDECIDED,
            'applicability_reason' => Words::RULE_IS_CONTESTED,
            'applicability_gaps' => [],
            'status' => $status,
            'status_reason' => $reason === Words::FACTS_MISSING ? Words::RULE_IS_CONTESTED : $reason,
        ]);

        if (! $row->isDirty()) {
            return false;
        }

        $row->save();

        if ($before !== $status) {
            $this->note($row, 'legal.requirement.status_changed', $before, $status, $by);
        }

        return true;
    }

    /**
     * @param  list<RuleAnswer>  $answers  The same rule asked about each activity in turn.
     * @return 'added'|'changed'|null
     */
    private function write(
        LegalEntity $entity,
        ?ComplianceRequirement $row,
        string $key,
        array $answers,
        string $applicability,
        ?User $by,
    ): ?string {
        $first = $answers[0];
        $before = $row?->status;
        $isNew = $row === null;

        $row ??= new ComplianceRequirement([
            'legal_entity_id' => $entity->id,
            'origin' => Words::DERIVED,
            'derived_key' => $key,
            'source_class' => Words::STATUTE,
            'recorded_by' => $by?->id,
        ]);

        $ruleChanged = ! $isNew && (int) $row->legal_rule_version_id !== (int) $first->version->id;

        [$status, $reason] = self::statusAfter($isNew ? null : $row, $applicability, $ruleChanged);

        $row->fill([
            'module_key' => $first->module->key,
            'compliance_record_id' => $first->recordId,
            'jurisdiction_id' => $first->jurisdictionId,
            'activity_codes' => self::activitiesOf($answers, $applicability),
            'title' => (string) $first->rule->title,
            'title_ar' => $first->rule->title_ar,
            'legal_rule_id' => $first->rule->id,
            'legal_rule_version_id' => $first->version->id,
            'applicability' => $applicability,
            'applicability_reason' => match ($applicability) {
                Words::APPLIES => Words::RULE_APPLIES,
                Words::DOES_NOT_APPLY => Words::RULE_DOES_NOT_APPLY,
                default => Words::FACTS_MISSING,
            },
            'applicability_gaps' => $applicability === Words::UNDECIDED ? self::gapsOf($answers) : [],
            'status' => $status,
            'status_reason' => $reason,
            'retired_at' => null,
            'retired_because' => null,
            ...$this->dueFrom($entity, $row, $first, $applicability),
        ]);

        if (! $row->isDirty()) {
            return null;
        }

        $row->save();

        if ($before !== $status) {
            $this->note($row, 'legal.requirement.status_changed', $before, $status, $by);
        }

        return $isNew ? 'added' : 'changed';
    }

    /**
     * The status after the rule was asked again.
     *
     * A conclusion survives only while the thing it was drawn about is unchanged. It is set aside
     * and not deleted: the assessment stays, and the row says why it needs another look.
     *
     * @return array{0: string, 1: string|null}
     */
    private static function statusAfter(?ComplianceRequirement $row, string $applicability, bool $ruleChanged): array
    {
        if ($applicability === Words::DOES_NOT_APPLY) {
            return [Words::NOT_APPLICABLE, null];
        }

        if ($row === null) {
            return [Words::UNKNOWN, null];
        }

        $concluded = in_array($row->status, Words::OUTCOMES, true);

        if ($applicability === Words::UNDECIDED) {
            return $concluded ? [Words::NEEDS_REVIEW, Words::FACTS_MISSING] : [
                $row->status === Words::NOT_APPLICABLE ? Words::UNKNOWN : $row->status,
                $row->status === Words::NOT_APPLICABLE ? null : $row->status_reason,
            ];
        }

        if ($row->status === Words::NOT_APPLICABLE) {
            return [$row->current_assessment_id === null ? Words::UNKNOWN : Words::NEEDS_REVIEW,
                $row->current_assessment_id === null ? null : Words::APPLIES_AGAIN];
        }

        if ($ruleChanged && $concluded) {
            return [Words::NEEDS_REVIEW, Words::RULE_CHANGED];
        }

        return [$row->status, $row->status_reason];
    }

    /**
     * The statutory date, read from the obligation the engine already dated.
     *
     * No date is worked out here. Where no obligation carries one, a date a person set is left
     * alone and a date an earlier rule set is taken away.
     *
     * @return array<string, mixed>
     */
    private function dueFrom(LegalEntity $entity, ComplianceRequirement $row, RuleAnswer $answer, string $applicability): array
    {
        $obligation = $applicability !== Words::APPLIES ? null : LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('jurisdiction_id', $answer->jurisdictionId)
            ->where('legal_rule_id', $answer->rule->id)
            ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)
            ->orderByRaw('due_on ASC NULLS LAST')
            ->orderBy('id')
            ->first();

        if ($obligation?->due_on !== null) {
            return [
                'legal_obligation_id' => $obligation->id,
                'due_on' => $obligation->due_on,
                'due_rule_version_id' => $obligation->due_rule_version_id,
            ];
        }

        return [
            'legal_obligation_id' => $obligation?->id,
            'due_rule_version_id' => null,
            'due_on' => $row->due_rule_version_id === null ? $row->due_on : null,
        ];
    }

    /**
     * One answer from several activities: any yes and it applies, every no and it does not.
     *
     * @param  list<RuleAnswer>  $answers
     */
    public static function combine(array $answers): string
    {
        $no = 0;

        foreach ($answers as $answer) {
            if ($answer->verdict->isYes()) {
                return Words::APPLIES;
            }

            $no += $answer->verdict->isNo() ? 1 : 0;
        }

        return $answers !== [] && $no === count($answers) ? Words::DOES_NOT_APPLY : Words::UNDECIDED;
    }

    /**
     * @param  list<RuleAnswer>  $answers
     * @return list<string> The activities it belongs to: those that said yes, and no others.
     */
    private static function activitiesOf(array $answers, string $applicability): array
    {
        $codes = [];

        foreach ($answers as $answer) {
            if ($answer->activity !== null && $applicability === Words::APPLIES && $answer->verdict->isYes()) {
                $codes[] = $answer->activity;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @param  list<RuleAnswer>  $answers
     * @return list<array{input: string, reason: string}> Input names and reasons, never a value.
     */
    private static function gapsOf(array $answers): array
    {
        $gaps = [];

        foreach ($answers as $answer) {
            foreach ($answer->gaps as $input => $reason) {
                $gaps[$input] = ['input' => (string) $input, 'reason' => $reason];
            }
        }

        ksort($gaps);

        return array_values($gaps);
    }

    private static function keyFor(RuleAnswer $answer): string
    {
        return implode(':', [
            $answer->jurisdictionId, $answer->rule->id, $answer->recordId ?? 0,
        ]);
    }

    private function note(ComplianceRequirement $row, string $action, ?string $from, string $to, ?User $by): void
    {
        $this->audit->log($action, $row, ['status' => ['from' => $from, 'to' => $to]], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'module' => $row->module_key,
            'legal_rule_version_id' => $row->legal_rule_version_id,
        ], $by);
    }
}
