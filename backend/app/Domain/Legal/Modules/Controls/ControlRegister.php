<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Controls;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Modules\EntityPeople;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceControlTest;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Defining a control, recording a test of it, and putting a failure right.
 *
 * A control may be saved with parts missing, and says which. What was examined in a test and what
 * proves a failure was put right are documents on file, at the version somebody read.
 */
final readonly class ControlRegister
{
    private const TEXTS = ['title', 'title_ar', 'objective', 'objective_ar'];

    public function __construct(
        private LegalEntityContext $entities,
        private InternalControls $controls,
        private EvidenceLinks $evidence,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceControl|null, 1: list<string>}
     */
    public function define(LegalEntity $entity, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $entity->id)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = $this->problemsWith((int) $entity->id, $input);

        foreach (['title', 'control_key'] as $needed) {
            if (blank($input[$needed] ?? null)) {
                $problems[] = 'required:'.$needed;
            }
        }

        if (filled($input['control_key'] ?? null) && ComplianceControl::query()
            ->where('legal_entity_id', $entity->id)->where('control_key', $input['control_key'])->exists()) {
            $problems[] = 'already_used:control_key';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $control = ComplianceControl::query()->create([
            'legal_entity_id' => $entity->id,
            'control_key' => $input['control_key'],
            'status' => ControlVocabulary::ACTIVE,
            'recorded_at' => now(),
            'recorded_by' => $by->id,
            ...$this->columns($input),
            // A control is shown in both languages, so one language stands in until the other is written.
            'title_ar' => self::text($input['title_ar'] ?? null) ?? trim((string) $input['title']),
        ]);

        $this->audit->log('legal.control.defined', $control, ['status' => ['from' => null, 'to' => $control->status]],
            ['legal_entity_id' => (int) $entity->id, 'missing' => $control->missingParts()], $by);

        return [$control->refresh(), []];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceControl|null, 1: list<string>}
     */
    public function revise(ComplianceControl $control, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $control->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = $this->problemsWith((int) $control->legal_entity_id, $input);

        if (array_key_exists('title', $input) && blank($input['title'])) {
            $problems[] = 'required:title';
        }

        if (isset($input['status']) && ! in_array($input['status'], ControlVocabulary::STATUSES, true)) {
            $problems[] = 'unknown:status';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $before = (string) $control->status;
        $control->fill([...$this->columns($input), ...array_intersect_key($input, ['status' => true])]);

        if ($control->title_ar === null || trim((string) $control->title_ar) === '') {
            $control->title_ar = $control->title;
        }

        $changed = array_keys($control->getDirty());
        $control->save();

        $this->audit->log('legal.control.revised', $control, $before === $control->status ? [] : [
            'status' => ['from' => $before, 'to' => $control->status],
        ], ['legal_entity_id' => (int) $control->legal_entity_id, 'changed' => $changed], $by);

        return [$control->refresh(), []];
    }

    /**
     * Record a test. One that found the control not working opens a failure to put right.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceControlTest|null, 1: list<string>}
     */
    public function recordTest(ComplianceControl $control, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $control->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = [];
        $result = $input['result'] ?? null;
        $zone = (new EntityClock)->zoneOf($control->loadMissing('legalEntity')->legalEntity)['zone'];

        if ($control->status !== ControlVocabulary::ACTIVE) {
            $problems[] = 'control_is_retired';
        }

        if (! is_string($result) || ! in_array($result, ControlVocabulary::RESULTS, true)) {
            $problems[] = 'unknown:result';
        }

        foreach (['period_start', 'period_end'] as $needed) {
            if (blank($input[$needed] ?? null)) {
                $problems[] = 'required:'.$needed;
            }
        }

        if ($problems === [] && (string) $input['period_end'] < (string) $input['period_start']) {
            $problems[] = 'before_it_starts:period_end';
        }

        if ($problems === [] && (string) $input['period_end'] > BusinessTime::today($zone)->toDateString()) {
            // Nobody has seen a control work through days that have not happened.
            $problems[] = 'in_the_future:period_end';
        }

        [$papers, $unknown] = $this->documents((int) $control->legal_entity_id, (array) ($input['document_ids'] ?? []));
        $problems = [...$problems, ...$unknown];
        $examined = array_map(static fn (LegalDocument $paper): array => [
            'legal_document_id' => (int) $paper->id,
            'version' => (int) $paper->version,
            'sha256' => $paper->attachment?->sha256,
        ], $papers);

        foreach ((array) ($input['examined'] ?? []) as $what) {
            if (self::text($what) !== null) {
                $examined[] = ['what' => mb_substr((string) self::text($what), 0, 255)];
            }
        }

        if ($result !== ControlVocabulary::NOT_EVALUATED && $examined === []) {
            $problems[] = 'required:examined';
        }

        if ($result === ControlVocabulary::INEFFECTIVE && blank($input['severity'] ?? null)) {
            $problems[] = 'required:severity';
        } elseif (isset($input['severity']) && ! in_array($input['severity'], ControlVocabulary::severities(), true)) {
            $problems[] = 'unknown:severity';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $test = DB::transaction(function () use ($control, $input, $result, $examined, $papers, $by, $zone): ComplianceControlTest {
            ['test' => $test, 'exception' => $exception] = $this->controls->recordTest(
                $control, (int) $by->id, (string) $result, (string) $input['period_start'], (string) $input['period_end'],
                $examined, self::text($input['note'] ?? null), (string) ($input['severity'] ?? 'high'), CarbonImmutable::now($zone),
            );

            $this->audit->log('legal.control.tested', $test, ['result' => ['from' => null, 'to' => $test->result]], [
                'legal_entity_id' => (int) $control->legal_entity_id,
                'compliance_control_id' => (int) $control->id,
                'exception_id' => $exception === null ? null : (int) $exception->id,
            ], $by);

            foreach ($papers as $paper) {
                $this->evidence->keep($test, $paper, null, $by);
            }

            return $test;
        });

        return [$test->refresh(), []];
    }

    /**
     * Who will put a failure right, how and by when.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceControlException|null, 1: list<string>}
     */
    public function plan(ComplianceControlException $exception, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $exception->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $exception->isOpen()) {
            return [null, ['already_closed']];
        }

        $problems = [];

        if (filled($input['owner_user_id'] ?? null) && ! EntityPeople::includes((int) $exception->legal_entity_id, (int) $input['owner_user_id'])) {
            $problems[] = 'unknown:owner_user_id';
        }

        if (isset($input['severity']) && ! in_array($input['severity'], ControlVocabulary::severities(), true)) {
            $problems[] = 'unknown:severity';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $exception->fill(array_intersect_key($input, array_flip(['owner_user_id', 'remediation_plan', 'target_date', 'severity'])));
        $changed = array_keys($exception->getDirty());
        $exception->save();

        $this->audit->log('legal.control_exception.planned', $exception, [], [
            'legal_entity_id' => (int) $exception->legal_entity_id, 'changed' => $changed,
        ], $by);

        return [$exception->refresh(), []];
    }

    /**
     * Close a failure against a document that proves it was put right, by somebody other than
     * whoever ran the test.
     *
     * @return array{0: ComplianceControlException|null, 1: list<string>}
     */
    public function close(ComplianceControlException $exception, int $documentId, User $by): array
    {
        if (! $this->entities->isGranted((int) $exception->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $document = $this->evidence->documentOf((int) $exception->legal_entity_id, $documentId);

        $problems = array_values(array_filter([
            $exception->isOpen() ? null : 'already_closed',
            (int) $exception->tested_by === (int) $by->id ? 'tester_cannot_close' : null,
            $document === null ? 'unknown:remediation_document_id' : null,
        ]));

        if ($problems !== [] || $document === null) {
            return [null, $problems];
        }

        DB::transaction(function () use ($exception, $document, $by): void {
            $this->controls->closeException($exception, (int) $by->id, self::referenceTo($document));

            $this->audit->log('legal.control_exception.closed', $exception, [
                'state' => ['from' => ControlVocabulary::EXCEPTION_OPEN, 'to' => $exception->state],
            ], ['legal_entity_id' => (int) $exception->legal_entity_id, 'legal_document_id' => (int) $document->id], $by);

            $this->evidence->keep($exception, $document, null, $by);
        });

        return [$exception->refresh(), []];
    }

    /** The document at the version it was read, and its fingerprint, so a later version is not mistaken for it. */
    public static function referenceTo(LegalDocument $document): string
    {
        return sprintf('document:%d:v%d:%s', $document->id, $document->version, (string) $document->attachment?->sha256);
    }

    /** @return array{id: int, version: int}|null */
    public static function documentIn(?string $reference): ?array
    {
        return preg_match('/^document:(\d+):v(\d+):/', (string) $reference, $found) === 1
            ? ['id' => (int) $found[1], 'version' => (int) $found[2]]
            : null;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array{0: list<LegalDocument>, 1: list<string>}
     */
    private function documents(int $entityId, array $ids): array
    {
        $found = [];

        foreach (array_unique(array_map(intval(...), $ids)) as $id) {
            $document = $this->evidence->documentOf($entityId, $id);

            if ($document === null) {
                return [[], ['unknown:legal_document']];
            }

            $found[] = $document;
        }

        return [$found, []];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function problemsWith(int $entityId, array $input): array
    {
        $problems = [];

        if (filled($input['test_frequency'] ?? null) && ! in_array($input['test_frequency'], ControlVocabulary::FREQUENCIES, true)) {
            $problems[] = 'unknown:test_frequency';
        }

        if (filled($input['owner_user_id'] ?? null) && ! EntityPeople::includes($entityId, (int) $input['owner_user_id'])) {
            $problems[] = 'unknown:owner_user_id';
        }

        foreach (['legal_obligation_id' => LegalObligation::class, 'legal_risk_id' => LegalRisk::class] as $column => $model) {
            if (filled($input[$column] ?? null)
                && ! $model::query()->where('legal_entity_id', $entityId)->whereKey((int) $input[$column])->exists()) {
                $problems[] = 'unknown:'.$column;
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function columns(array $input): array
    {
        $columns = array_intersect_key($input, array_flip(['legal_obligation_id', 'legal_risk_id', 'owner_user_id', 'test_frequency']));

        foreach (self::TEXTS as $text) {
            if (array_key_exists($text, $input)) {
                $columns[$text] = self::text($input[$text]);
            }
        }

        if (array_key_exists('objective', $columns) || array_key_exists('objective_ar', $columns)) {
            $columns['objective'] ??= $columns['objective_ar'] ?? null;
            $columns['objective_ar'] ??= $columns['objective'];
        }

        if (array_key_exists('required_evidence', $input)) {
            $columns['required_evidence'] = array_values(array_filter(array_map(self::text(...), (array) $input['required_evidence'])));
        }

        return $columns;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
