<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Strategy\Board\DecisionDigest;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a decision: the question, the options, what is assumed and what was chosen. Handed in, it is never changed. */
class StrategyDecisionVersion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_decision_versions';

    protected $attributes = ['state' => self::DRAFT, 'version' => 1, 'revision' => 1, 'options' => '[]', 'weights' => '{}', 'assumptions' => '[]', 'writers' => '[]'];

    public const DRAFT = 'draft';

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const VOID = 'void';

    public const REPLACED = 'replaced';

    /** The option that changes nothing. Every version has it. */
    public const NOTHING = 'nothing';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'weights' => 'array', 'assumptions' => 'array', 'measure' => 'array', 'writers' => 'array', 'void_because' => 'array', 'version' => 'integer', 'revision' => 'integer', 'holds_until' => 'immutable_date', 'submitted_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<StrategyDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(StrategyDecision::class, 'decision_id');
    }

    /** @return HasMany<StrategyBoardSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(StrategyBoardSession::class, 'decision_version_id');
    }

    /** @return BelongsTo<StrategyBoardSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(StrategyBoardSession::class, 'session_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** The last meeting that was heard about exactly this question. */
    public function sessionHeard(): ?StrategyBoardSession
    {
        return StrategyBoardSession::query()->whateverItNeeds()->where('decision_version_id', $this->id)->where('state', StrategyBoardSession::HEARD)
            ->where('asked_digest', DecisionDigest::ofTheQuestion($this))->orderByDesc('id')->first();
    }
}
