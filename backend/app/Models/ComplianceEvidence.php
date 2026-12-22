<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document relied on for one thing, as it was at that moment: an entry, a requirement, a judgement,
 * a step of a workflow, a test of a control, a failure put right or a notice somebody gave.
 *
 * The version and the digest are copied when the link is made. A document that has since been
 * replaced is a different document, and the page can say so because this row remembers.
 */
class ComplianceEvidence extends Model
{
    use LegalEntityScoped;

    protected $table = 'compliance_evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ComplianceRequirement::class, 'compliance_requirement_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(ComplianceAssessment::class, 'compliance_assessment_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ComplianceWorkflowRunStep::class, 'compliance_workflow_run_step_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(ComplianceControlTest::class, 'compliance_control_test_id');
    }

    public function failure(): BelongsTo
    {
        return $this->belongsTo(ComplianceControlException::class, 'compliance_control_exception_id');
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(ComplianceNotice::class, 'compliance_notice_id');
    }

    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by')->withTrashed();
    }
}
