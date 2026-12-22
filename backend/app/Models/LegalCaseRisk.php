<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Cases\CaseVocabulary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a case concerns — V4 §21 R21.18's first two chain steps.
 *
 * Its own table rather than a column on either side, because one case commonly concerns several
 * risks — a proceeding about a quarter's filings concerns each late return — and one risk is
 * commonly concerned by several cases.
 *
 * `link` is what keeps the chain legible. A flat "related" link would record that an objection and a
 * penalty have something to do with each other; `contests_penalty` records which way round, which
 * is the whole of R21.18's *"an objection records the penalty it contests"*.
 *
 * No scope trait: the row is reached through its case or its risk, both of which carry
 * `LegalEntityScope`, and the two composite foreign keys mean the three ids can never disagree
 * about whose they are.
 */
class LegalCaseRisk extends Model
{
    protected $table = 'legal_case_risks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'legal_case_id');
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    /** Whether this link is the one R21.18 names: the objection to a penalty. */
    public function contestsPenalty(): bool
    {
        return (string) $this->link === CaseVocabulary::CONTESTS_PENALTY;
    }
}
