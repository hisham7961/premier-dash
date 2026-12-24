<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Spend;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Consumption;
use App\Domain\Research\Limits\ResearchBudgets;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\Unit;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What the budget of research has to say where the whole center is looked at: how much is left, and what waits. */
final readonly class ResearchInTheCenter implements SaysWhatWaits, TellsTheTower
{
    private const PAGE = '/strategy/budget';

    public function __construct(
        private Consumption $consumption,
        private ResearchBudgets $budgets,
        private ResearchPauses $pauses,
        private EntityClock $clock,
    ) {}

    public function cards(TowerAsk $ask): array
    {
        if (! $ask->reader->hasPermission(Permissions::STRATEGY_VIEW_SOURCES)) {
            return [];
        }

        $company = $ask->who->company;
        $today = $this->clock->today($company);
        $whole = $this->budgets->inForce((int) $company->id)->filter(static fn (ResearchBudget $one): bool => $one->isForAllOfIt());
        $most = $this->consumption->boundsOf(Allowance::PAGES, $whole)[0]['windows'][Unit::MONTH];
        $taken = Consumption::sumOf($this->consumption->rowsOf((int) $company->id, Allowance::PAGES, $today), null, Unit::MONTH);
        $stopped = $this->pauses->everywhere() !== null || ResearchPause::query()->where('legal_entity_id', $company->id)->whereNull('resumed_at')->exists();

        [$state, $said] = match (true) {
            $stopped => [TowerCard::WATCH, 'stands_still'],
            $taken >= $most => [TowerCard::ACT, 'used_up'],
            $taken * 5 >= $most * 4 => [TowerCard::WATCH, 'nearly_used_up'],
            default => [TowerCard::GOOD, 'enough_left'],
        };

        return [new TowerCard(
            'spend.pages', Said::of('strategy_spend.tower.title'), $state,
            Said::of('strategy_spend.tower.'.$said, ['taken' => BudgetDesk::grouped($taken), 'most' => BudgetDesk::grouped($most)]),
            count: $taken, asOf: $today->toDateString(), link: self::PAGE,
        )];
    }

    public function waiting(LegalEntity $company, User $reader): array
    {
        if (! $reader->hasPermission(Permissions::STRATEGY_VIEW_SOURCES)) {
            return [];
        }

        $mayDecide = $reader->hasPermission(Permissions::STRATEGY_MANAGE_RESEARCH);
        $asked = ResearchBudget::query()->where('legal_entity_id', $company->id)->where('state', ResearchBudget::WAITING)->with('approval')->orderBy('id')->get()
            ->map(fn (ResearchBudget $one): Waiting => new Waiting(
                'spend.budget', (int) $one->id, Said::of('strategy_spend.waits.budget', ['work' => self::work($one->module)]),
                Severity::MEDIUM, $this->dayOf($company, $one->created_at), self::PAGE, $one->approval?->expires_at === null ? null : $this->dayOf($company, $one->approval->expires_at),
                $mayDecide && ($reader->is_owner || (int) $one->asked_by !== (int) $reader->id),
            ));
        $stopped = ResearchPause::query()->where('legal_entity_id', $company->id)->whereNull('resumed_at')->where('cause', ResearchPause::ASKS)->orderBy('id')->get()
            ->map(fn (ResearchPause $one): Waiting => new Waiting(
                'spend.used_up', (int) $one->id, Said::of('strategy_spend.waits.used_up', ['work' => self::work($one->module)]),
                Severity::HIGH, $this->dayOf($company, $one->paused_at), self::PAGE, isTheirs: $mayDecide,
            ));

        return [...$stopped->all(), ...$asked->all()];
    }

    /** @return array{en: string, ar: string} */
    private static function work(?string $module): array
    {
        $key = $module === null ? 'strategy_spend.all_research' : 'strategy_spend.modules.'.$module;

        return ['en' => (string) __($key, locale: 'en'), 'ar' => (string) __($key, locale: 'ar')];
    }

    private function dayOf(LegalEntity $company, \DateTimeInterface $at): string
    {
        return CarbonImmutable::parse($at)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString();
    }
}
