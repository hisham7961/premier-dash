<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * LOCAL ONLY. A cash event somebody expects, which no record in Odoo knows about.
 *
 * V3 §35 lists "local approved planning assumptions" among the statement's inputs. This is that
 * input: entered by a person, approved by a person, and published in the statement's assumed chain
 * rather than beside the documents. The row carries none of the three columns a mirror table has —
 * `odoo_connection_id`, `odoo_id`, `synced_at` — which is the structural statement that it is ours.
 *
 * The money never changes. `status` is the only mutable column, and every other field is the figure
 * somebody approved. To plan a different amount an owner withdraws this row and enters another, so
 * an approval always refers to what was in front of the approver.
 */
class CashFlowAssumption extends Model
{
    /** Entered, and waiting for somebody with the authority to decide. In no statement. */
    public const PROPOSED = 'proposed';

    /** §35's "approved planning assumption": in the assumed chain, in no recorded figure. */
    public const APPROVED = 'approved';

    /** Decided against. Kept, so the decision survives, and counted nowhere. */
    public const REJECTED = 'rejected';

    /** Withdrawn after the fact — the plan changed, or it happened and is now a document. */
    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [self::PROPOSED, self::APPROVED, self::REJECTED, self::WITHDRAWN];

    /** What a later decision may set. `proposed` is where a row starts and cannot return to. */
    public const DECISIONS = [self::APPROVED, self::REJECTED, self::WITHDRAWN];

    /** Money the business expects to receive. */
    public const INFLOW = 'inflow';

    /** Money the business expects to pay. */
    public const OUTFLOW = 'outflow';

    public const DIRECTIONS = [self::INFLOW, self::OUTFLOW];

    protected $table = 'cash_flow_assumptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expected_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'amount' => 'decimal:6',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
