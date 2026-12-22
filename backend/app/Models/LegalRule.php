<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One question the law puts, held steady while the answer changes.
 *
 * The rule is the identity — "is this company required to register for VAT" — and
 * {@see LegalRuleVersion} is what the law said about it in a given period. The split is what makes
 * §8's change monitoring answerable: a threshold moving from 375,000 to 400,000 is one rule with two
 * versions, not two rules, so "what changed and who is affected" is a query rather than a diff
 * somebody has to read.
 *
 * `key` is stable and machine-readable (`vat.registration.mandatory_threshold`), unique within its
 * pack. Obligations, filings and explanations cite it, so renaming one breaks the citation — which is
 * why the registry refuses a change to a key that anything has cited.
 *
 * A rule carries no law of its own: no expression, no figure, no dates. Anything a reader could act on
 * lives in a version, where it has a status, an approval and a cited source.
 */
class LegalRule extends Model
{
    use HasFactory;

    /**
     * The kinds a rule may be, matching `legal_rules_kind_known` and {@see RuleOutcome::KINDS}.
     *
     * The kind decides what the rule's outcome may say — a `rate` carries a rate and a `due_date`
     * carries an anchor and an offset — so it is part of the rule's identity rather than of its
     * version. A rule whose kind changed would be a different question wearing the same key.
     */
    public const KINDS = RuleOutcome::KINDS;

    protected $guarded = ['id'];

    public function pack(): BelongsTo
    {
        return $this->belongsTo(CountryPack::class, 'country_pack_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LegalRuleVersion::class);
    }

    /** The one version in force, if there is one. */
    public function activeVersion(): ?LegalRuleVersion
    {
        /** @var LegalRuleVersion|null $version */
        $version = $this->versions()->where('status', LegalRuleVersion::ACTIVE)->first();

        return $version;
    }

    /** The title a reader sees, in their language. */
    public function titleIn(string $locale): string
    {
        $text = $locale === 'ar' ? $this->title_ar : $this->title;

        return is_string($text) && $text !== '' ? $text : (string) $this->title;
    }

    /** The scope note a curator left: what this rule deliberately does and does not cover. */
    public function hasNotes(): bool
    {
        return is_string($this->notes) && trim($this->notes) !== '';
    }

    /**
     * The fields this rule's outcome may carry.
     *
     * Read by the Country Builder's form and by the API documentation, so that what a curator is
     * offered and what the validator accepts come from one table rather than two.
     *
     * @return array<string, array{type: string, required: bool}>
     */
    public function outcomeFields(): array
    {
        return RuleOutcome::fieldsFor((string) $this->kind);
    }
}
