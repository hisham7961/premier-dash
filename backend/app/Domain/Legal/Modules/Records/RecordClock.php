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
        $lines = $this->linesFor($record);
        $this->write($record, $lines);

        return count(array_filter($lines, static fn (array $line): bool => $line['state'] === RecordVocabulary::CLOCK_DATED));
    }

    /** Work it out again, and write only where the answer is another one. */
    public function refresh(ComplianceRecord $record): bool
    {
        $lines = $this->linesFor($record);
        $held = ComplianceRecordDeadline::query()->where('compliance_record_id', $record->id)->get();

        if (self::comparable($lines) === self::comparable($held->map(static fn (ComplianceRecordDeadline $row): array => $row->attributesToArray())->all())) {
            return false;
        }

        $this->write($record, $lines);

        return true;
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function write(ComplianceRecord $record, array $lines): void
    {
        DB::transaction(function () use ($record, $lines): void {
            $record->deadlines()->delete();

            foreach ($lines as $line) {
                ComplianceRecordDeadline::query()->create([
                    'legal_entity_id' => $record->legal_entity_id,
                    'compliance_record_id' => $record->id,
                    'computed_at' => now(),
                    ...$line,
                ]);
            }
        });
    }

    /** @return list<array<string, mixed>> One line per country. None while nobody has said when the business learnt of it. */
    private function linesFor(ComplianceRecord $record): array
    {
        $key = $record->definition()?->clock;
        $entity = $record->legalEntity;

        if ($key === null || ! $entity instanceof LegalEntity || $record->known_at === null) {
            return [];
        }

        $knownAt = CarbonImmutable::instance($record->known_at);

        return array_map(
            fn (Jurisdiction $jurisdiction): array => [
                'jurisdiction_id' => (int) $jurisdiction->id,
                'clock_key' => $key,
                ...$this->lineFor($entity, $jurisdiction, $key, $knownAt),
            ],
            $this->jurisdictionsFor($record, $entity, $knownAt),
        );
    }

    /**
     * @param  iterable<array<string, mixed>>  $lines
     * @return list<string>
     */
    private static function comparable(iterable $lines): array
    {
        $said = [];

        foreach ($lines as $line) {
            $said[] = implode('|', array_map(strval(...), [
                $line['jurisdiction_id'], $line['clock_key'], $line['state'], $line['absent_because'] ?? '',
                mb_substr((string) ($line['due_on'] ?? ''), 0, 10), $line['due_timezone'] ?? '', $line['legal_rule_version_id'] ?? '',
            ]));
        }

        sort($said);

        return $said;
    }

    /** @return array<string, mixed> */
    private function lineFor(LegalEntity $entity, Jurisdiction $jurisdiction, string $key, CarbonImmutable $knownAt): array
    {
        // The version in force the day the business learnt of it, never today's.
        $found = $this->rules->governingOn(
            (int) $jurisdiction->id,
            $knownAt->toDateString(),
            [RuleOutcome::DUE_DATE],
            static fn (LegalRule $rule): bool => $rule->key === $key,
        );

        if ($found['ambiguous'] !== []) {
            // Two approved versions disagree. A date from either would be this platform choosing the law.
            return [
                'state' => RecordVocabulary::CLOCK_UNDATED,
                'absent_because' => RecordVocabulary::CLOCK_CONTESTED,
            ];
        }

        $version = $found['governing'][0][1] ?? null;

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

    /** @return list<Jurisdiction> The countries named on the record, or every one that reaches the entity. */
    private function jurisdictionsFor(ComplianceRecord $record, LegalEntity $entity, CarbonImmutable $knownAt): array
    {
        $named = $record->fieldValue('jurisdictions');
        $ids = is_array($named) && $named !== []
            ? array_map(intval(...), $named)
            : $this->modules->jurisdictionsOf($entity, $knownAt, (string) $record->module_key);

        sort($ids);

        // One at a time, because each is asked for the countries above it to find its time zone.
        return array_values(array_filter(array_map(
            static fn (int $id): ?Jurisdiction => Jurisdiction::query()->find($id),
            array_map(intval(...), $ids),
        )));
    }
}
