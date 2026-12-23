<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ReadByHolders;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One document of a company of the group beside the document another of its companies holds for the
 * same dealing.
 *
 * It is a proposal until a person verifies it, and nothing is taken out of a figure on a proposal. A
 * refused pair stays, so it is not proposed again.
 */
#[ScopedBy([ConsolidationScope::class])]
class ConsolidationMatch extends Model implements ReadByHolders
{
    public const CANDIDATE = 'candidate';

    public const VERIFIED = 'verified';

    public const REFUSED = 'refused';

    public const STATES = [self::CANDIDATE, self::VERIFIED, self::REFUSED];

    /** Somebody put the two together by hand, without the finding proposing it. */
    public const CHOSEN = 'chosen_by_a_person';

    public const BASES = ['linked_by_a_person', 'same_reference', 'same_amount_and_near_date', self::CHOSEN];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['remarks' => 'array', 'decided_at' => 'datetime'];
    }

    /** Both sides are shown together, so it takes both companies. */
    public function whereHeld(Builder $records, array $held): void
    {
        $records->whereIn('consolidation_matches.seller_company_id', $held)->whereIn('consolidation_matches.buyer_company_id', $held);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ConsolidationGroup::class, 'consolidation_group_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
