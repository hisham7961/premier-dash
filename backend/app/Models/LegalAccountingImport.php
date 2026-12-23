<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One thing brought into a company's own books: a file of entries, an entry somebody typed, or
 * somebody's word that nothing was booked in some months.
 *
 * The bytes of a file are not kept here. Their digest is, so that the same file is known when it comes
 * back, and the file itself belongs with the company's documents.
 */
class LegalAccountingImport extends Model
{
    use LegalEntityScoped;

    /** Read and shown to somebody. It counts for nothing yet. */
    public const READ = 'read';

    public const ACCEPTED = 'accepted';

    /** Read and never accepted. */
    public const DISCARDED = 'discarded';

    /** Accepted once and taken back, with a reason. */
    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::READ, self::ACCEPTED, self::DISCARDED, self::WITHDRAWN];

    public const FILE = 'file';

    /** Two lines of one amount. It counts at once, and only a second entry undoes it. */
    public const TYPED = 'typed';

    public const NOTHING_BOOKED = 'nothing_booked';

    public const KINDS = [self::FILE, self::TYPED, self::NOTHING_BOOKED];

    protected $table = 'legal_accounting_imports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'covers_from' => 'date', 'covers_to' => 'date', 'problems' => 'array',
            'accepted_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    /** @param  Builder<LegalAccountingImport>  $query */
    public function scopeCounts(Builder $query): void
    {
        $query->where('state', self::ACCEPTED);
    }

    /** The entry this one undoes. */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** The entry that undid this one. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LegalAccountingEntry::class)->orderBy('line');
    }

    /** The line of an entry somebody typed that stands on one side of it: `debit` or `credit`. */
    public function lineOn(string $side): ?LegalAccountingEntry
    {
        return $this->entries->first(static fn (LegalAccountingEntry $line): bool => ! BigDecimal::of((string) $line->{$side})->isZero());
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }
}
