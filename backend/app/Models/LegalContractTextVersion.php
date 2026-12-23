<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved version of a template or of a draft, clause by clause.
 *
 * Never changed once saved, which a trigger holds: an approval names a version by the hash of its
 * words, and what was approved has to be there to read again.
 */
class LegalContractTextVersion extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_contract_text_versions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'clauses' => 'array',
            'filled' => 'array',
            'open_places' => 'integer',
            'by_model' => 'integer',
            'gives_an_amount' => 'boolean',
            'erased_at' => 'datetime',
            'written_at' => 'datetime',
        ];
    }

    public function text(): BelongsTo
    {
        return $this->belongsTo(LegalContractText::class, 'legal_contract_text_id');
    }

    /** The paper of this version in the archive. */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /** The approval it was given. A request that was refused is not here. */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }
}
