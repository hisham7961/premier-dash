<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Budget\ChargedTo;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Research\Limits\Errand;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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

    /** Of an office of the workforce, or of a department, an employee, a kind of work or a project in it. Made of a `WorkforceBudget`. */
    public const WORKFORCE = 'workforce';

    /** @var list<string> whose work it bounds, by the columns that `ai_spend` has as well */
    public const OF_THE_WORK = ['workforce_office_id', 'workforce_department_id', 'workforce_deployment_id', 'workforce_role', 'workforce_project_id'];

    public const DAILY = 'daily';

    public const MONTHLY = 'monthly';

    /** From the first call of a run to its last, however long that is. */
    public const PER_RUN = 'run';

    protected $guarded = ['id'];

    protected $attributes = ['period' => self::MONTHLY, 'is_enabled' => true];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'paid_sources' => 'array', 'limit_tokens' => 'integer', 'limit_calls' => 'integer', 'rest_for_urgent' => 'boolean', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<WorkforceOffice, $this> */
    public function office(): BelongsTo
    {
        return $this->belongsTo(WorkforceOffice::class, 'workforce_office_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /**
     * Those that stand over a piece of work, whoever does it and however it was cut.
     *
     * @param  Builder<self>  $budgets
     */
    public static function overTheWork(Builder $budgets, ChargedTo $account): void
    {
        $budgets->where('scope', self::WORKFORCE)->where('workforce_office_id', $account->office);

        foreach (['workforce_department_id' => [$account->department], 'workforce_deployment_id' => [$account->deployment], 'workforce_role' => [$account->role], 'workforce_project_id' => $account->projects] as $column => $of) {
            $budgets->where(static fn (Builder $either): Builder => $either->whereNull($column)->orWhereIn($column, array_filter($of, static fn (int|string|null $one): bool => $one !== null)));
        }
    }

    public function isOfTheWholeOffice(): bool
    {
        return $this->scope === self::WORKFORCE && array_all(array_slice(self::OF_THE_WORK, 1), fn (string $column): bool => $this->getAttribute($column) === null);
    }

    /** How far this work may go into it: work that is not urgent ends where the part kept for urgent work begins. */
    public function limitFor(?ChargedTo $account): string
    {
        $isKept = $this->rest_for_urgent && $this->warn_at_fraction !== null && $account !== null && ! $account->urgent;

        return $isKept ? BigDecimal::of((string) $this->limit_usd)->multipliedBy((string) $this->warn_at_fraction)->toScale(6, RoundingMode::Down)->__toString() : (string) $this->limit_usd;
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

    private function zone(): string
    {
        // The office of a group has the clock of the business, because it is of none of its companies alone.
        $company = $this->legal_entity_id === null ? $this->office()->first()?->legalEntity()->withoutGlobalScopes()->first() : $this->legalEntity;

        return $company === null ? BusinessTime::zone() : (new EntityClock)->zoneOf($company)['zone'];
    }
}
