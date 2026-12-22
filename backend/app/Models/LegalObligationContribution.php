<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Obligations\ObligationMerge;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One rule's claim on one obligation — V4 §15's R15.10.
 *
 * A trading-and-cosmetics business files one monthly VAT return. Two approved rules may each
 * require it: the pack's general VAT rule and its cosmetics-sector rule. §15 asks for those to be
 * merged "without repeating them", and asks in the same breath that the merge keep "explicit rule
 * provenance" — so the merged obligation is not a row with the provenance thrown away. Each rule
 * that asked for the filing keeps its own line here.
 *
 * What a line says: which rule, at which version, what that version answered **on its own**, and
 * which of the entity's activities the rule read to get there. A reader looking at one obligation
 * can tell the difference between a filing two laws agree on and one resting on a single leg, and
 * between a rule that answered `no` and one that could not be evaluated at all.
 *
 * ## The obligation's answer is the combination, not the newest line
 *
 * `LegalObligation::applicability` is combined from these by {@see ObligationMerge},
 * which prefers a `yes` over an `unknown` and an `unknown` over a `no`. The reasoning is stated
 * there; what matters here is that no line is the obligation's answer by itself, and the order the
 * engine happens to walk the rules in changes nothing.
 *
 * ## `activity_code` is empty, not null, when a rule reads no activity
 *
 * A general VAT rule applies whatever the business does and reads no activity fact. Empty rather
 * than null because the unique index would otherwise treat every run as a new line — PostgreSQL
 * holds NULLs distinct — and the obligation would accumulate duplicates of its own provenance.
 *
 * `legal_entity_id` is denormalised so `LegalEntityScope` reaches this table directly rather than
 * through a join a caller can forget. A two-column foreign key onto
 * `legal_obligations (id, legal_entity_id)` is what makes that safe.
 */
class LegalObligationContribution extends Model
{
    use LegalEntityScoped;

    /** A rule that reads no activity fact contributes under this, not under null. */
    public const NO_ACTIVITY = '';

    protected $guarded = ['id'];

    /** What the rule read, encrypted. For working the answer out again, never for showing. */
    protected $hidden = ['inputs_sealed'];

    protected function casts(): array
    {
        return [
            'applicability_reason' => 'array',
            'facts_read' => 'array',
            'determined_at' => 'datetime',
        ];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'legal_rule_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    /** Whether this line names one of the entity's activities rather than applying regardless. */
    public function isActivityScoped(): bool
    {
        return $this->activity_code !== self::NO_ACTIVITY;
    }
}
