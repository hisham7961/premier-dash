<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use App\Providers\Strategy\WhoAsks;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/** A company with a profile, some months of sales, somebody who writes plans and somebody else who decides on them. */
trait PlansWorld
{
    use StrategyWorld;

    private User $decider;

    private const SEES = [P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW, P::DASHBOARD_VIEW, P::DASHBOARD_VIEW_FORECASTS];

    /** @param  list<string>  $more */
    private function openThePlans(array $more = []): void
    {
        $this->travelTo('2026-07-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_PREPARE, ...self::SEES, ...$more]);
        $this->decider = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_APPROVE, ...self::SEES], [$this->books['ours']->id]);
    }

    /**
     * @param  array<string, string>  $markets  country and `present` or `planned`
     * @param  array<string, list<Statement>>  $more  other sections
     */
    private function weAre(array $markets = ['BH' => 'present'], array $more = [], ?LegalEntity $company = null): Knowledge
    {
        $company ??= $this->ours;

        return $this->unattended($company, function () use ($company, $markets, $more): Knowledge {
            StrategyProfileVersion::make($company, [
                Section::ACTIVITIES => [self::says('activity:care', 'Personal care')],
                Section::OFFERS => [self::says('offer:cream', ['name' => 'Rose cream', 'kind' => 'product'])],
                Section::MARKETS => array_map(static fn (string $country, string $state): Statement => self::says('market:'.strtolower($country), ['country' => $country, 'state' => $state], $country), array_keys($markets), array_values($markets)),
                ...$more,
            ], $this->owner);

            return app(CompanyKnowledge::class)->of($company);
        });
    }

    /** @param  list<string>  $needs */
    private static function says(string $key, mixed $value, ?string $market = null, array $needs = []): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, market: $market, needs: $needs);
    }

    /** The same sales every month, with other amounts where they are named by their month. */
    private function weSold(string $from, string $to, string $each, array $but = []): void
    {
        for ($month = CarbonImmutable::parse($from); $month->toDateString() <= $to; $month = $month->addMonth()) {
            $this->mirror('ours')->invoice('S/'.$month->format('Ym'), $month->format('Y-m-10'), ['untaxed' => $but[$month->format('Y-m')] ?? $each]);
        }
    }

    /** What the compliance center would say of each country. */
    private function theLawSays(string $state, string $mark = 'a'): void
    {
        $this->app->instance(ReadsTheLaw::class, new class($state, $mark) implements ReadsTheLaw
        {
            public function __construct(private readonly string $state, private readonly string $mark) {}

            public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
            {
                // As the real one: whoever may not read the compliance center is told nothing of it.
                $reader = WhoAsks::now();

                if ($reader !== null && ! CompanyAuthority::holdsForEntity($reader, P::LEGAL_VIEW, (int) $company->id)) {
                    return new LegalStanding(LegalStanding::NOT_PERMITTED);
                }

                return new LegalStanding($this->state, blockers: $this->state === LegalStanding::BLOCKED ? [Said::of('strategy_plans.in_words', ['words' => 'Invented hindrance '.$this->mark])] : [],
                    conditions: [Said::of('strategy_plans.in_words', ['words' => 'Invented condition '.$this->mark])]);
            }

            public function between(LegalEntity $one, LegalEntity $other): LegalStanding
            {
                return new LegalStanding($this->state);
            }
        });
    }

    /**
     * A plan that can be handed in: twelve months, one goal on sales by the month, one piece of work.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function aPlan(array $with = []): array
    {
        return [
            'name' => 'Grow the shop', 'language' => 'en', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'owner_id' => (int) $this->insider->id, 'countries' => ['BH'],
            'themes' => [['key' => 'growth', 'name' => 'Growth']],
            'objectives' => [['key' => 'more-sales', 'name' => 'Sell more', 'theme_key' => 'growth', 'person_id' => (int) $this->insider->id, 'key_results' => [
                ['key' => 'sales', 'name' => 'Sales in a month', 'measure' => 'metric', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'target' => '2000', 'target_on' => '2027-06-30', 'person_id' => (int) $this->insider->id],
            ]]],
            'initiatives' => [['key' => 'campaign', 'name' => 'Run a campaign', 'objective_keys' => ['more-sales'], 'person_id' => (int) $this->insider->id, 'starts_on' => '2026-08-01', 'due_on' => '2026-10-31',
                'budget' => ['amount' => '500', 'currency' => 'KWD', 'basis' => 'assumed'], 'milestones' => [['key' => 'begun', 'name' => 'It runs', 'on' => '2026-08-15']]]],
            ...$with,
        ];
    }

    /** @param  array<string, mixed>  $with */
    private function begun(array $with = []): int
    {
        return (int) $this->say('POST', 'plans', $this->aPlan($with))->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $with  A plan begun, handed in and approved. */
    private function inForce(array $with = []): int
    {
        $plan = $this->begun($with);
        $this->approved($plan, 1);

        return $plan;
    }

    private function approved(int $plan, int $version): void
    {
        $revision = $this->say('GET', "plans/{$plan}?version={$version}")->json('data.version.revision');
        $digest = $this->say('POST', "plans/{$plan}/versions/{$version}/submit", ['revision' => $revision])->assertOk()->json('data.version.digest');
        $this->yes($plan, $version, $digest)->assertOk();
    }

    private function yes(int $plan, int $version, string $digest, ?User $by = null, bool $fresh = true): TestResponse
    {
        return $this->callAs($by ?? $this->decider, 'POST', $this->at("plans/{$plan}/versions/{$version}/approve"), ['digest' => $digest], $fresh);
    }

    /** @param  array<string, mixed>  $with */
    private function say(string $how, string $where, array $with = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->insider)->json($how, $this->at($where), $with);
    }

    private function at(string $where, ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/'.$where;
    }
}
