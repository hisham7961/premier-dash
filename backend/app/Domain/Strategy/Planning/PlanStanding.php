<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Goals\SumOfBudgets;
use App\Domain\Money\Money;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Brick\Math\BigDecimal;

/** What a version of a plan still lacks: what keeps it from being handed in, and what whoever decides should know. */
final readonly class PlanStanding
{
    public function __construct(private EntityClock $clock, private EvidenceDesk $evidence) {}

    /** @return list<string> */
    public function whyNotHandedIn(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $draft): array
    {
        $objectives = $draft->objectives()->whateverItNeeds()->pluck('key');
        $told = $draft->keyResults()->whateverItNeeds()->pluck('objective_key')->unique();
        $holds = $plan->in_force_version_id;

        return array_values(array_filter([
            $draft->starts_on === null || $draft->ends_on === null ? 'days_are_missing' : ($draft->ends_on->toDateString() < $this->clock->today($who->company)->toDateString() ? 'days_are_over' : null),
            $draft->owner_id === null ? 'nobody_answers_for_it' : null,
            $objectives->isEmpty() ? 'no_objective' : null,
            $objectives->diff($told)->isNotEmpty() ? 'objective_without_a_result' : null,
            // What was approved is not replaced without a word on why and at what price.
            $holds !== null && blank($draft->because) ? 'because_is_missing' : null,
            $holds !== null && blank($draft->trade_off) ? 'trade_off_is_missing' : null,
            $holds !== null && (int) $draft->written_on_id !== (int) $holds ? 'written_on_an_older_one' : null,
        ]));
    }

    /**
     * @param  array<string, LegalStanding>  $law  as its reader may see it
     * @return list<array{what: string, said: Said, is_in_the_way: bool}> what is in the way first
     */
    public function open(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $version, array $law): array
    {
        $open = [];
        $say = static function (string $what, bool $isInTheWay = false, array $with = []) use (&$open): void {
            $open[] = ['what' => $what, 'said' => Said::of('strategy_plans.open.'.$what, $with), 'is_in_the_way' => $isInTheWay];
        };

        if ($version->state === StrategyPlanVersion::DRAFT) {
            foreach ($this->whyNotHandedIn($who, $plan, $version) as $what) {
                $open[] = ['what' => $what, 'said' => Said::of('strategy_plans.problems.'.$what), 'is_in_the_way' => true];
            }
        }

        foreach ($law as $country => $standing) {
            $standing->state === LegalStanding::CLEAR || $say('law_'.$standing->state, $standing->state === LegalStanding::BLOCKED, ['country' => PlaceName::of($country)]);
        }

        $who->isReadyFor(Purpose::PLANNING)->state === 'ready' || $say('profile_says_too_little');
        $results = $version->keyResults()->get();
        $unknown = $results->filter(static fn (StrategyKeyResult $one): bool => ($one->baseline['value'] ?? null) === null)->count();
        $unknown > 0 && $say('baseline_unknown', with: ['count' => $unknown]);
        $nobody = $version->objectives()->whereNull('person_id')->count() + $results->whereNull('person_id')->count();
        $nobody > 0 && $say('nobody_named', with: ['count' => $nobody]);
        $initiatives = $version->initiatives()->get()->keyBy('key');
        $initiatives->isEmpty() && $say('no_work_in_it');
        $undated = $initiatives->filter(static fn (StrategyInitiative $one): bool => $one->starts_on === null || $one->due_on === null || $one->person_id === null)->count();
        $undated > 0 && $say('work_without_a_day_or_a_person', with: ['count' => $undated]);
        $served = $initiatives->flatMap(static fn (StrategyInitiative $one): array => $one->objective_keys)->unique();
        $unserved = $version->objectives()->get()->reject(static fn (StrategyObjective $one): bool => $served->contains($one->key))->count();
        $initiatives->isNotEmpty() && $unserved > 0 && $say('objective_nobody_works_for', with: ['count' => $unserved]);
        $unpriced = $initiatives->filter(static fn (StrategyInitiative $one): bool => $one->budget_amount === null)->count();
        $unpriced > 0 && $say('budget_not_said', with: ['count' => $unpriced]);
        $clashes = array_sum(array_map(static fn (array $one): int => count($one['conflicts']), Roadmap::of($initiatives, [], $this->clock->today($who->company)->toDateString())));
        $clashes > 0 && $say('days_clash', with: ['count' => $clashes]);
        $assumed = count(array_filter($version->assumptions ?? [], static fn (array $one): bool => $one['basis'] === 'assumed' && ! isset($one['metric'])));
        $assumed > 0 && $say('rests_on_assumptions', with: ['count' => $assumed]);
        $this->isMoreThanTheLimit($who, self::budget($version)) && $say('more_than_the_limit');
        $version->profile_version_id !== $who->versionId && $say('profile_is_newer');

        usort($open, static fn (array $a, array $b): int => $b['is_in_the_way'] <=> $a['is_in_the_way']);

        return $open;
    }

    /** @return list<Money> what its work may cost, one sum for each currency */
    public static function budget(StrategyPlanVersion $version): array
    {
        return SumOfBudgets::of($version->initiatives()->whateverItNeeds()->get()->map(static fn (StrategyInitiative $one): array => ['amount' => $one->budget_amount, 'currency' => $one->budget_currency]));
    }

    /** Whether a version states what something costs or brings in. Whoever reads that holds what amounts of the center take. */
    public static function statesMoney(StrategyPlanVersion $version): bool
    {
        return $version->initiatives()->whateverItNeeds()->where(static fn ($its) => $its->whereNotNull('budget_amount')->orWhereNotNull('project'))->exists();
    }

    public static function showsMoney(?User $reader, int $companyId): bool
    {
        return Needed::holds($reader, [Permissions::STRATEGY_VIEW_FINANCE], $companyId);
    }

    /**
     * Against the budgets the profile names in the same currency. In another one nothing is concluded.
     *
     * @param  list<Money>  $asked
     */
    private function isMoreThanTheLimit(Knowledge $who, array $asked): bool
    {
        foreach ($who->limits() as $one) {
            $limit = is_array($one->value) && ($one->value['kind'] ?? null) === 'budget' ? $one->value : [];

            if (preg_match('/^\d+(\.\d+)?$/', (string) ($limit['amount'] ?? '')) === 1
                && array_any($asked, static fn (Money $sum): bool => $sum->currency === ($limit['currency'] ?? null) && BigDecimal::of($sum->toDecimalString())->isGreaterThan($limit['amount']))) {
                return true;
            }
        }

        return false;
    }
}
