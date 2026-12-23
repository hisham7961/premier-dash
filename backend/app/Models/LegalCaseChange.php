<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One correction of a case that is under way: an adjournment with the paper that says so, or an entry
 * that was wrong. The day it was before stays here.
 *
 * A sentence is named and not repeated, so `changes` holds nothing for it. Rows are only added.
 *
 * @property int $id
 * @property int $legal_case_id
 * @property string $kind
 * @property array<string, array{from: mixed, to: mixed}|null> $changes
 * @property string $reason
 * @property ?string $paper
 */
class LegalCaseChange extends Model
{
    use LegalEntityScoped;

    /** A court or an authority moved a day, or let something be done later. */
    public const ADJOURNED = 'adjourned';

    /** What is written here was wrong or not complete. */
    public const CORRECTED = 'corrected';

    public const KINDS = [self::ADJOURNED, self::CORRECTED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<LegalCase, $this> */
    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'legal_case_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }

    /** @return BelongsTo<LegalCorrespondence, $this> */
    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'correspondence_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
