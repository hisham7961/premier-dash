<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Steps a business decided to follow, in order, once or every period. */
class ComplianceWorkflow extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ComplianceWorkflowStep::class, 'compliance_workflow_id')->orderBy('position');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ComplianceWorkflowRun::class, 'compliance_workflow_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', WorkflowVocabulary::ACTIVE);
    }
}
