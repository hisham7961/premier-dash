<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\ApprovalScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One person said yes to exactly this, for exactly this company, until exactly this moment.
 *
 * The statuses are one-way. A pending approval may become approved, rejected, withdrawn or
 * superseded; a decided one becomes nothing else. That is deliberate, and it is the opposite of a
 * cash-flow planning assumption, where an approved plan may still be withdrawn — because a planned
 * figure is a forecast and a forecast changes, whereas this row is the record of what a person was
 * looking at when they authorised an act. Revoking an authority is a new decision with its own
 * record, not an edit to the old one: {@see self::takenBack()} is that record, where there is one.
 *
 * Every transition is made by ApprovalGate in the Approvals domain, and nowhere else;
 * ApprovalContractTest holds the codebase to that. Written as prose rather than an `@see` tag
 * because pint's `fully_qualified_strict_types` fixer turns a tag's class path into a real `use`
 * statement, which invents a dependency no runtime code has.
 */
#[ScopedBy([ApprovalScope::class])]
class Approval extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const SUPERSEDED = 'superseded';

    /** Every status a row may hold. */
    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED, self::WITHDRAWN, self::SUPERSEDED];

    /** The statuses a pending row may move to. Nothing moves out of these. */
    public const DECIDED = [self::APPROVED, self::REJECTED, self::WITHDRAWN, self::SUPERSEDED];

    public const SCOPE_GLOBAL = 'global';

    public const SCOPE_COMPANY = 'company';

    public const SCOPE_LEGAL_ENTITY = 'legal_entity';

    /** A group whose books are added together. It is no one company's to approve. */
    public const SCOPE_CONSOLIDATION = 'consolidation';

    /** The office of a group. What the office of one company asks for is about that company. */
    public const SCOPE_OFFICE = 'office';

    public const SCOPE_KINDS = [self::SCOPE_GLOBAL, self::SCOPE_COMPANY, self::SCOPE_LEGAL_ENTITY, self::SCOPE_CONSOLIDATION, self::SCOPE_OFFICE];

    protected $fillable = [
        'operation',
        'subject_type',
        'subject_id',
        'subject_version',
        'scope_kind',
        'company_id',
        'legal_entity_id',
        'consolidation_group_id',
        'workforce_office_id',
        'jurisdiction_id',
        'recipient',
        'payload',
        'payload_digest',
        'status',
        'requested_by',
        'requested_at',
        'request_note',
        'decided_by',
        'decided_at',
        'decision_note',
        'decider_qualification',
        'expires_at',
        'consumed_at',
        'consumed_by',
        'consumption_reference',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'subject_id' => 'integer',
            'company_id' => 'integer',
            'legal_entity_id' => 'integer',
            'jurisdiction_id' => 'integer',
            'workforce_office_id' => 'integer',
            'requested_by' => 'integer',
            'decided_by' => 'integer',
            'consumed_by' => 'integer',
            'requested_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(ApprovalEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * Who took it back after it was given, when and why. None for nearly all of them.
     *
     * @return HasOne<ApprovalEvent, $this>
     */
    public function takenBack(): HasOne
    {
        return $this->hasOne(ApprovalEvent::class)->where('action', ApprovalEvent::TAKEN_BACK);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', '=', self::PENDING);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', '=', self::APPROVED);
    }

    public function scopeForOperation(Builder $query, string $operation): Builder
    {
        return $query->where('operation', '=', $operation);
    }

    public function scopeForSubject(Builder $query, string $type, int $id): Builder
    {
        return $query->where('subject_type', '=', $type)->where('subject_id', '=', $id);
    }

    /**
     * Approvals that somebody gave and still stands behind.
     *
     * @param  Builder<Approval>  $query
     * @return Builder<Approval>
     */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('status', '=', self::APPROVED)->whereDoesntHave('takenBack');
    }

    /**
     * Approvals that still authorise something: approved, unexpired, not yet spent and not taken back.
     *
     * `whereNull('expires_at')->orWhere(...)` is wrapped, because an unwrapped `orWhere` beside
     * the status predicate would let an expired approval of any status through.
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->standing()
            ->whereNull('consumed_at')
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function wasConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    /** Asked of the record where nobody loaded it beforehand, because a missing answer here would read as no. */
    public function wasTakenBack(): bool
    {
        return $this->relationLoaded('takenBack') ? $this->takenBack !== null : $this->takenBack()->exists();
    }

    /**
     * Does this approval authorise an act right now?
     *
     * Four conditions, and the reason each is here: approved, because nothing else authorises;
     * unexpired, because §29 asks that stale approvals be tested and a stale one must fail;
     * unspent, because §29 also asks about repeated external attempts and the second attempt must
     * find nothing; and not taken back. The payload digest is deliberately *not* checked here — that comparison needs
     * the payload about to be acted on, which only the caller has, and
     * ApprovalGate::consume() in the Approvals domain is where the two meet.
     */
    public function isUsable(): bool
    {
        return $this->isApproved() && ! $this->hasExpired() && ! $this->wasConsumed() && ! $this->wasTakenBack();
    }
}
