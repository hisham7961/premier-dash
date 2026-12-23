<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Evidence\EvidenceDisclosure;
use App\Domain\Legal\Modules\Sanctions\ListedParties;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Models\Approval;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordDeadline;
use App\Models\ComplianceRecordLink;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What one reader may see of a compliance record, and the only place a record becomes an answer.
 *
 * A field that describes a person says it is withheld instead of going missing, and so does money.
 * Neither is ever a zero or an empty box.
 */
final readonly class RecordDisclosure
{
    /** What reading a record needs loaded. */
    public const WITH = [
        'legalEntity', 'jurisdiction', 'authority', 'owner:id,name', 'amounts', 'links.linked.approval', 'links.linked.amounts',
        'links.linked.links', 'approval.decider:id,name', 'approval.requester:id,name', 'confirmer:id,name',
        'document.attachment', 'ruleVersion.rule', 'deadlines.jurisdiction',
        'deadlines.ruleVersion.rule', 'recorder:id,name', 'evidence.document.attachment',
    ];

    public function __construct(
        public bool $people,
        public bool $money,
        private EvidenceDisclosure $evidence,
        /** An amount read in an entry's paper beside the one the entry holds: what both of them cost. */
        public bool $moneyInPapers = false,
        private ListedParties $listed = new ListedParties,
    ) {}

    public static function visibleTo(User $user): self
    {
        return new self(
            people: $user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            money: $user->hasPermission(Permissions::FINANCE_VIEW),
            evidence: EvidenceDisclosure::visibleTo($user),
            moneyInPapers: $user->firstMissing([Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]) === null,
        );
    }

    /** @return array<string, mixed> One line of a register. */
    public function line(ComplianceRecord $record, ?CarbonImmutable $today = null): array
    {
        $today ??= RecordPosition::dayOf($record);
        $kind = $record->definition();
        $position = RecordPosition::of($record, $today);
        $statuses = RecordVocabulary::statusLabels();
        $standings = RecordVocabulary::standingLabels();
        $decision = $kind?->decided === true ? RecordDecision::of($record) : null;

        return [
            'id' => (int) $record->id,
            'module' => $record->module_key,
            'kind' => $record->kind,
            'kind_label' => $kind?->label,
            'kind_label_ar' => $kind?->labelAr,
            'label' => $record->label,
            'label_ar' => $record->label_ar ?? $record->label,
            'names_people' => $kind?->namesPeople ?? false,
            'reference' => $record->reference,
            'jurisdiction' => self::place($record->jurisdiction),
            'activity_code' => $record->activity_code,
            'status' => $record->status,
            'status_label' => $statuses[$record->status]['en'],
            'status_label_ar' => $statuses[$record->status]['ar'],
            'standing' => $position->standing,
            'standing_label' => $standings[$position->standing]['en'],
            'standing_label_ar' => $standings[$position->standing]['ar'],
            'days_left' => $position->daysLeft,
            'missing' => $position->missing,
            'counts' => RecordPosition::counts($record, $today),
            'findings' => RecordFindings::of($record, $today),
            'starts_on' => $record->starts_on?->toDateString(),
            'ends_on' => $record->ends_on?->toDateString(),
            'due_on' => $record->due_on?->toDateString(),
            'review_on' => $record->review_on?->toDateString(),
            'occurred_at' => $record->occurred_at?->toIso8601String(),
            'known_at' => $record->known_at?->toIso8601String(),
            'owner' => $record->owner === null ? null : ['id' => (int) $record->owner->id, 'name' => $record->owner->name],
            'awaits_confirmation' => $record->awaitsConfirmation(),
            'decision' => $decision?->state,
            'version' => (int) $record->version,
            'parent_record_id' => $record->parent_record_id === null ? null : (int) $record->parent_record_id,
            // The words of the paper it was read from, and where in it they are. A line of a paper can
            // carry somebody's name whatever it is about, so the words are for whoever may read those.
            'citation' => $this->people ? $record->citation : null,
            'citation_withheld' => ! $this->people && $record->citation !== null,
            'cited_page' => $record->cited_page,
            'cited_line' => $record->cited_line,
            'cited_section' => $record->cited_section,
            'fields' => $this->fields($record, $kind),
            'listed' => $this->people ? $this->listed($record, $kind) : [],
        ];
    }

    /**
     * Whom the entry names that somebody confirmed to be on a sanctions list.
     *
     * @return list<array<string, mixed>>
     */
    private function listed(ComplianceRecord $record, ?RecordKind $kind): array
    {
        $marks = [];

        foreach ($kind?->fields ?? [] as $field) {
            if (in_array($field->type, [RecordField::TEXT, RecordField::WORDS], true)) {
                array_push($marks, ...$this->listed->marksAmong((int) $record->legal_entity_id, $record->fieldValue($field->key)));
            }
        }

        return $marks;
    }

    /**
     * An entry as another one names it: enough to open it and to see whether it still stands.
     *
     * @return array<string, mixed>
     */
    public static function brief(ComplianceRecord $record, ?CarbonImmutable $today = null): array
    {
        $standing = RecordPosition::of($record, $today)->standing;
        $words = RecordVocabulary::standingLabels()[$standing];

        return [
            'id' => (int) $record->id,
            'module' => $record->module_key,
            'label' => $record->label,
            'label_ar' => $record->label_ar ?? $record->label,
            'reference' => $record->reference,
            'standing' => $standing,
            'standing_label' => $words['en'],
            'standing_label_ar' => $words['ar'],
            'ends_on' => $record->ends_on?->toDateString(),
        ];
    }

    /** @return array<string, mixed> The whole record. */
    public function full(ComplianceRecord $record, ?CarbonImmutable $today = null): array
    {
        $rule = $record->ruleVersion;

        return [
            ...$this->line($record, $today),
            'module_label' => ComplianceModuleRegistry::get((string) $record->module_key)?->label,
            'module_label_ar' => ComplianceModuleRegistry::get((string) $record->module_key)?->labelAr,
            'authority' => $record->authority === null ? null : [
                'id' => (int) $record->authority->id,
                'name' => $record->authority->name,
                'name_ar' => $record->authority->name_ar ?? $record->authority->name,
            ],
            'document' => $this->evidence->document($record->document),
            // Its own paper is said once, above. What else was relied on follows.
            'evidence' => $record->evidence
                ->reject(static fn (ComplianceEvidence $row): bool => $row->legal_document_id === $record->legal_document_id)
                ->map(fn (ComplianceEvidence $row): array => $this->evidence->line($row))->values()->all(),
            'provenance' => $record->provenance,
            'confidence' => $record->confidence,
            'confirmed_by' => $record->confirmer?->name,
            'confirmed_at' => $record->confirmed_at?->toIso8601String(),
            'decided' => $record->definition()?->decided === true ? $this->decision(RecordDecision::of($record)) : null,
            'rule' => self::rule($rule),
            'deadlines' => $record->deadlines->map(static function (ComplianceRecordDeadline $line): array {
                $because = RecordVocabulary::clockWords((string) $line->state, $line->absent_because);

                return [
                    'jurisdiction' => self::place($line->jurisdiction),
                    'state' => $line->state,
                    'due_on' => $line->due_on?->toDateString(),
                    'timezone' => $line->due_timezone,
                    'counted_from' => $line->counted_from?->toIso8601String(),
                    'because' => $because['en'] ?? null,
                    'because_ar' => $because['ar'] ?? null,
                    'rule' => self::rule($line->ruleVersion),
                ];
            })->values()->all(),
            'retain_until' => $record->retain_until?->toDateString(),
            'personal_data_erased_at' => $record->personal_data_erased_at?->toIso8601String(),
            'supersedes_id' => $record->supersedes_id === null ? null : (int) $record->supersedes_id,
            'superseded_by_id' => $record->superseded_by_id === null ? null : (int) $record->superseded_by_id,
            'recorded_by' => $record->recorder?->name,
            'recorded_at' => $record->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function decision(RecordDecision $decision): array
    {
        $words = RecordVocabulary::decisionLabels()[$decision->state];

        return [
            'state' => $decision->state,
            'label' => $words['en'],
            'label_ar' => $words['ar'],
            'changed_since' => $decision->changedSince,
            'approval_id' => $decision->approval instanceof Approval ? (int) $decision->approval->id : null,
            'requested_by' => $decision->approval?->requester?->name,
            'requested_at' => $decision->approval?->requested_at?->toIso8601String(),
            'decided_by' => $decision->decidedAt() === null ? null : $decision->approval?->decider?->name,
            'decided_at' => $decision->decidedAt()?->toIso8601String(),
            'reason' => $decision->decidedAt() === null ? null : $decision->approval?->decision_note,
        ];
    }

    /**
     * The declared fields with their values, in the order they were declared.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(ComplianceRecord $record, ?RecordKind $kind): array
    {
        $lines = [];

        foreach ($kind?->fields ?? [] as $field) {
            $withheld = ($field->personal && ! $this->people && $record->personal_data !== null)
                || ($field->type === RecordField::AMOUNT && ! $this->money && $record->amounts->contains('field_key', $field->key))
                || (! $this->people && $this->repeatsThePassage($record, $field));

            $lines[] = [
                'key' => $field->key,
                'value' => $withheld ? LegalFactKey::MASK : $this->value($record, $field),
                'withheld' => $withheld,
                'erased' => $field->personal && $record->personal_data_erased_at !== null,
            ];
        }

        return $lines;
    }

    /**
     * Whether a field holds words of the paper as they stand there. Those are withheld with the
     * passage, while what somebody wrote in their own words is there to be read. Where the passage
     * went with its paper there is nothing left to compare with, and the words stay withheld.
     */
    private function repeatsThePassage(ComplianceRecord $record, RecordField $field): bool
    {
        if ($field->type !== RecordField::NOTE || ($record->citation === null && $record->cited_line === null)) {
            return false;
        }

        $plain = static fn (mixed $words): string => trim(preg_replace('/\s+/u', ' ', (string) $words) ?? '');
        [$held, $passage] = [$plain($record->fieldValue($field->key)), $plain($record->citation)];

        return $held !== '' && ($passage === '' || str_contains($passage, $held) || str_contains($held, $passage));
    }

    private function value(ComplianceRecord $record, RecordField $field): mixed
    {
        if ($field->type === RecordField::AMOUNT) {
            $amount = $record->amounts->firstWhere('field_key', $field->key);

            return $amount === null ? null : ['amount' => WrittenAmount::of((string) $amount->amount, $amount->currency), 'currency' => $amount->currency];
        }

        if ($field->type === RecordField::RECORDS) {
            return $record->links
                ->where('relation', $field->key)
                ->map(static fn (ComplianceRecordLink $link): ?array => $link->linked === null ? null : self::brief($link->linked))
                ->filter()
                ->values()
                ->all();
        }

        $value = $record->fieldValue($field->key);

        if ($field->type === RecordField::JURISDICTIONS) {
            return self::countries(is_array($value) ? $value : []);
        }

        return match ($field->type) {
            RecordField::DATE => $field->column === null ? $value : $value?->toDateString(),
            RecordField::MOMENT => $field->column === null ? $value : $value?->toIso8601String(),
            RecordField::PLACE => is_string($value) ? Places::named($value) : null,
            RecordField::PLACES => is_array($value) ? array_map(Places::named(...), array_values($value)) : null,
            default => $value,
        };
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array<string, mixed>>
     */
    private static function countries(array $ids): array
    {
        return $ids === [] ? [] : Jurisdiction::query()->whereIn('id', $ids)->orderBy('name')->get()
            ->map(static fn (Jurisdiction $row): ?array => self::place($row))->all();
    }

    /** @return array{version_id: int, title: string|null, title_ar: string|null, in_force_from: string|null}|null */
    private static function rule(?LegalRuleVersion $version): ?array
    {
        return $version === null ? null : [
            'version_id' => (int) $version->id,
            'title' => $version->rule?->title,
            'title_ar' => $version->rule?->title_ar ?? $version->rule?->title,
            'in_force_from' => $version->effective_from?->toDateString(),
        ];
    }

    /** @return array{id: int, name: string, name_ar: string}|null */
    public static function place(?Jurisdiction $jurisdiction): ?array
    {
        return $jurisdiction === null ? null : [
            'id' => (int) $jurisdiction->id,
            'name' => (string) $jurisdiction->name,
            'name_ar' => (string) ($jurisdiction->name_ar ?? $jurisdiction->name),
        ];
    }
}
