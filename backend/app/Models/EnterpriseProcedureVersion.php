<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use App\Models\Concerns\WrittenInVersions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One version of how something is done: its words or the paper they stand in, its steps, and from when to when it held. */
class EnterpriseProcedureVersion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;
    use WrittenInVersions;

    public const PERSON = 'person';

    public const EMPLOYEE = 'employee';

    public const MODEL = 'model';

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'steps' => 'array', 'needs_then' => 'array', 'writers' => 'array', 'from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'review_on' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'forgotten_at' => 'immutable_datetime', 'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<EnterpriseProcedure, $this> */
    public function procedure(): BelongsTo
    {
        return $this->belongsTo(EnterpriseProcedure::class, 'enterprise_procedure_id');
    }

    /** @return BelongsTo<LegalDocumentExtraction, $this> what its paper was read as when it was asked for */
    public function reading(): BelongsTo
    {
        return $this->belongsTo(LegalDocumentExtraction::class, 'legal_document_extraction_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function legalDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class);
    }
}
