<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How much an office may spend, or a department, a kind of work, an employee or a project in it: asked for by
 * somebody, approved by somebody who may, and a new version when it changes. What the keeper of the ledger holds
 * calls to is made of it when it comes into force ({@see AiBudget::WORKFORCE}).
 */
class WorkforceBudget extends Model
{
    use KeptInAnOffice;

    public const OFFICE = 'office';

    public const DEPARTMENT = 'department';

    /** Everybody made for the same work, by the key of the template. */
    public const ROLE = 'role';

    public const DEPLOYMENT = 'deployment';

    public const PROJECT = 'project';

    /** @var list<string> */
    public const SCOPES = [self::OFFICE, self::DEPARTMENT, self::ROLE, self::DEPLOYMENT, self::PROJECT];

    public const WAITING = 'waiting';

    public const IN_FORCE = 'in_force';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const REPLACED = 'replaced';

    public const ENDED = 'ended';

    /** Said of one in force whose last day is over: nothing is paid under it any more. Never kept, always read by the day. */
    public const RAN_OUT = 'ran_out';

    /** @var list<string> */
    public const STATES = [self::WAITING, self::IN_FORCE, self::REFUSED, self::WITHDRAWN, self::REPLACED, self::ENDED];

    public const GO_ON = 'go_on';

    /** The last fifth of it is kept for urgent work. */
    public const URGENT_ONLY = 'urgent_only';

    /** @var list<string> */
    public const WHEN_NEAR = [self::GO_ON, self::URGENT_ONLY];

    /** From here on it is said to be near its end. */
    public const NEAR = '0.800';

    /** @var array<string, list<string>> what is counted, over which windows */
    public const UNITS = ['tokens' => ['day', 'month', 'run'], 'calls' => ['day', 'month', 'run'], 'pages' => ['day', 'month', 'run'], 'seconds' => ['run']];

    /** @var array<string, string> the column that names what it is for */
    public const TARGETS = [self::DEPARTMENT => 'department_id', self::ROLE => 'role', self::DEPLOYMENT => 'deployment_id', self::PROJECT => 'project_id'];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::WAITING, 'when_near' => self::GO_ON];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'version' => 'integer', 'department_id' => 'integer', 'deployment_id' => 'integer', 'project_id' => 'integer', 'limits' => 'array', 'paid_sources' => 'array', 'words' => 'array',
            'until' => 'immutable_date', 'rate_on' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function target(): int|string|null
    {
        return $this->scope === self::OFFICE ? null : $this->getAttribute(self::TARGETS[$this->scope]);
    }

    public function isOverOn(string $day): bool
    {
        return $this->until !== null && $this->until->toDateString() < $day;
    }

    /** Where it stands on a day of its office. */
    public function stateOn(string $day): string
    {
        return $this->state === self::IN_FORCE && $this->isOverOn($day) ? self::RAN_OUT : $this->state;
    }

    /** Over everything it says, so that a change of any of it is another request. */
    public function contentDigest(): string
    {
        $says = [];

        foreach (['office_id', 'scope', 'department_id', 'deployment_id', 'project_id', 'role', 'provider', 'version', 'currency', 'month_money', 'day_money', 'run_money', 'month_usd', 'day_usd', 'run_usd', 'when_near', 'because'] as $one) {
            $says[$one] = $this->getAttribute($one) === null ? null : (string) $this->getAttribute($one);
        }

        $limits = $this->limits ?? [];
        ksort($limits);
        array_walk($limits, static function (mixed &$windows): void {
            is_array($windows) && ksort($windows);
        });
        $sources = $this->paid_sources ?? [];
        sort($sources);

        return hash('sha256', json_encode([...$says, 'limits' => $limits, 'paid_sources' => $sources, 'until' => $this->until?->toDateString()], JSON_THROW_ON_ERROR));
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return HasMany<AiBudget, $this> what calls are held to, one for each window */
    public function held(): HasMany
    {
        return $this->hasMany(AiBudget::class, 'workforce_budget_id')->orderBy('id');
    }
}
