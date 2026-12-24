<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of an opportunity: from where to where, who answers for it, and the yes it took. */
class StrategyOpportunityMove extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    /** It went to another stage. */
    public const STEP = 'step';

    /** Money or an outside step inside the stage it stands in. */
    public const MANDATE = 'mandate';

    /** Something new opened a case that was settled. */
    public const REOPENED = 'reopened';

    public const KINDS = [self::STEP, self::MANDATE, self::REOPENED];

    public const MADE = 'made';

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said' => 'array', 'asked' => 'array', 'due_on' => 'immutable_date', 'is_outside' => 'boolean', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(StrategyOpportunity::class, 'opportunity_id');
    }

    /** @return BelongsTo<StrategyPaperVersion, $this> */
    public function paperVersion(): BelongsTo
    {
        return $this->belongsTo(StrategyPaperVersion::class, 'paper_version_id');
    }

    /** @return BelongsTo<StrategyOpportunitySign, $this> */
    public function sign(): BelongsTo
    {
        return $this->belongsTo(StrategyOpportunitySign::class, 'sign_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
