<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One amount on a compliance record, exact and in its own currency.
 *
 * A row per figure, because a policy has a limit and a premium. Nothing adds two of them.
 */
class ComplianceRecordAmount extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:6'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }
}
