<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleVerdict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the law said about one question, in one period, on evidence somebody cited.
 *
 * This is the row §33's M2 acceptance is about — "synthetic rules tested; real rules have official
 * evidence and approval status; draft rules cannot activate" — and all three of those are database
 * constraints rather than intentions:
 *
 * - `legal_rule_versions_active_is_approved` requires an active row to name an approval.
 * - `legal_rule_versions_cites_its_source` refuses to activate a row with no citation, or whose cited
 *   source versions are none of them citable. Synthetic packs are exempt, because there is no
 *   official text behind a test fixture to cite.
 * - `legal_rule_versions_ai_cannot_activate` refuses an active row whose provenance is `ai_proposed`.
 *   §7 lets a model propose a rule; §29 requires a human to be the one who makes it law. The
 *   provenance has to be rewritten to `human` by whoever takes responsibility for it, which is a
 *   deliberate act and an audited one.
 * - `legal_rule_versions_active_is_frozen` raises on any change to the expression, the inputs, the
 *   outcome, the dates, the digest, the provenance or the review of a row that is already active.
 *
 * Together those mean a figure a reader sees came from a reviewed rule, that rule named the text it
 * came from, and nothing has moved since. §35's non-negotiables are not re-implemented in PHP
 * anywhere; this is where they live.
 *
 * ## The expression is data, and so is the answer
 *
 * `expression` is a tree in {@see RuleExpression}'s grammar — no code, no SQL, nothing anybody later
 * runs as a string. `inputs` declares the typed evidence it may read. `outcome` says what follows when
 * it holds, in the shape `RuleOutcome` allows for the rule's kind.
 * `expression_digest` is what makes §4's "changes invalidate approval" mechanical: a reviewer approved
 * a specific tree, and a different tree has a different digest.
 *
 * `confidence` exists only on a proposal. `legal_rule_versions_confidence_is_a_proposal` refuses it on
 * a human-authored row, because a number attached to a reviewed rule reads as a measurement of how
 * true the law is, which is not a thing this platform can measure.
 */
class LegalRuleVersion extends Model
{
    use HasFactory;

    public const DRAFT = 'draft';

    public const VERIFIED = 'verified';

    public const REVIEWED = 'reviewed';

    public const ACTIVE = 'active';

    public const SUPERSEDED = 'superseded';

    public const UNAVAILABLE = 'unavailable';

    public const UNSUPPORTED = 'unsupported';

    public const RESEARCHED = 'researched';

    /** The same eight words the pack version and the jurisdiction's coverage use. */
    public const STATUSES = [
        self::RESEARCHED, self::DRAFT, self::VERIFIED, self::REVIEWED,
        self::ACTIVE, self::SUPERSEDED, self::UNAVAILABLE, self::UNSUPPORTED,
    ];

    /** The statuses an answer may be drawn from. A superseded version answers a past question. */
    public const READABLE = [self::ACTIVE, self::SUPERSEDED];

    /** The words for a rule nobody could write: its law could not be had, or cannot be held here. */
    public const WITHOUT_LAW = [self::UNAVAILABLE, self::UNSUPPORTED];

    /** Written by a person who takes responsibility for it. */
    public const HUMAN = 'human';

    /** Written by a model. May never be active. */
    public const AI_PROPOSED = 'ai_proposed';

    /** Brought in from a pack file, and still needing a human before it is law. */
    public const IMPORTED = 'imported';

    public const PROVENANCES = [self::HUMAN, self::AI_PROPOSED, self::IMPORTED];

