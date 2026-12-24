<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use Illuminate\Support\Collection;

/** The budgets that hold today, by the calendar and the clock of their company. Asked inside the scope of that company. */
final readonly class BudgetsInForce
{
    public function __construct(private EntityClock $clock) {}

    /** @return Collection<int, ResearchBudget> */
    public function of(int $companyId): Collection
    {
        $budgets = ResearchBudget::query()->where('legal_entity_id', $companyId)->where('state', ResearchBudget::IN_FORCE)->orderBy('id')->get();

        if ($budgets->every(static fn (ResearchBudget $one): bool => $one->until === null)) {
            return $budgets;
        }

        $today = $this->clock->today(LegalEntity::query()->findOrFail($companyId))->toDateString();

        return $budgets->filter(static fn (ResearchBudget $one): bool => $one->until === null || $one->until->toDateString() >= $today)->values();
    }

    /**
     * Those that bind this errand, the narrowest first.
     *
     * @return Collection<int, ResearchBudget>
     */
    public function binding(Errand $errand): Collection
    {
        return $this->of($errand->companyId)
            ->filter(static fn (ResearchBudget $one): bool => $one->module === null || $one->module === $errand->module)
            ->filter(static fn (ResearchBudget $one): bool => $one->watchlist_id === null || (int) $one->watchlist_id === $errand->watchlistId)
            ->sortByDesc(static fn (ResearchBudget $one): int => (int) ($one->watchlist_id !== null) * 4 + (int) ($one->module !== null) * 2 + (int) ($one->provider !== null))
            ->values();
    }

    /** Whether the narrowest budget that fits this names the source among those it pays for. One without money names none. */
    public function pays(Errand $errand, string $provider): bool
    {
        $narrowest = $this->binding($errand)->first(static fn (ResearchBudget $one): bool => $one->provider === null || $one->provider === $provider);

        return in_array($provider, $narrowest->paid_sources ?? [], true);
    }

    /** Hours are for work nobody is waiting for. Whoever asks is given an answer at any time. */
    public function outsideTheHours(Errand $errand): ?UsedUp
    {
        $budget = $errand->askedBy !== null ? null : $this->binding($errand)->first(static fn (ResearchBudget $one): bool => $one->from_hour !== null);

        if ($budget === null) {
            return null;
        }

        $zone = $this->clock->zoneOf(LegalEntity::query()->findOrFail($errand->companyId))['zone'];
        $now = now()->toImmutable()->setTimezone($zone);
        [$from, $until, $hour] = [(int) $budget->from_hour, (int) $budget->until_hour, $now->hour];

        if ($from < $until ? $hour >= $from && $hour < $until : $hour >= $from || $hour < $until) {
            return null;
        }

        $again = $now->setTime($from, 0);

        return new UsedUp(Unit::DAY, UsedUp::OUTSIDE_HOURS, null, (int) $budget->id, ResearchBudget::QUEUE, $again->isAfter($now) ? $again : $again->addDay());
    }
}
