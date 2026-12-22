<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A proposal that two rules are the same filing, waiting for somebody to decide — §15's R15.12.
 *
 * §15 verbatim: "do not treat similar rules as identical without review". The two mistakes are
 * symmetrical and both expensive. Merging two rules that are not the same filing hides one of them,
 * which is §4's false clean bill. Leaving two that are the same duplicates the filing, both due on
 * the same day, and filing one leaves the other overdue for ever.
 *
 * A model can say which is more likely and cannot say which is true (§35: "an AI suggestion is not
 * law"), so `raised_by_kind` records whether a person or a proposal raised it and a holder of
 * `legal.approve_rules` decides. Approving it is the only way, other than a curator writing it
 * directly, that `legal_rules.obligation_identity` is ever set.
 *
 * Not scoped by legal entity: a review is about two rules in a country pack, which is public
 * knowledge about a country, exactly as the packs and jurisdictions are. What an entity owes
 * because of it is scoped; the question itself is not.
 */
class LegalRuleMergeReview extends Model
{
    /** Raised by a person who read both rules. */
    public const PERSON = 'person';

    /** Raised by a model that noticed a resemblance. A proposal, never a decision. */
    public const AI_PROPOSED = 'ai_proposed';

    /** @var list<string> */
    public const RAISED_BY_KINDS = [self::PERSON, self::AI_PROPOSED];

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED, self::WITHDRAWN];

    /** The statuses a review may still be decided from. */
    public const OPEN = [self::PENDING];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(CountryPack::class, 'country_pack_id');
    }

    /** The rule whose identity wins. Named rather than computed — see the migration. */
    public function canonicalRule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'canonical_rule_id');
    }

    public function candidateRule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'candidate_rule_id');
    }

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Whether a model proposed this pair rather than a person. Never changes who may approve it. */
    public function wasProposedByAModel(): bool
    {
        return $this->raised_by_kind === self::AI_PROPOSED;
    }
}
