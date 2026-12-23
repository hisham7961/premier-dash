<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a person decided about one thing read in the paper an entry rests on: taken over, or left.
 */
class ComplianceRecordReading extends Model
{
    use LegalEntityScoped;

    public const TAKEN = 'taken';

    public const LEFT = 'left';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /** The entry a clause became, under the one it was read for. */
    public function became(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'became_record_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
