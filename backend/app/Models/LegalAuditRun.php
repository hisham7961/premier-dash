<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Audit\AuditSubject;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One sweep of a legal entity's history — V4 §11's R11.20.
 *
 * The row exists so that a sweep can be *stopped*. An audit that walked six years in one request
 * would either time out or hold a connection open for minutes, and the owner's six years are not
 * the longest case — §11 asks for the audit to run "from the company's formation". So the work is
 * enumerated into periods when the run opens, and each pass settles a bounded number of them.
 *
 * What it is about is its `subject`, one of {@see AuditSubject}'s. The tax on sales goes forward a few
 * periods at a time with whoever has the page open. A job carries the others to their end, and
 * `stopped_at` says that it gave up.
 *
 * `state` is `open` until no period remains unreached, and then `complete`. `abandoned` is for a
 * run nobody will continue; it is a distinct state rather than a deletion because an abandoned
 * sweep's periods are the record of how far anybody got, and R11.20 asks for exactly that.
 *
 * ## The scope is pinned at open
 *
 * `company_ids` and `currency_code` are resolved once and written down. Re-resolving them per pass
 * would let the denominator move half-way through a sweep: a company whose link is verified on
 * Tuesday would be in the periods examined after it and absent from those before, and the run's
 * totals would describe a scope that never existed at any single moment.
 */
class LegalAuditRun extends Model
{
    use LegalEntityScoped;

    /** Periods remain unreached. */
    public const OPEN = 'open';

    /** Every period has a verdict or a stated reason it has none. */
    public const COMPLETE = 'complete';

    /** Nobody will continue it. The unreached periods stay recorded as unreached. */
    public const ABANDONED = 'abandoned';

    /** @var list<string> */
    public const STATES = [self::OPEN, self::COMPLETE, self::ABANDONED];

    /** After so many minutes without a period settled, a run that a job carries is taken to have lost it. */
    private const SILENT_AFTER_MINUTES = 20;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scope_from' => 'date',
            'scope_to' => 'date',
            'requested_from' => 'date',
            'requested_to' => 'date',
            'formation_on_record' => 'date',
            'earliest_mirrored_document' => 'date',
            'company_ids' => 'array',
            'from_formation' => 'boolean',
            'opened_at' => 'datetime',
            'finished_at' => 'datetime',
            'stopped_at' => 'datetime',
            'milliseconds_spent' => 'integer',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(LegalAuditPeriod::class, 'legal_audit_run_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(LegalAuditFinding::class, 'legal_audit_run_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    /**
     * How many periods this run enumerated and has not reached.
     *
     * Derived from the rows rather than from `periods_total - periods_examined - periods_not_checked`,
     * because the counters are a summary kept for the list view and the rows are the fact. The two
     * disagreeing would be a bug, and a reader asking "what is left" should be told by the thing
     * that decides it.
     */
    public function periodsNotAttempted(): int
    {
        return $this->periods()->where('state', LegalAuditPeriod::NOT_ATTEMPTED)->count();
    }

    /** Whether a job goes on with it until it is done, and nobody has to. */
    public function isCarried(): bool
    {
        return AuditSubject::isCarried((string) $this->subject);
    }

    /**
     * Whether the job that carried it has given up, or is gone without having said so.
     *
     * Every period it settles writes on this row, so the last of those is the last anybody heard of it.
     */
    public function waitsForSomebody(): bool
    {
        return $this->state === self::OPEN && $this->isCarried()
            && ($this->stopped_at !== null || $this->updated_at?->lessThan(now()->subMinutes(self::SILENT_AFTER_MINUTES)) === true);
    }

    /**
     * How long the rest will take at the pace so far, or null where nothing was settled yet to go by.
     *
     * Later years hold more than early ones, so it is told as about that long and never as a promise.
     */
    public function secondsLeft(): ?int
    {
        $settled = (int) $this->periods_examined + (int) $this->periods_not_checked;

        return $this->state !== self::OPEN || $settled === 0 ? null
            : (int) ceil($this->milliseconds_spent * max(0, (int) $this->periods_total - $settled) / $settled / 1000);
    }

    /** @return list<int> */
    public function companyIds(): array
    {
        $ids = is_array($this->company_ids) ? $this->company_ids : [];

        return array_values(array_map(intval(...), $ids));
    }
}
