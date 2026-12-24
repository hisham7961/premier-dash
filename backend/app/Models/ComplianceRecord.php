<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entry in a compliance register: a policy, a permit, a processing activity, an incident.
 *
 * `kind` names its declaration in {@see RecordKindRegistry}, which says what `data` and
 * `personal_data` hold. Anything that describes a person is in `personal_data`, encrypted by the
 * cast and hidden from every serialisation, so a page shows it only by asking for it by name.
 */
class ComplianceRecord extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $hidden = ['personal_data'];

    protected function casts(): array
    {
        return [
            'personal_data' => 'encrypted:array',
            'personal_data_erased_at' => 'datetime',
            'retain_until' => 'date',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'due_on' => 'date',
            'review_on' => 'date',
            'occurred_at' => 'datetime',
            'known_at' => 'datetime',
            'cited_page' => 'integer',
            'cited_line' => 'integer',
            'confidence' => 'decimal:4',
            'confirmed_at' => 'datetime',
            'version' => 'integer',
            'superseded_at' => 'datetime',
        ];
    }

    /** An object even when nothing is in it: PHP writes an empty array as a list, and a list has no fields. */
    protected function data(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $stored): array => $stored === null ? [] : (array) json_decode($stored, true, 512, JSON_THROW_ON_ERROR),
            set: static fn (?array $value): string => json_encode((object) ($value ?? []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    public function definition(): ?RecordKind
    {
        return RecordKindRegistry::get((string) $this->kind);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by')->withTrashed();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function parentRecord(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_record_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_record_id');
    }

    public function amounts(): HasMany
    {
        return $this->hasMany(ComplianceRecordAmount::class, 'compliance_record_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ComplianceRecordLink::class, 'compliance_record_id');
    }

    public function linkedFrom(): HasMany
    {
        return $this->hasMany(ComplianceRecordLink::class, 'linked_record_id');
    }

    public function deadlines(): HasMany
    {
        return $this->hasMany(ComplianceRecordDeadline::class, 'compliance_record_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ComplianceEvidence::class, 'compliance_record_id');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(ComplianceRequirement::class, 'compliance_record_id');
    }

    /** The current version of anything still counted: not closed, retired or replaced. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', RecordVocabulary::LIVE);
    }

    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    public function isLive(): bool
    {
        return in_array($this->status, RecordVocabulary::LIVE, true);
    }

    /** What a machine read stays unusable until a person has confirmed it. */
    public function awaitsConfirmation(): bool
    {
        return self::isASuggestion($this->provenance, $this->confirmed_at);
    }

    /** The same of a row that was read without the rest of its record. */
    public static function isASuggestion(?string $provenance, mixed $confirmedAt): bool
    {
        return $provenance === RecordVocabulary::EXTRACTED && $confirmedAt === null;
    }

    /** The value of one declared field, wherever it is kept. Amounts and links are relations. */
    public function fieldValue(string $key): mixed
    {
        $field = $this->definition()?->field($key);

        if ($field === null) {
            return null;
        }

        if ($field->column !== null) {
            return $this->getAttribute($field->column);
        }

        $bag = $field->personal ? $this->personal_data : $this->data;

        return is_array($bag) ? ($bag[$key] ?? null) : null;
    }
}
