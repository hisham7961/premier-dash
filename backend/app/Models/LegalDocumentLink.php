<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One document bearing on one other record of the same legal person.
 *
 * A column for each kind of record and a CHECK that exactly one is filled, so every link is a real
 * foreign key. {@see KINDS} is the list, and the word each kind is called by on the wire.
 */
class LegalDocumentLink extends Model
{
    use LegalEntityScoped;

    /** @var array<string, array{0: string, 1: class-string<Model>}> kind => [column, model] */
    public const KINDS = [
        'obligation' => ['legal_obligation_id', LegalObligation::class],
        'correspondence' => ['legal_correspondence_id', LegalCorrespondence::class],
        'case' => ['legal_case_id', LegalCase::class],
        'risk' => ['legal_risk_id', LegalRisk::class],
        'governance_act' => ['legal_governance_act_id', LegalGovernanceAct::class],
        'control' => ['compliance_control_id', ComplianceControl::class],
        'registration' => ['legal_entity_registration_id', LegalEntityRegistration::class],
        'establishment' => ['legal_entity_establishment_id', LegalEntityEstablishment::class],
    ];

    public $timestamps = false;

    protected $table = 'legal_document_links';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by')->withTrashed();
    }

    public function kind(): string
    {
        foreach (self::KINDS as $kind => [$column]) {
            if ($this->getAttribute($column) !== null) {
                return $kind;
            }
        }

        return 'unknown';
    }

    /** The record on the other end, read through its own scope. */
    public function target(): ?Model
    {
        [$column, $model] = self::KINDS[$this->kind()] ?? [null, null];

        return $column === null ? null : $model::query()->whereKey($this->getAttribute($column))->first();
    }
}
