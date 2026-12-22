<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Expansion\ExpansionDimension;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cell of §19's comparison: what a jurisdiction requires of a dimension — V4 R19.4, R19.5.
 *
 * Not scoped to a legal entity, and that is deliberate rather than an omission: what a jurisdiction
 * requires of a business is public legal knowledge, like a country pack or a source version. It
 * belongs to nobody. What IS scoped is the study that compares it, and the answer computed against a
 * particular business's profile.
 *
 * ## `authoritative()` is the one query that matters
 *
 * R19.5: a cell may be presented as authoritative only where the source version behind it is
 * accepted. Everything else — a draft, something researched but unapproved, a model's proposal — is
 * labelled with its status and excluded from the authoritative view: present, visible to whoever is
 * doing the research, and in no figure anybody acts on. The scope reads the source version's own
 * status rather than a flag copied onto this row, because a copied status and the thing it copies
 * come to disagree.
 */
class ExpansionFact extends Model
{
    protected $table = 'expansion_facts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:6',
            'amount_low' => 'decimal:6',
            'amount_high' => 'decimal:6',
            'cap_percent' => 'decimal:4',
            'items' => 'array',
            'assumptions' => 'array',
            'applicability' => 'array',
            'risks' => 'array',
            'days_low' => 'integer',
            'days_high' => 'integer',
            'needs_expert_verification' => 'boolean',
            'as_of' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    /**
     * The cells a comparison may present as authoritative — R19.5.
     *
     * Two conditions, and both are about somebody having looked: the cell is not a model's proposal,
     * and the source behind it is one a rule may cite. A cell citing NO source is included, because
     * §19's own content is often a fee schedule a researcher read rather than a statute — and what
     * makes that trustworthy is the provenance and the as-of date, which every row carries.
     *
     * @param  Builder<ExpansionFact>  $query
     * @return Builder<ExpansionFact>
     */
    public function scopeAuthoritative(Builder $query): Builder
    {
        return $query
            ->where('provenance', '<>', 'ai_proposed')
            ->where(function (Builder $q): void {
                $q->whereNull('legal_source_version_id')
                    ->orWhereHas('sourceVersion', function (Builder $source): void {
                        $source->whereIn('status', LegalSourceVersion::CITABLE);
                    });
            });
    }

    /**
     * @param  Builder<ExpansionFact>  $query
     * @return Builder<ExpansionFact>
     */
    public function scopeProposals(Builder $query): Builder
    {
        return $query->where('provenance', 'ai_proposed');
    }

    /** Whether a model put this forward rather than a person recording it. */
    public function isProposal(): bool
    {
        return (string) $this->provenance === 'ai_proposed';
    }

    /** Whether the figure here is a band rather than a single amount — R19.7. */
    public function isBand(): bool
    {
        return $this->amount_low !== null && $this->amount_high !== null;
    }

    /** Whether there is any money on this cell at all. */
    public function hasMoney(): bool
    {
        return $this->amount !== null || $this->isBand();
    }

    /**
     * The two ends of the figure, as decimal strings, or null where there is no money.
     *
     * A point amount answers with itself at both ends — a figure stated exactly is a band of width
     * nought — so a caller works with one shape rather than branching, exactly as a risk's penalty
     * bounds do.
     *
     * @return array{0: string, 1: string}|null
     */
    public function bounds(): ?array
    {
        if ($this->isBand()) {
            return [(string) $this->amount_low, (string) $this->amount_high];
        }

        if ($this->amount === null) {
            return null;
        }

        return [(string) $this->amount, (string) $this->amount];
    }

    /**
     * The conditions this cell holds under — R19.10.
     *
     * Two cells whose conditions differ are not comparable head to head: a free-zone formation cost
     * against a mainland one is not a cheaper option, it is a different question. The engine reads
     * this to say so rather than to guess.
     *
     * @return array<string, mixed>
     */
    public function conditions(): array
    {
        return is_array($this->applicability) ? $this->applicability : [];
    }

    /** Whether this cell and another hold under the same conditions, and so may be compared. */
    public function comparableWith(self $other): bool
    {
        $mine = $this->conditions();
        $theirs = $other->conditions();

        ksort($mine);
        ksort($theirs);

        return $mine === $theirs;
    }

    /** The shape this cell's dimension declares, which decides how it is read. */
    public function shape(): ?string
    {
        return ExpansionDimension::shapeOf((string) $this->dimension);
    }
}
