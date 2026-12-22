<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * What a body decided here. **Not** what any authority did about it.
 *
 * §18: *"Local governance workflows and draft resolutions do not legally incorporate, authorize,
 * transfer ownership or dissolve a company."* This row is the local half of that sentence, and it
 * is the half that carries no claim about the world — there is no `registered_on` on it, no
 * authority, no reference, no `effective_from` and no `in_force`. The other half is
 * {@see LegalGovernanceActRegistration}, and the separation is the design rather than a convention:
 * the conflating write is a missing-column error.
 *
 * ## The four states are all about the record
 *
 * `drafted` — being written. `recorded` — minuted, approved and frozen. `withdrawn` — taken back,
 * with a stated reason. `superseded` — replaced by a named successor. **None of them says the act
 * had any effect outside this platform**, and that is why the vocabulary is closed by a named CHECK
 * rather than by a PHP constant alone: adding `effective` means writing a migration a reviewer reads.
 *
 * ## `operative_from` is the instrument's term, not its effect
 *
 * A mandate runs for a year; a liquidator is appointed until the liquidation closes. Those are facts
 * about the instrument, and they are what these two columns hold. The date on which something
 * *changed* lives on the thing that changed — a fact's `effective_from`, an establishment's
 * `opened_on`, a registration's `effective_from` — because a date here called "when it took effect"
 * is the exact column a later reader turns into `effective === true`.
 *
 * ## Reading it
 *
 * Scoped by `LegalEntityScope`, like every other row that belongs to a legal entity. Whether a
 * reader may see an act's *particulars* is a second question, answered by
 * `GovernanceActKind::isSensitive()` against `legal.view_sensitive_parties`: a share transfer's
 * terms are as disclosive as the shareholding it moves.
 */
class LegalGovernanceAct extends Model
{
    use LegalEntityScoped;

    /** Being written. Freely editable, freely deletable, and proof of nothing. */
    public const DRAFTED = 'drafted';

    /** Minuted, approved and frozen. */
    public const RECORDED = 'recorded';

    /** Taken back, with a stated reason and a named person. */
    public const WITHDRAWN = 'withdrawn';

    /** Replaced by a named successor, with a stated reason. */
    public const SUPERSEDED = 'superseded';

    /**
     * The four, and no fifth.
     *
     * Every one of them describes this platform's record. A fifth meaning "the world moved" is what
     * this table exists not to have.
     *
     * @var list<string>
     */
    public const RECORD_STATES = [self::DRAFTED, self::RECORDED, self::WITHDRAWN, self::SUPERSEDED];

    protected $table = 'legal_governance_acts';

    /** @var list<string> */
    protected $fillable = [
        'legal_entity_id',
        'kind',
        'record_state',
        'title',
        'title_ar',
        'particulars',
        'content_digest',
        'decided_by_body',
        // Which board, which meeting, which court: the organ is a vocabulary and this is the detail
        // that names the actual one.
        'body_detail',
        'decision_mode',
        'decided_on',
        'decided_on_is_unknown',
        'operative_from',
        'operative_to',
        'minute_reference',
        'subject_type',
        'subject_id',
        // The act that gave this body its authority — a delegation, a power of attorney. The
        // database pins it to the same entity.
        'authorising_act_id',
        'supersedes_act_id',
        'superseded_by_act_id',
        'approval_id',
        'recorded_at',
        'recorded_by',
        'settled_reason',
        'settled_by',
        'settled_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'particulars' => 'array',
            'decided_on' => 'immutable_date',
            'decided_on_is_unknown' => 'boolean',
            'operative_from' => 'immutable_date',
            'operative_to' => 'immutable_date',
            'recorded_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by')->withTrashed();
    }

    /** The act that authorised this one, where one did. */
    public function authorisedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'authorising_act_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_act_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_act_id');
    }

    /** The one thing a decision to expand led to, where it has led to something. */
    public function outcome(): HasOne
    {
        return $this->hasOne(LegalGovernanceOutcome::class);
    }

    /** What authorities did about it — none, one, or several. */
    public function registrations(): HasMany
    {
        return $this->hasMany(LegalGovernanceActRegistration::class, 'legal_governance_act_id');
    }

    /** The facts this act is recorded as the cause of. */
    public function causedFacts(): HasMany
    {
        return $this->hasMany(LegalEntityFact::class, 'caused_by_act_id');
    }

    /**
     * Acts that stand: recorded, and not replaced.
     *
     * The scope every gate and every count reads. A drafted act is being written and a superseded
     * one has been replaced; neither is the entity's position, and the two database triggers on
     * `legal_entities` ask exactly this question before they let a company's `kind` or `status` move.
     */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('record_state', self::RECORDED)->whereNull('superseded_by_act_id');
    }

    /** Acts of one kind, standing, newest decision first. */
    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    /**
     * Acts whose own term covers this date.
     *
     * A mandate is in force between its `operative_from` and `operative_to`, and an act with neither
     * is a decision rather than an instrument with a term — so it is not an answer to "who held
     * authority on this day" and is excluded rather than assumed to run for ever.
     */
    public function scopeOperativeOn(Builder $query, string $date): Builder
    {
        return $query
            ->whereNotNull('operative_from')
            ->whereDate('operative_from', '<=', $date)
            ->where(function (Builder $open) use ($date): void {
                $open->whereNull('operative_to')->orWhereDate('operative_to', '>=', $date);
            });
    }

    public function isSensitive(): bool
    {
        return GovernanceActKind::isSensitive((string) $this->kind);
    }

    /**
     * Whether an authority has registered this act and the proof still stands.
     *
     * The one question that crosses from the local half to the world half, and it is asked of the
     * registration rows rather than answered by any column here — which is the whole separation,
     * expressed as the only method that has to look both ways.
     */
    public function isRegistered(): bool
    {
        return $this->registrations()
            ->where('outcome', LegalGovernanceActRegistration::REGISTERED)
            ->whereNull('withdrawn_at')
            ->exists();
    }
}