    /** The statuses whose content the database has frozen. */
    public const FROZEN = [self::ACTIVE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expression' => 'array',
            'inputs' => 'array',
            'outcome' => 'array',
            // What it has to answer before it may be put in force. Frozen with the rest of it.
            'cases' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'reviewed_at' => 'datetime',
            'recorded_at' => 'datetime',
            // When this platform started and stopped answering with it, which is not when the law did.
            'activated_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            // A string, not a float, for the reason `LegalSourceVersion::$confidence` is one.
            'confidence' => 'decimal:3',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'legal_rule_id');
    }

    public function packVersion(): BelongsTo
    {
        return $this->belongsTo(CountryPackVersion::class, 'country_pack_version_id');
    }

    public function citations(): HasMany
    {
        return $this->hasMany(LegalRuleVersionSource::class, 'legal_rule_version_id');
    }

    /** The texts this version rests on. */
    public function sourceVersions(): BelongsToMany
    {
        return $this->belongsToMany(
            LegalSourceVersion::class,
            'legal_rule_version_sources',
            'legal_rule_version_id',
            'legal_source_version_id',
        )->withPivot('article_note')->withTimestamps();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isReadable(): bool
    {
        return in_array($this->status, self::READABLE, true);
    }

    /** Whether the database has frozen this row's content. */
    public function isFrozen(): bool
    {
        return in_array($this->status, self::FROZEN, true);
    }

    /**
     * Whether a model wrote this.
     *
     * Asked wherever a figure is presented: §1 requires that verified legal facts be distinguishable
     * from AI interpretations, and this is the flag that distinction is drawn from.
     */
    public function isProposal(): bool
    {
        return $this->provenance === self::AI_PROPOSED;
    }

    /** The reviewer's own words about what they checked, or why they sent it back. */
    public function reviewNote(): ?string
    {
        return is_string($this->review_note) && $this->review_note !== '' ? $this->review_note : null;
    }

    /**
     * Whether the stored digest still matches the stored expression.
     *
     * A mismatch means the expression moved without the digest moving with it, which is the one way a
     * reviewer's approval could come to cover a tree they never saw. Nothing writes an expression
     * without recomputing the digest, so this answering false is a corruption report rather than a
     * validation failure — which is why it is asked in tests and before an activation, not on read.
     */
    public function digestMatches(): bool
    {
        return is_string($this->expression_digest)
            && hash_equals($this->expression_digest, RuleExpression::digest($this->expression));
    }

    /**
     * Whether another version of the rule says the same thing word for word.
     *
     * Republishing a pack restates every rule in it, and a restated rule is not a change of law.
     * Through the canonical digest, so a JSON column returning its keys in another order is not one
     * either. `5` against `5.0` does read as a change, deliberately: that costs a reader one look,
     * and the reverse mistake costs them a wrong figure.
     */
    public function saysTheSameAs(self $other): bool
    {
        return $this->saying() === $other->saying();
    }

    /** One digest over everything this version says: its test, what it reads and what follows. */
    public function saying(): string
    {
        return RuleExpression::digest([$this->expression, $this->inputs, $this->outcome]);
    }

    /** One digest over its question alone: its test and what it reads, whatever follows from them. */
    public function asking(): string
    {
        return RuleExpression::digest([$this->expression, $this->inputs]);
    }

    /**
     * Run this version against supplied evidence.
     *
     * A thin pass-through to {@see RuleEvaluator}, here because the call site is always "this rule,
     * this evidence" and threading three columns through by hand is how one of them comes to be the
     * wrong version's.
     *
     * @param  array<string, mixed>  $evidence
     */
    public function evaluate(array $evidence): RuleVerdict
    {
        return RuleEvaluator::evaluate(
            $this->expression,
            is_array($this->inputs) ? $this->inputs : [],
            $evidence,
        );
    }

    /**
     * Whether this version speaks on a date, by the legal clock alone.
     *
     * An open `effective_from` answers false. §1 forbids inventing the date an obligation starts, and
     * a rule treated as having applied for ever is how a penalty comes to be calculated from one.
     */
    public function spokeOn(string $date): bool
    {
        if ($this->effective_from === null || $this->effective_from->toDateString() > $date) {
            return false;
        }

        return $this->effective_to === null || $this->effective_to->toDateString() >= $date;
    }

    /**
     * Versions that are some place's law. One of a pack made up to try the software out is approved
     * by the same steps and is nobody's, so it may not be found or cited as law.
     */
    public function scopeReal(Builder $query): Builder
    {
        return $query->whereHas('rule.pack', static fn (Builder $pack): Builder => $pack->real());
    }

    /** Versions in force on a date, newest effective date first. */
    public function scopeInForceOn(Builder $query, string $date): Builder
    {
        return $query
            ->whereIn('status', self::READABLE)
            ->whereNotNull('effective_from')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q
                ->whereNull('effective_to')
                ->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('effective_from');
    }
}
