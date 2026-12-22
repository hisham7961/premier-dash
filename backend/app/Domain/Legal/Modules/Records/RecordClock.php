<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Legal\Modules\Requirements\ModuleRules;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordDeadline;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How long each country's rules give, counted from when the business learnt of something.
 *
 * One line per country, dated or not. A country with no approved rule for this clock is a line that
 * says so: the absence of a deadline is not the absence of a duty. No number of days is written
 * anywhere in this class.
 */
final readonly class RecordClock
{
    public function __construct(
        private ModuleRules $modules,
        private RulesInForce $rules,
        private DeadlineResolver $deadlines,
    ) {}

    /** @return int How many countries dated it. */
    public function run(ComplianceRecord $record): int
    {
        $key = $record->definition()?->clock;
        $entity = $record->legalEntity;

        if ($key === null || ! $entity instanceof LegalEntity) {
            return 0;
        }

        return DB::transaction(function () use ($record, $entity, $key): int {
            $record->deadlines()->delete();

            if ($record->known_at === null) {
                // Nobody has said when the business learnt of it, so no clock has a start.
                return 0;
            }

            $knownAt = CarbonImmutable::instance($record->known_at);
            $dated = 0;

            foreach ($this->jurisdictionsFor($record, $entity, $knownAt) as $jurisdiction) {
                $line = $this->lineFor($entity, $jurisdiction, $key, $knownAt);
                $dated += $line['state'] === RecordVocabulary::CLOCK_DATED ? 1 : 0;

                ComplianceRecordDeadline::query()->create([
                    'legal_entity_id' => $record->legal_entity_id,
                    'compliance_record_id' => $record->id,
                    'jurisdiction_id' => $jurisdiction->id,
                    'clock_key' => $key,
                    'computed_at' => now(),
                    ...$line,
                ]);
            }

            return $dated;
        });
    }

    /** @return array<string, mixed> */
    private function lineFor(LegalEntity $entity, Jurisdiction $jurisdiction, string $key, CarbonImmutable $knownAt): array
    {
        $version = $this->versionOf($jurisdiction, $key, $knownAt);

        if ($version === null) {
            return [
                'state' => RecordVocabulary::CLOCK_NO_RULE,
                'absent_because' => 'no_approved_rule_sets_this_clock',
            ];
        }

        $deadline = $this->deadlines->fromEvent($entity, $jurisdiction, $version, $key, $knownAt);

        if (! $deadline->exists()) {
            return [
                'state' => RecordVocabulary::CLOCK_UNDATED,
                'absent_because' => mb_substr((string) $deadline->absent, 0, 160),
                'legal_rule_version_id' => $version->id,
            ];
        }

        return [
            'state' => RecordVocabulary::CLOCK_DATED,
            'counted_from' => $knownAt,
            'due_on' => $deadline->on?->toDateString(),
            'due_timezone' => $deadline->timezone,
            'basis' => $deadline->basis,
            'legal_rule_version_id' => $deadline->ruleVersionId,
        ];
    }

    /** The version in force the day the business learnt of it, never today's. */
    private function versionOf(Jurisdiction $jurisdiction, string $key, CarbonImmutable $knownAt): ?LegalRuleVersion
    {
        $governing = $this->rules->governingOn((int) $jurisdiction->id, $knownAt->toDateString(), [RuleOutcome::DUE_DATE])['governing'];

        foreach ($governing as [$rule, $version]) {
            if ($rule instanceof LegalRule && $rule->key === $key) {
                return $version;
            }
        }

        return null;
    }

    /** @return list<Jurisdiction> The countries named on the record, or every one that reaches the entity. */
    private function jurisdictionsFor(ComplianceRecord $record, LegalEntity $entity, CarbonImmutable $knownAt): array
    {
        $named = $record->fieldValue('jurisdictions');
        $ids = is_array($named) && $named !== []
            ? array_map(intval(...), $named)
            : $this->modules->jurisdictionsOf($entity, $knownAt);

        sort($ids);

        // One at a time, because each is asked for the countries above it to find its time zone.
        return array_values(array_filter(array_map(
            static fn (int $id): ?Jurisdiction => Jurisdiction::query()->find($id),
            array_map(intval(...), $ids),
        )));
    }
}
