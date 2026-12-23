<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Legal\Tax\TaxLedger;
use App\Domain\Money\Money;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A figure this business asserts about one tax for one period, and the decision that lets it count.
 *
 * §10 holds three of these: what the business expects to owe (R10.18), what it claims against a tax
 * (R10.16) and what its taxable result came to (R10.17). None of them can be read from a record or
 * computed from an approved rule, so all three have the same life — somebody proposes it, somebody
 * approves it, and from then on it is never edited, only superseded by another that was approved in
 * its turn. {@see TaxLedger} is that life; this is the row's half of it.
 *
 * ## A revision replaces nothing until it is approved
 *
 * `supersedes_id` is what a proposal asks to replace. `superseded_by_id` is written on the old row
 * when that proposal is approved, and not before. Between the two, the old figure is still the one
 * the accounts carry and the new one is still a request — which is why {@see self::isCarried()}
 * reads the second column and never the first.
 */
trait TaxLedgerEntry
{
    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    /** Carried once, and taken off under an approval of its own. It says who, when and why. */
    public const RELEASED = 'released';

    /** @var list<string> */
    public const STATUSES = [self::PROPOSED, self::APPROVED, self::REJECTED, self::WITHDRAWN, self::RELEASED];

    /** The column that holds this ledger's money. */
    abstract public static function figureColumn(): string;

    /**
     * The words and states signed along with the figure.
     *
     * Everything a decider reads and agrees to that is not one of the columns every ledger shares.
     * A basis whose sentence changed is a different claim, however the number reads.
     *
     * @return list<string>
     */
    abstract public static function claimColumns(): array;

    /**
     * What only some entries of a register say, and is signed where it is said.
     *
     * Left out of the signature where it is empty, so that an entry proposed before the column existed
     * still answers to the value it was signed with.
     *
     * @return list<string>
     */
    public static function claimedWhereSaid(): array
    {
        return [];
    }

    public function initializeTaxLedgerEntry(): void
    {
        $this->mergeCasts([
            'period_from' => 'date',
            'period_to' => 'date',
            'proposed_at' => 'datetime',
            'decided_at' => 'datetime',
            'released_at' => 'datetime',
        ]);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by')->withTrashed();
    }

    /** The entry this one asks to replace. */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /** The entry that replaced this one, once it was approved. */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /**
     * What the business stands behind today: approved, and not replaced since.
     *
     * The scope every reader wants and the easiest to forget. A superseded entry is still approved,
     * and adding it to its own replacement counts the same period twice.
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED)->whereNull('superseded_by_id');
    }

    /** Entries sharing at least one day with a period. Both ends are inclusive. */
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query->where('period_from', '<=', $to)->where('period_to', '>=', $from);
    }

    public function isOpen(): bool
    {
        return $this->status === self::PROPOSED;
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    /** Approved, and not replaced by a later entry that was approved in its turn. */
    public function isCarried(): bool
    {
        return $this->isApproved() && $this->superseded_by_id === null;
    }

    /** The figure as an exact decimal, at the six places the column holds. */
    public function figure(): BigDecimal
    {
        return BigDecimal::of((string) $this->getAttribute(static::figureColumn()))->toScale(6);
    }

    /** The figure in the currency it was stated in. */
    public function money(): Money
    {
        return Money::of($this->figure(), (string) $this->currency_code);
    }

    /**
     * What somebody approving this entry is agreeing to, reduced to one value.
     *
     * Recomputed from the columns **as they stand**, every time it is asked, and that is the whole
     * use of it. `content_digest` holds the same value as it was when the entry was proposed, and a
     * column nobody recomputes proves only that nobody changed the column: an amount moved by a
     * statement that did not touch the digest leaves it reading exactly as before.
     *
     * Through {@see ApprovalDigest} because that is this platform's one canonical form. Joining the
     * parts with a separator would let a basis containing the separator read as another claim.
     */
    public function signature(): string
    {
        $claim = [];

        foreach (static::claimColumns() as $column) {
            $value = $this->getAttribute($column);
            $claim[$column] = $value === null ? null : (string) $value;
        }

        foreach (static::claimedWhereSaid() as $column) {
            $value = $this->getAttribute($column);

            if ($value !== null) {
                $claim[$column] = is_array($value) ? $value : (string) $value;
            }
        }

        return ApprovalDigest::of([
            'ledger' => $this->getTable(),
            'legal_entity_id' => (int) $this->legal_entity_id,
            'jurisdiction_id' => (int) $this->jurisdiction_id,
            'tax_type' => (string) $this->tax_type,
            'period_from' => $this->period_from?->toDateString(),
            'period_to' => $this->period_to?->toDateString(),
            'figure' => (string) $this->figure(),
            'currency_code' => strtoupper((string) $this->currency_code),
            'supersedes_id' => $this->supersedes_id === null ? null : (int) $this->supersedes_id,
            'claim' => $claim,
        ]);
    }
}
