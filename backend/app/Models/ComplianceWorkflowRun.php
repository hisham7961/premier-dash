<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One time a workflow is carried out. */
class ComplianceWorkflowRun extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'ended_at' => 'datetime'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ComplianceWorkflow::class, 'compliance_workflow_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ComplianceWorkflowRunStep::class, 'compliance_workflow_run_id')->orderBy('position');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ComplianceRequirement::class, 'compliance_requirement_id');
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('state', WorkflowVocabulary::RUNNING);
    }

    public function isRunning(): bool
    {
        return $this->state === WorkflowVocabulary::RUNNING;
    }
}
