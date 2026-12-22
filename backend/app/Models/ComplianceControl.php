<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One internal control, complete or honestly not — V4 §24 (R24.26).
 *
 * ## A control that is missing a part says so, rather than being refused
 *
 * R24.26 names five parts — objective, the risk or obligation addressed, a named owner, the
 * evidence required, a test frequency — and then: *"a control missing any of these five is
 * incomplete and must report itself as incomplete."*
 *
 * So the five columns are nullable and {@see self::missingParts()} derives which are absent. The
 * alternative, a NOT NULL on each, makes the sentence unreachable: a half-defined control could
 * not be stored, so it would live in a spreadsheet, or be stored with a placeholder owner and an
 * empty evidence list that reads as complete. The requirement is to hold the row and tell the
 * truth about it.
 *
 * ## An incomplete control is excluded from coverage, not counted as failing
 *
 * Both directions matter. Counting it as failing would overstate the problem and invite somebody
 * to "fix" the count by deleting the definition; counting it as passing is the reassuring lie §4
 * exists to forbid. It is excluded from numerator and denominator alike and reported separately,
 * which is the same thing the compliance score does with an obligation whose applicability nobody
 * could decide.
 */
class ComplianceControl extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'required_evidence' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function tests(): HasMany
    {
        return $this->hasMany(ComplianceControlTest::class, 'compliance_control_id');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(ComplianceControlException::class, 'compliance_control_id');
    }

    /**
     * Which of R24.26's five parts this definition does not have.
     *
     * Returned as a list rather than a boolean so the API can name them: "incomplete" with no
     * detail is a state nobody can act on, and whoever has to finish the definition needs to know
     * which part is missing without opening an editor to find out.
     *
     * @return list<string>
     */
    public function missingParts(): array
    {
        $missing = [];

        if ($this->objective === null || trim((string) $this->objective) === '') {
            $missing[] = 'objective';
        }

        // Either reference satisfies the part. A control over a statutory filing points at the
        // obligation; one over a detected exposure points at the risk.
        if ($this->legal_obligation_id === null && $this->legal_risk_id === null) {
            $missing[] = 'addresses_a_risk_or_obligation';
        }

        if ($this->owner_user_id === null) {
            $missing[] = 'owner';
        }

        // An empty list is "not defined", which is why the column defaults to `[]` rather than to
        // null: the absence of a requirement and a requirement of nothing are the same here, and
        // both mean nobody has said what evidence this control produces.
        if ($this->required_evidence === null || $this->required_evidence === []) {
            $missing[] = 'required_evidence';
        }

        if ($this->test_frequency === null) {
            $missing[] = 'test_frequency';
        }

        return $missing;
    }

    public function isComplete(): bool
    {
        return $this->missingParts() === [];
    }

    /**
     * The controls in use. A retired definition keeps its past tests as evidence of past control.
     *
     * @param  Builder<ComplianceControl>  $query
     * @return Builder<ComplianceControl>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ControlVocabulary::ACTIVE);
    }
}
