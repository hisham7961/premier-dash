<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What somebody could do about a change, naming the rule version and the article it concerns.
 *
 * Accepting one at most drafts a new rule version, which still has to be reviewed, cited, approved
 * and put in force like any other. Until then it has changed nothing.
 */
class LegalChangeRecommendation extends Model
{
    public const REVIEW_RULE = 'review_rule';

    public const AMEND_RULE = 'amend_rule';

    public const END_RULE = 'end_rule';

    public const NEW_RULE = 'new_rule';

    public const RECORD_TEXT = 'record_text';

    public const KINDS = [self::REVIEW_RULE, self::AMEND_RULE, self::END_RULE, self::NEW_RULE, self::RECORD_TEXT];

    /** Worked out by this platform from which rules cite the source. */
    public const DERIVED = 'derived';

    public const PERSON = 'person';

    public const AI_PROPOSED = 'ai_proposed';

    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'proposed' => 'array',
            'decided_at' => 'immutable_datetime',
            'confidence' => 'decimal:3',
        ];
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(LegalSourceChange::class, 'legal_source_change_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'legal_rule_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function draftedVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'drafted_version_id');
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
