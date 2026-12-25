<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One check of one going through the gate, with what it saw. Only added to. It holds no figure, name or sentence of the result. */
class WorkforceCheck extends Model
{
    use KeptInAnOffice;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['saw' => 'array', 'created_at' => 'immutable_datetime', 'office_id' => 'integer', 'order_id' => 'integer', 'deliverable_id' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'plan_version' => 'integer'];
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }
}
