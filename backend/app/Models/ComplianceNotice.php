<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A drafted notice about a breach, or a drafted answer to a person about their own data.
 *
 * Who it is for and what it says are ciphertext in the table and hidden from every serialisation.
 */
class ComplianceNotice extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $hidden = ['recipient', 'body'];

    protected function casts(): array
    {
        return [
            'recipient' => 'encrypted',
            'body' => 'encrypted',
            'erased_at' => 'datetime',
            'given_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    public function proof(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'proof_document_id');
    }

    public function drafter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'drafted_by')->withTrashed();
    }
}
