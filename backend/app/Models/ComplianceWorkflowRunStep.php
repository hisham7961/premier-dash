<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One step of one run, as the workflow asked for it on the day the run began. */
class ComplianceWorkflowRunStep extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'needs_evidence' => 'boolean',
            'needs_approval' => 'boolean',
            'due_on' => 'date',
            'carried_out_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ComplianceWorkflowRun::class, 'compliance_workflow_run_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function carriedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'carried_out_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ComplianceEvidence::class, 'compliance_workflow_run_step_id');
    }
}
