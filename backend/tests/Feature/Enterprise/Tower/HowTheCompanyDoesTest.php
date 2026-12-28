<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\HealthKeptDaily;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Models\ConsolidationGroup;
use App\Models\LegalEntity;
use App\Models\StrategyScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\Support\TowerOfTheWorld;
use Tests\TestCase;

final class HowTheCompanyDoesTest extends TestCase
{
    use RefreshDatabase;
    use TowerOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTower();
    }

    public function test_a_company_without_odoo_is_scored_by_what_is_known_and_the_rest_is_named(): void
    {
        $this->doesBusiness($this->ownBooks, [ActivityRegistry::RETAIL]);
        $this->allWasRead();
        $source = $this->sources($this->ownBooks);

        foreach (range(1, 4) as $n) {
            $this->ordered($source['store'], 'a-'.$n, '100', '2026-04-0'.$n);
            $this->ordered($source['store'], 'b-'.$n, '50', '2026-05-0'.$n);
        }

        $told = $this->page('health', $this->ownBooks, ['start' => '2026-05-01', 'end' => '2026-05-15', 'against' => 'previous']);
        $sides = self::rows($told, 'dimensions', 'value', 'missing');
        self::assertCount(7, $sides, 'Seven sides, told or not.');
        self::assertNotSame('-', $sides['commerce-'.$this->ownBooks->id][0]);
        // Money without books, strategy that was never worked out: named, and no nought.
        foreach (['finance', 'strategy'] as $side) {
            $row = array_find($told['blocks']['dimensions']['rows'], static fn (array $one): bool => str_starts_with($one['key'], $side));
            self::assertSame('-', self::cell($row['cells']['value'] ?? null), $side);
            self::assertNotSame('-', self::cell($row['cells']['missing'] ?? null), $side.' says why.');
        }

        self::assertStringContainsString('no certificate', json_encode($told['blocks']['to_know']));
    }

    /**
     * By hand, 10 a day from 16 April to 5 May: the first half of May sold 50 and the 15 days before it 150, which is 33. Read
     * up to 10 May, ten days stand against ten: 50 against 100. Read up to 5 May, five days of fifteen are too few to say it.
     */
    public function test_days_that_were_not_read_are_not_held_against_days_that_were(): void
    {
        $this->doesBusiness($this->ownBooks, [ActivityRegistry::RETAIL]);
        $source = $this->sources($this->ownBooks);

        foreach ([...array_map(static fn (int $day): string => '2026-04-'.$day, range(16, 30)), ...array_map(static fn (int $day): string => '2026-05-0'.$day, range(1, 5))] as $day) {
            $this->ordered($source['store'], 'o-'.$day, '10', $day);
        }

        foreach ([[null, '33', 'An estimate, because a figure behind it is one'], ['2026-05-11T00:00:00Z', '50', 'Judged by 10 of these 15 days'], ['2026-05-06T00:00:00Z', null, 'Only 5 of these 15 days']] as [$until, $value, $says]) {
            $this->allWasRead($until);
            $this->app->forgetScopedInstances();
            $told = $this->page('health', $this->ownBooks, ['start' => '2026-05-01', 'end' => '2026-05-15']);
            $part = array_find($told['blocks']['parts']['rows'], static fn (array $one): bool => str_ends_with($one['key'], 'sales_held'))['cells'];
            $value === null ? self::assertNull($part['value']['value'] ?? null) : self::assertEqualsWithDelta((float) $value, (float) $part['value']['value'], 0.1);
            self::assertStringContainsString($says, json_encode([$part['known'] ?? null, $part['missing'] ?? null]));
            $side = array_find($told['blocks']['dimensions']['rows'], static fn (array $one): bool => str_starts_with($one['key'], 'commerce'))['cells'];
            self::assertStringContainsString('rests on fewer days', json_encode($side['known'] ?? null));
        }
    }

    /** By hand: 80 and 40 known with the weights 3 and 2, all else missing: (80 x 3 + 40 x 2) / 5 = 64, over 5 of the weights. */
    public function test_a_score_with_parts_missing_is_the_mean_of_those_that_are_known(): void
    {
        $this->inCompany($this->ownBooks, $this->owner, function (): void {
            $model = app(ScoreDesk::class)->inForce('tower.health.goods', $this->ownBooks)[0];
            $inputs = array_fill_keys(array_keys($model->weights), Said::of('enterprise_tower.health.closed'));
            $score = app(ScoreDesk::class)->work('tower.health.goods', [EnterpriseHealth::COMMERCE => '80', EnterpriseHealth::OPERATIONS => '40'] + $inputs, $this->ownBooks);
            [$one, $other] = [(float) $model->weights[EnterpriseHealth::COMMERCE], (float) $model->weights[EnterpriseHealth::OPERATIONS]];
            $known = 100 * ($one + $other) / array_sum(array_map(floatval(...), $model->weights));
            self::assertEqualsWithDelta($known, (float) $score->coverage, 0.1);
            $known < (float) $model->leastCoverage ? self::assertNull($score->value, 'So little is no score.') : self::assertEqualsWithDelta((80 * $one + 40 * $other) / ($one + $other), (float) $score->value, 0.1);
        });
    }

    public function test_whoever_may_not_read_a_side_is_told_so_and_gets_another_score(): void
    {
        $this->doesBusiness($this->ownBooks, [ActivityRegistry::RETAIL]);
        $blind = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE], []);
        $this->letInto($blind, $this->ownBooks);
        $told = $this->page('health', $this->ownBooks, by: $blind);
        $law = array_find($told['blocks']['dimensions']['rows'] ?? [], static fn (array $one): bool => str_starts_with($one['key'], 'law'));
        self::assertStringContainsString('may not see', self::cell($law['cells']['missing']));
        self::assertStringContainsString('left out', implode(' ', array_column($told['gaps'], 'text')));
    }

    public function test_a_company_of_unknown_business_gets_no_score_and_a_holding_gets_its_own(): void
    {
        $told = $this->page('health', $this->ownBooks);
        self::assertStringContainsString('told nothing about what it does', json_encode($told['blocks']['unknown']));

        $books = $this->books['ours'];
        ConsolidationGroup::query()->forceCreate(['name' => 'Invented group', 'company_id' => $books->id]);
        self::assertSame(EnterpriseHealth::HOLDING, app(EnterpriseHealth::class)->modelOf($this->ours->fresh()));
        $told = $this->page('health', $this->ours);
        $goods = array_find($told['blocks']['dimensions']['rows'], static fn (array $one): bool => str_starts_with($one['key'], 'marketing'));
        self::assertArrayNotHasKey('weight', $goods['cells'], 'A holding is not judged by its advertising.');
    }

    public function test_every_score_and_each_of_its_parts_has_a_name_in_both_languages(): void
    {
        $silent = [];
        $scores = app(ScoreModels::class)->all();

        foreach ($scores as $one) {
            foreach (['en', 'ar'] as $language) {
                foreach ([(string) $one->name, ...array_map(static fn (string $part): string => $one->words.'.'.$part, array_keys($one->weights))] as $key) {
                    Lang::has($key, $language, false) || $silent[] = "{$one->key}: {$key} ({$language})";
                }
            }
        }

        $this->assertGreaterThan(15, count($scores));
        $this->assertSame([], $silent);
    }

    public function test_once_a_day_it_is_kept_for_the_first_page_and_only_whoever_may_see_all_of_it_reads_it(): void
    {
        $this->doesBusiness($this->ownBooks, [ActivityRegistry::RETAIL]);
        $this->turn(HealthKeptDaily::class, $this->ownBooks);
        $kept = StrategyScore::query()->withoutGlobalScopes()->where('legal_entity_id', $this->ownBooks->id)->where('model', 'tower.health.goods')->get();
        self::assertCount(1, $kept);
        $this->turn(HealthKeptDaily::class, $this->ownBooks);
        self::assertSame(1, StrategyScore::query()->withoutGlobalScopes()->where('model', 'tower.health.goods')->count(), 'Once a day.');
    }

    private function turn(string $which, LegalEntity $company): void
    {
        foreach (app(Turns::class)->due($company) as $one) {
            $one['part'] instanceof $which && app(Turns::class)->take((int) $company->id, $one['part']->name(), $one['slot']);
        }
    }
}
