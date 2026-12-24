<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\Reading\Passage;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Records\RecordVocabulary as Words;
use App\Domain\Legal\Modules\Requirements\ModuleRules;
use App\Domain\Legal\Modules\Requirements\RequirementDerivation;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\ComplianceAssessment;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordLink;
use App\Models\ComplianceRecordReading;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of compliance records, whatever their kind.
 *
 * It holds four promises. A record is refused rather than half stored. Nothing about a person is
 * written by somebody who could not read it back, or kept without a day it goes. What somebody
 * already relied on is replaced by a new version, not edited underneath them. And every change of
 * status is on the audit trail with who made it, with no value of a personal field beside it.
 */
final readonly class ComplianceRecords
{
    /** What a person may set outside the declared fields. */
    private const SHARED = ['label', 'label_ar', 'jurisdiction_id', 'authority_id', 'activity_code', 'owner_user_id', 'retain_until', 'legal_document_id'];

    public function __construct(
        private LegalEntityContext $entities,
        private EvidenceLinks $evidence,
        private RecordClock $clock,
        private ModuleRules $rules,
        private RequirementDerivation $requirements,
        private ApprovalGate $approvals,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input  `kind`, the shared columns, and `fields`.
     * @param  Passage|null  $place  where in its paper the passage stands, where a reading says so
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function create(LegalEntity $entity, array $input, User $by, ?Passage $place = null): array
    {
        if (! $this->entities->isGranted((int) $entity->id)) {
            return [null, ['unknown:legal_entity']];
        }

        $kind = RecordKindRegistry::get(is_string($input['kind'] ?? null) ? $input['kind'] : '');

        if ($kind === null) {
            return [null, ['unknown:kind']];
        }

        $payload = RecordPayload::read($kind, (array) ($input['fields'] ?? []), (int) $entity->id);
        [$shared, $problems] = $this->shared($entity, $kind, $input);
        [$ruleVersionId, $inactive] = $this->ruleBehind($entity, $kind);
        [$passage, $unkept] = self::passage($kind, $input, $by);

        $problems = [
            ...$payload->problems,
            ...$problems,
            ...$inactive,
            ...$unkept,
            ...$this->parentProblems($entity, $kind, $input['parent_record_id'] ?? null),
            ...$this->personalProblems($entity, $payload, $shared['retain_until'] ?? null, $by, array_keys((array) ($input['fields'] ?? []))),
            ...$this->provenanceProblems($kind, $input),
        ];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $record = DB::transaction(function () use ($entity, $kind, $input, $payload, $shared, $ruleVersionId, $passage, $place, $by): ComplianceRecord {
            $extracted = ($input['provenance'] ?? null) === Words::EXTRACTED;

            $record = ComplianceRecord::query()->create([
                'legal_entity_id' => $entity->id,
                'module_key' => $kind->module,
                'kind' => $kind->key,
                'parent_record_id' => $input['parent_record_id'] ?? null,
                'status' => $kind->startsAt(),
                'legal_rule_version_id' => $ruleVersionId,
                'provenance' => $extracted ? Words::EXTRACTED : Words::ENTERED,
                'citation' => $passage,
                'cited_page' => $place?->page,
                'cited_line' => $place?->line,
                'cited_section' => $place?->section,
                'confidence' => $extracted ? $input['confidence'] : null,
                'recorded_by' => $by->id,
                ...$shared,
                ...$payload->columns,
                'data' => $payload->data,
                'personal_data' => $payload->personal === [] ? null : $payload->personal,
            ]);

            $this->saveParts($record, $payload);
            $this->keepItsPaper($record, $by);
            $this->audit->log('legal.record.created', $record, [
                'status' => ['from' => null, 'to' => $record->status],
            ], $this->context($record), $by);

            return $record;
        });

        $this->afterWrite($record, $kind, $by);

        return [$record->refresh(), []];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function revise(ComplianceRecord $record, array $input, User $by): array
    {
        [$kind, $problems] = $this->open($record);

        if ($kind === null || $problems !== []) {
            return [null, $problems];
        }

        $fields = (array) ($input['fields'] ?? []);

        if ($kind->versioned && $fields !== [] && $this->isReliedOn($record)) {
            return [null, ['somebody_relied_on_it']];
        }

        $record->load(['amounts', 'links']);
        $payload = RecordPayload::read($kind, $fields, (int) $record->legal_entity_id, $record);
        [$shared, $more] = $this->shared($record->legalEntity, $kind, $input, $record);
        [$passage, $unkept] = self::passage($kind, $input, $by, $record);

        $problems = [
            ...$payload->problems,
            ...$more,
            ...$unkept,
            ...$this->personalProblems($record->legalEntity, $payload, $shared['retain_until'] ?? $record->retain_until?->toDateString(), $by, array_keys($fields)),
        ];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $shared = [...$shared, ...self::passageKept($record, $input, $passage)];

        DB::transaction(function () use ($record, $payload, $shared, $fields, $by): void {
            $record->fill([
                ...$shared,
                ...$payload->columns,
                'data' => $payload->data,
                'personal_data' => $payload->personal === [] ? null : $payload->personal,
            ]);

            $changed = array_values(array_unique([...array_keys($shared), ...array_map(strval(...), array_keys($fields))]));

            $record->save();
            $this->saveParts($record, $payload);
            $this->keepItsPaper($record, $by);

            // Which fields, never what they hold: some of them are a person's name.
            $this->audit->log('legal.record.revised', $record, [], [...$this->context($record), 'changed' => $changed], $by);
            $this->withdrawOutdatedRequest($record, $by);
        });

        $this->afterWrite($record, $kind, $by);

        return [$record->refresh(), []];
    }

    /**
     * Replace a record by a new version, leaving the old one readable with the day it stopped.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function supersede(ComplianceRecord $record, array $input, User $by): array
    {
        [$kind, $problems] = $this->open($record);

        if ($kind === null || $problems !== []) {
            return [null, $problems];
        }

        if (! $kind->versioned) {
            return [null, ['this_kind_has_no_versions']];
        }

        $record->load(['amounts', 'links']);
        $fields = (array) ($input['fields'] ?? []);
        $payload = RecordPayload::read($kind, $fields, (int) $record->legal_entity_id, $record);
        [$shared, $more] = $this->shared($record->legalEntity, $kind, $input, $record);
        [$passage, $unkept] = self::passage($kind, $input, $by);
        $retain = $shared['retain_until'] ?? $record->retain_until?->toDateString();
        $starts = $payload->columns['starts_on'] ?? null;

        $problems = [...$payload->problems, ...$more, ...$unkept, ...$this->personalProblems($record->legalEntity, $payload, $retain, $by, array_keys($fields))];

        if (! is_string($starts)) {
            $problems[] = 'required:fields.starts_on';
        } elseif ($record->starts_on !== null && $starts <= $record->starts_on->toDateString()) {
            $problems[] = 'before_the_version_it_replaces:fields.starts_on';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $shared = [...$shared, ...self::passageKept($record, $input, $passage)];

        $next = DB::transaction(function () use ($record, $payload, $shared, $starts, $by): ComplianceRecord {
            $next = $record->replicate([
                'approval_id', 'superseded_by_id', 'superseded_at', 'confirmed_by', 'confirmed_at',
                'personal_data_erased_at', 'ends_on',
            ]);

            $next->fill([
                ...$shared,
                ...$payload->columns,
                'data' => $payload->data,
                'personal_data' => $payload->personal === [] ? null : $payload->personal,
                'status' => $record->status,
                'version' => $record->version + 1,
                'supersedes_id' => $record->id,
                'provenance' => Words::ENTERED,
                'confidence' => null,
                'recorded_by' => $by->id,
            ])->save();

            foreach ($record->amounts as $amount) {
                if (! array_key_exists($amount->field_key, $payload->amounts)) {
                    $payload->amounts[$amount->field_key] = ['amount' => $amount->amount, 'currency' => $amount->currency];
                }
            }

            foreach ($record->links->groupBy('relation') as $relation => $links) {
                $payload->links[$relation] ??= $links->pluck('linked_record_id')->map(intval(...))->all();
            }

            $this->saveParts($next, $payload);
            $this->keepItsPaper($next, $by);

            $before = $record->status;
            $lastDay = CarbonImmutable::parse($starts)->subDay()->toDateString();

            $record->forceFill([
                'status' => Words::SUPERSEDED,
                'superseded_by_id' => $next->id,
                'superseded_at' => now(),
                'ends_on' => $record->ends_on !== null && $record->ends_on->toDateString() < $lastDay ? $record->ends_on : $lastDay,
            ])->save();

            // Obligations and references follow the thing, which is now its later version. An
            // assessment keeps naming the version somebody actually read.
            $record->children()->update(['parent_record_id' => $next->id]);
            $record->requirements()->update(['compliance_record_id' => $next->id]);
            ComplianceRecordLink::query()
                ->where('legal_entity_id', $record->legal_entity_id)
                ->where('linked_record_id', $record->id)
                ->update(['linked_record_id' => $next->id]);
            // What somebody compared with the paper was compared for the contract, and not for its first version.
            ComplianceRecordReading::query()->where('compliance_record_id', $record->id)->update(['compliance_record_id' => $next->id]);
            $this->reopenWhatRestedOn($record, $next, $by);

            $this->audit->log('legal.record.superseded', $record, [
                'status' => ['from' => $before, 'to' => $record->status],
            ], [...$this->context($record), 'replaced_by' => (int) $next->id], $by);

            return $next;
        });

        $this->afterWrite($next, $kind, $by);

        return [$next->refresh(), []];
    }

    /**
     * Put a record forward for somebody else to decide on.
     *
     * It is decided where every approval is, on the shared approvals list, and by somebody other
     * than whoever asked.
     *
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function askForDecision(ComplianceRecord $record, User $by, ?string $note = null): array
    {
        [$kind, $problems] = $this->open($record);

        if ($kind === null || $problems !== []) {
            return [null, $problems];
        }

        if (! $kind->decided) {
            return [null, ['nothing_to_decide']];
        }

        if ($record->awaitsConfirmation()) {
            return [null, ['not_confirmed']];
        }

        if (in_array(RecordDecision::of($record)->state, [Words::DECISION_PENDING, Words::DECISION_APPROVED], true)) {
            return [$record, []];
        }

        $missing = RecordPosition::of($record)->missing;

        if ($missing !== []) {
            return [null, array_map(static fn (string $key): string => 'required:fields.'.$key, $missing)];
        }

        [$approval, $refused] = $this->approvals->request(
            ApprovalOperation::COMPLIANCE_RECORD_DECIDE,
            $by,
            RecordDecision::payloadFor($record),
            legalEntityId: (int) $record->legal_entity_id,
            jurisdictionId: $record->jurisdiction_id === null ? null : (int) $record->jurisdiction_id,
            subjectType: ComplianceRecord::class,
            subjectId: (int) $record->id,
            subjectVersion: (string) $record->version,
            note: $note,
        );

        if ($approval === null) {
            return [null, $refused];
        }

        $record->forceFill(['approval_id' => $approval->id])->save();
        $this->audit->log('legal.record.decision_requested', $record, [], [
            ...$this->context($record), 'approval_id' => (int) $approval->id,
        ], $by);

        return [$record->refresh(), []];
    }

    /** @return array{0: ComplianceRecord|null, 1: list<string>} */
    public function move(ComplianceRecord $record, string $to, User $by): array
    {
        $kind = $record->definition();

        if ($kind === null || ! $this->entities->isGranted((int) $record->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $from = (string) $record->status;

        if ($from === Words::SUPERSEDED || ! in_array($to, $kind->statuses, true)) {
            return [null, ['cannot_move:'.$from.':'.$to]];
        }

        if ($from === $to) {
            return [$record, []];
        }

        $record->forceFill(['status' => $to])->save();
        $this->audit->log('legal.record.status_changed', $record, [
            'status' => ['from' => $from, 'to' => $to],
        ], $this->context($record), $by);

        $this->afterWrite($record, $kind, $by);

        return [$record->refresh(), []];
    }

    /**
     * Say that a person has compared what a machine read with the document, and it is right.
     *
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function confirm(ComplianceRecord $record, User $by): array
    {
        if (! $this->entities->isGranted((int) $record->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $record->awaitsConfirmation()) {
            return [null, ['nothing_to_confirm']];
        }

        $record->forceFill(['confirmed_by' => $by->id, 'confirmed_at' => now()])->save();
        $this->audit->log('legal.record.confirmed', $record, [], $this->context($record), $by);

        return [$record->refresh(), []];
    }

    /** A request about content that has changed is closed, so nobody approves what is not there any more. */
    private function withdrawOutdatedRequest(ComplianceRecord $record, User $by): void
    {
        $decision = RecordDecision::of($record->unsetRelation('approval')->unsetRelation('amounts')->unsetRelation('links'));

        if ($decision->changedSince && $decision->approval?->isPending() === true) {
            $this->approvals->supersede((int) $decision->approval->id, $by, 'the_record_changed');
        }
    }

    /** What was concluded against the old version of a policy is set aside until somebody looks again. */
    private function reopenWhatRestedOn(ComplianceRecord $old, ComplianceRecord $next, User $by): void
    {
        $resting = ComplianceRequirement::query()
            ->where('legal_entity_id', $old->legal_entity_id)
            ->where('policy_record_id', $old->id)
            ->get();

        foreach ($resting as $requirement) {
            $before = $requirement->status;
            $concluded = in_array($before, RequirementVocabulary::OUTCOMES, true);

            $requirement->forceFill([
                'policy_record_id' => $next->id,
                ...($concluded ? [
                    'status' => RequirementVocabulary::NEEDS_REVIEW,
                    'status_reason' => RequirementVocabulary::POLICY_CHANGED,
                ] : []),
            ])->save();

            if ($concluded) {
                $this->audit->log('legal.requirement.status_changed', $requirement, [
                    'status' => ['from' => $before, 'to' => $requirement->status],
                ], ['legal_entity_id' => (int) $old->legal_entity_id, 'module' => $requirement->module_key], $by);
            }
        }
    }

    /** Whether somebody's decision or assessment rests on exactly what this says. */
    public function isReliedOn(ComplianceRecord $record): bool
    {
        return RecordDecision::of($record)->isApproved()
            || ComplianceAssessment::query()
                ->where('legal_entity_id', $record->legal_entity_id)
                ->where('policy_record_id', $record->id)
                ->exists();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function shared(?LegalEntity $entity, RecordKind $kind, array $input, ?ComplianceRecord $existing = null): array
    {
        $given = array_intersect_key($input, array_flip(self::SHARED));
        $problems = [];

        foreach (['label', 'label_ar', 'activity_code'] as $text) {
            if (array_key_exists($text, $given)) {
                $given[$text] = is_string($given[$text]) && trim($given[$text]) !== '' ? trim($given[$text]) : null;
            }
        }

        if ($kind->namesPeople) {
            if (($given['label'] ?? null) !== null || ($given['label_ar'] ?? null) !== null) {
                // A name typed into a heading would be on every list a reader without names can open.
                $problems[] = 'this_kind_takes_no_title';
            }

            unset($given['label'], $given['label_ar']);

            if ($existing === null) {
                $given['label'] = $kind->label;
                $given['label_ar'] = $kind->labelAr;
            }
        } elseif (($existing === null || array_key_exists('label', $given)) && ($given['label'] ?? null) === null) {
            $problems[] = 'required:label';
        }

        $exists = [
            'jurisdiction_id' => static fn (int $id): bool => Jurisdiction::query()->whereKey($id)->exists(),
            'authority_id' => static fn (int $id): bool => LegalAuthority::query()->whereKey($id)->exists(),
            'owner_user_id' => static fn (int $id): bool => WorkHolder::mayBe($id, (int) ($entity->id ?? $existing?->legal_entity_id)),
            'legal_document_id' => fn (int $id): bool => $entity !== null
                && $this->evidence->documentOf((int) $entity->id, $id, $existing?->legal_document_id) !== null,
        ];

        foreach ($exists as $column => $check) {
            if (($given[$column] ?? null) !== null && ! $check((int) $given[$column])) {
                $problems[] = 'unknown:'.$column;
            }
        }

        if ($kind->inOneCountry && ($existing === null || array_key_exists('jurisdiction_id', $given)) && ($given['jurisdiction_id'] ?? null) === null) {
            $problems[] = 'required:jurisdiction_id';
        }

        return [$given, $problems];
    }

    /**
     * @param  list<int|string>  $touched
     * @return list<string>
     */
    private function personalProblems(LegalEntity $entity, RecordPayload $payload, ?string $retainUntil, User $by, array $touched): array
    {
        $problems = [];

        foreach ($touched as $key) {
            if (($payload->personal[$key] ?? $payload->data[$key] ?? null) === LegalFactKey::MASK) {
                $problems[] = 'masked:fields.'.$key;
            }
        }

        $writes = array_filter($touched, static fn (int|string $key): bool => array_key_exists($key, $payload->personal));

        if ($writes !== [] && ! $by->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)) {
            $problems[] = 'needs:'.Permissions::LEGAL_VIEW_SENSITIVE_PARTIES;
        }

        if ($payload->personal !== []) {
            if ($retainUntil === null) {
                $problems[] = 'required:retain_until';
            } elseif ($retainUntil < (new EntityClock)->today($entity)->toDateString()) {
                $problems[] = 'in_the_past:retain_until';
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private function parentProblems(LegalEntity $entity, RecordKind $kind, mixed $parentId): array
    {
        if ($kind->parent === null) {
            return $parentId === null ? [] : ['this_kind_has_no_parent'];
        }

        if ($parentId === null) {
            return ['required:parent_record_id'];
        }

        return ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind($kind->parent)
            ->live()
            ->whereKey((int) $parentId)
            ->exists() ? [] : ['unknown:parent_record_id'];
    }

    /**
     * The passage somebody gave with an entry, and what is wrong with it.
     *
     * A register that is not read out of papers has nowhere to show one, and says so instead of
     * dropping it. Words of a paper are for whoever may read the names in them, so somebody who may
     * not is not asked to write them either.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: string|null, 1: list<string>}
     */
    private static function passage(RecordKind $kind, array $input, User $by, ?ComplianceRecord $existing = null): array
    {
        $given = is_string($input['citation'] ?? null) ? trim($input['citation']) : '';

        if ($given === '') {
            // What a machine read stays with the words it was read from.
            $emptied = array_key_exists('citation', $input) && $existing?->provenance === Words::EXTRACTED;

            return [null, $emptied ? ['required:citation'] : []];
        }

        return [$given, match (true) {
            ! $kind->extractable => ['this_register_keeps_no_passage'],
            $given === LegalFactKey::MASK => ['masked:citation'],
            ! $by->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) => ['passages_are_not_open_to_you'],
            default => [],
        }];
    }

    /**
     * What a change makes of the passage: nothing where it was not touched, and a new one stands
     * wherever its writer found it, not at the place of the old one.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     */
    private static function passageKept(ComplianceRecord $record, array $input, ?string $passage): array
    {
        return ! array_key_exists('citation', $input) || $passage === $record->citation
            ? []
            : ['citation' => $passage, 'cited_page' => null, 'cited_line' => null, 'cited_section' => null];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function provenanceProblems(RecordKind $kind, array $input): array
    {
        $provenance = $input['provenance'] ?? Words::ENTERED;

        if ($provenance === Words::ENTERED) {
            return [];
        }

        if ($provenance !== Words::EXTRACTED || ! $kind->extractable) {
            return ['unknown:provenance'];
        }

        $problems = blank($input['citation'] ?? null) ? ['required:citation'] : [];
        $confidence = $input['confidence'] ?? null;

        if (! is_numeric($confidence) || $confidence < 0 || $confidence > 1) {
            $problems[] = 'required:confidence';
        }

        return $problems;
    }

    /**
     * The approved rule a kind exists because of, for the kinds that only exist where one applies.
     *
     * @return array{0: int|null, 1: list<string>}
     */
    private function ruleBehind(LegalEntity $entity, RecordKind $kind): array
    {
        if (! $kind->needsAnApplicableRule) {
            return [null, []];
        }

        foreach ($this->rules->answersFor($entity, (new EntityClock)->date($entity)) as $answer) {
            if ($answer->module->key === $kind->module && $answer->verdict->isYes()) {
                return [(int) $answer->version->id, []];
            }
        }

        return [null, ['no_approved_rule_applies']];
    }

    /** @return array{0: RecordKind|null, 1: list<string>} */
    private function open(ComplianceRecord $record): array
    {
        $kind = $record->definition();

        if ($kind === null || ! $this->entities->isGranted((int) $record->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        return $record->isLive() ? [$kind, []] : [$kind, ['not_open:'.$record->status]];
    }

    private function saveParts(ComplianceRecord $record, RecordPayload $payload): void
    {
        foreach ($payload->amounts as $field => $amount) {
            if ($amount === null) {
                $record->amounts()->where('field_key', $field)->delete();

                continue;
            }

            $record->amounts()->updateOrCreate(
                ['field_key' => $field],
                ['legal_entity_id' => $record->legal_entity_id, 'amount' => $amount['amount'], 'currency' => $amount['currency']],
            );
        }

        foreach ($payload->links as $relation => $ids) {
            $record->links()->where('relation', $relation)->whereNotIn('linked_record_id', $ids)->delete();

            foreach ($ids as $id) {
                $record->links()->updateOrCreate(
                    ['relation' => $relation, 'linked_record_id' => $id],
                    ['legal_entity_id' => $record->legal_entity_id],
                );
            }
        }
    }

    /** The paper an entry is read from is evidence for it, and one it named before stays on its page. */
    private function keepItsPaper(ComplianceRecord $record, User $by): void
    {
        $paper = $record->document()->first();

        if ($paper instanceof LegalDocument) {
            $this->evidence->keep($record, $paper, null, $by);
        }
    }

    /** The clock an event starts, and the duties a classed service brings, follow the record. */
    private function afterWrite(ComplianceRecord $record, RecordKind $kind, User $by): void
    {
        if ($kind->clock !== null) {
            $this->clock->run($record);
        }

        if ($kind->supplies !== [] && $record->legalEntity !== null) {
            $this->requirements->refresh($record->legalEntity, $by);
        }

        if (! $record->isLive()) {
            // A duty about an app or a service no longer in use is not owed any more.
            ComplianceRequirement::query()
                ->where('legal_entity_id', $record->legal_entity_id)
                ->where('compliance_record_id', $record->id)
                ->current()
                ->update(['retired_at' => now(), 'retired_because' => RequirementVocabulary::SUBJECT_ENDED]);
        }
    }

    /** @return array<string, mixed> */
    private function context(ComplianceRecord $record): array
    {
        return [
            'legal_entity_id' => (int) $record->legal_entity_id,
            'module' => $record->module_key,
            'kind' => $record->kind,
            'version' => (int) $record->version,
        ];
    }
}
