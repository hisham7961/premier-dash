<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody asking for something to be done about a finding — V4 §11's R11.25.
 *
 * > *"The audit must never write to Odoo or to the accounting source… remediation is recorded as a
 * > request against the finding, in Premier's own tables, and the source stays read-only."*
 *
 * A note, a state and who asked. What it deliberately has no room for is an instruction: no column
 * names a source record to change, there is no correction payload, and nothing in the platform reads
 * this table in order to act on it. The point of the shape is that under pressure — a release where
 * somebody wants one-click correction — there is nowhere to put the edit without a migration and the
 * argument that goes with it.
 *
 * The four states are a person's workflow, not the platform's: `requested`, `in_progress`, `done`,
 * `declined`. `done` means a person says they dealt with it, and nothing here verifies that; the
 * next audit run is what verifies it, which is the whole idea of a *continuous* audit.
 */
class LegalAuditRemediationRequest extends Model
{
    use LegalEntityScoped;

    public const REQUESTED = 'requested';

    public const IN_PROGRESS = 'in_progress';

    /** A person says they dealt with it. The next run is what checks. */
    public const DONE = 'done';

    public const DECLINED = 'declined';

    /** @var list<string> */
    public const STATES = [self::REQUESTED, self::IN_PROGRESS, self::DONE, self::DECLINED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime'];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(LegalAuditFinding::class, 'legal_audit_finding_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
