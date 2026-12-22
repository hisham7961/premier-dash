<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One record of an entity naming another of the same entity: a service and its agreement.
 *
 * Both ends carry the entity in their foreign key, so a link can never reach across companies.
 */
class ComplianceRecordLink extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function linked(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'linked_record_id');
    }
}
