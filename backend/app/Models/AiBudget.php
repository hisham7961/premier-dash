<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Research\Limits\Errand;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ceiling on AI spending over a window.
 *
 * Nothing is enforced until the owner sets one. That is deliberate: a default budget invented
 * on their behalf either blocks work they wanted or permits spending they never agreed to, and
 * there is no number that is right for both.
 */
class AiBudget extends Model
{
    use HasFactory;

    public const GLOBAL = 'global';

    public const PER_USER = 'user';

    /** Of one company, for all of its research or for one kind of it. Made of a `ResearchBudget`. */
    public const COMPANY = 'company';

    public const COMPANY_MODULE = 'company_module';

    /** Over several companies or all of them. Made of a `ResearchCeiling`. */
    public const GROUP = 'group';

    public const MODULE = 'module';

    public const DAILY = 'daily';

    public const MONTHLY = 'monthly';

    /** From the first call of a run to its last, however long that is. */
    public const PER_RUN = 'run';

    protected $guarded = ['id'];

    protected $attributes = ['period' => self::MONTHLY, 'is_enabled' => true];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'paid_sources' => 'array', 'limit_tokens' => 'integer', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /**
     * When the current window began.
     *
     * In the business timezone, not UTC. A monthly budget that resets at 3am local time has
     * two days in the month where "this month" means something different to the owner than to
     * the database, and the one time anybody checks is the day it matters. The budget of one company
     * begins by the clock of that company.
     */
    public function windowStart(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now())->timezone($this->zone());

        return $this->period === self::DAILY ? $now->startOfDay() : $now->startOfMonth();
    }

    /**
     * Whether it bounds what is paid for this errand, or for a question that is for no company.
     *
     * @param  string|null  $provider  null where nobody said who is paid, and then a budget for one of them counts
     */
    public function binds(?Errand $for, ?string $provider = null): bool
    {
        if ($this->ends_on !== null && $this->ends_on->toDateString() < CarbonImmutable::now($this->zone())->toDateString()) {
            return false;
        }

        return ($this->module === null || $this->module === $for?->module)
            && ($this->watchlist_id === null || (int) $this->watchlist_id === $for?->watchlistId)
            && ($this->provider === null || $provider === null || $this->provider === $provider);
    }

    /** How much of the work of a company it names. The most is the narrowest. */
    public function narrowness(): int
    {
        return (int) ($this->watchlist_id !== null) * 4 + (int) ($this->module !== null) * 2 + (int) ($this->provider !== null);
    }

    private function zone(): string
    {
        $company = $this->legal_entity_id === null ? null : $this->legalEntity;

        return $company === null ? BusinessTime::zone() : (new EntityClock)->zoneOf($company)['zone'];
    }
}
