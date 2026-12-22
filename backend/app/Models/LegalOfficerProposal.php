<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something the officer suggests about a gap it found, waiting for a person.
 *
 * It is not a task and it is not a risk. Accepting one opens the task, or puts the risk on the
 * register with the severity the person gives it, because how bad something is is not worked out here.
 */
class LegalOfficerProposal extends Model
{
    use LegalEntityScoped;

    public const REMEDY = 'remedy';

    public const RISK = 'risk';

    /** @var list<string> */
    public const KINDS = [self::REMEDY, self::RISK];

    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    /** The gap is not there any more, and nobody had decided. */
    public const LAPSED = 'lapsed';

    /** @var list<string> */
    public const STATES = [self::PROPOSED, self::ACCEPTED, self::DECLINED, self::LAPSED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::PROPOSED];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerRun::class, 'legal_officer_run_id');
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('state', self::PROPOSED);
    }

    public function isWaiting(): bool
    {
        return $this->state === self::PROPOSED;
    }
}
