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

    /** An entry somebody is still writing. */
    public const DRAFT = 'draft';

    /** A file, read and shown to whoever brought it. */
    public const READ = 'read';

    /** Handed in for review, and from then on read-only. */
    public const HANDED_IN = 'handed_in';

    /** Reviewed by a second person, and waiting for somebody to approve it. */
    public const REVIEWED = 'reviewed';

    /** Back with whoever prepared it, with the reason. */
    public const SENT_BACK = 'sent_back';

    /** Approved. This one state counts, and none of those above does. */
    public const ACCEPTED = 'accepted';

    /** Read and never accepted. */
    public const DISCARDED = 'discarded';

    /** Accepted once and taken back, with a reason. */
    public const WITHDRAWN = 'withdrawn';

    public const STATES = [
        self::DRAFT, self::READ, self::HANDED_IN, self::REVIEWED, self::SENT_BACK, self::ACCEPTED, self::DISCARDED, self::WITHDRAWN,
    ];

    /** With whoever prepares it: it can be changed, handed in or thrown away. */
    public const IN_HAND = [self::DRAFT, self::READ, self::SENT_BACK];

    /** With somebody else, who reads it and answers. */
    public const WAITING = [self::HANDED_IN, self::REVIEWED];

    public const FILE = 'file';

    /** Two lines of one amount. Once it counts, only a second entry undoes it. */
    public const TYPED = 'typed';

    public const NOTHING_BOOKED = 'nothing_booked';

    public const KINDS = [self::FILE, self::TYPED, self::NOTHING_BOOKED];

    protected $table = 'legal_accounting_imports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'covers_from' => 'date', 'covers_to' => 'date', 'problems' => 'array',
            'accepted_at' => 'datetime', 'closed_at' => 'datetime', 'worked_on_by' => 'array',
            'handed_in_at' => 'datetime', 'reviewed_at' => 'datetime', 'sent_back_at' => 'datetime', 'before_the_rule' => 'boolean',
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

    /** The entry that undid this one. One that waits for approval has not. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id')->where('state', self::ACCEPTED);
    }

    /** The entry somebody prepared to undo this one, whether or not it counts yet. */
    public function reversalAsked(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /** @return list<int> everybody who wrote in it, the one who prepared it first */
    public function workers(): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter([$this->prepared_by, $this->read_by, ...($this->worked_on_by ?? [])]))));
    }

    /** What somebody wrote or changed before it was handed in. */
    public function scopePreparedBy(Builder $query, User $person): Builder
    {
        return $query->where(static fn (Builder $own): Builder => $own
            ->where('prepared_by', $person->id)->orWhereRaw('worked_on_by @> ?::jsonb', [json_encode([(int) $person->id])]));
    }

    public function isPreparedBy(User $person): bool
    {
        return in_array((int) $person->id, $this->workers(), true);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by')->withTrashed();
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function sentBackBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_back_by')->withTrashed();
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
