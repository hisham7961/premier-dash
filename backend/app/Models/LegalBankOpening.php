<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company asking a bank for an account, until the bank answers.
 *
 * Not the account. That is a protected fact, recorded when there is one, and a request that was
 * refused leaves its reason here and no account anywhere.
 */
class LegalBankOpening extends Model
{
    use LegalEntityScoped;

    public const REQUESTED = 'requested';

    public const IN_REVIEW = 'in_review';

    public const OPENED = 'opened';

    public const REFUSED = 'refused';

    /** The company stopped asking. Without it, the only way to end a request would be to record a refusal nobody gave. */
    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [self::REQUESTED, self::IN_REVIEW, self::OPENED, self::REFUSED, self::WITHDRAWN];

    protected $table = 'legal_bank_openings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requested_on' => 'date', 'review_started_on' => 'date', 'decided_on' => 'date', 'checklist' => 'array'];
    }

    public function isAnswered(): bool
    {
        return $this->decided_on !== null;
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** The account the bank opened, where it did. */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LegalEntityFact::class, 'legal_entity_fact_id');
    }

    public function causedByAct(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'caused_by_act_id');
    }
}
