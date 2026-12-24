<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Scoring;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Scoring\ScoreTrend;
use App\Models\StrategyScore;
use App\Models\StrategyScoreModel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Reach weighs 50, trust 30 and price 20, and half of it has to be known. Every value here was worked out by hand. */
final class ScoreDeskTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        app(ScoreModels::class)->register(new ScoreModel('brand.health', ['reach' => '50', 'trust' => '30', 'price' => '20'], '50', 'strategy_core.score'));
    }

    /** 80 × 50 + 60 × 30 + 10 × 20 = 6,000 over 100. */
    #[Test]
    public function a_score_is_the_sum_of_its_parts_by_their_weights(): void
    {
        $score = $this->worked(['reach' => '80', 'trust' => '60', 'price' => '10']);

        $this->assertSame(['60.00', '100.00', 1, null], [$score->value, $score->coverage, $score->modelVersion, $score->whyNone]);
        $this->assertSame(['40.0000', '18.0000', '2.0000'], array_column($score->parts, 'contribution'));
    }

    /** (80 × 50 + 60 × 30) ÷ 80 = 72.50. Counted as nought, the price would make it 58. */
    #[Test]
    public function a_part_that_is_not_known_takes_its_weight_out_and_is_never_a_nought(): void
    {
        $why = Said::of('strategy_core.figures.only_now');
        $score = $this->worked(['reach' => '80', 'trust' => '60', 'price' => $why]);

        $this->assertSame(['72.50', '80.00'], [$score->value, $score->coverage]);
        $this->assertSame(['50.0000', '22.5000', null], array_column($score->parts, 'contribution'));
        $this->assertSame($why, $score->parts[2]->missing);

        $this->assertSame('58.00', $this->worked(['reach' => '80', 'trust' => '60', 'price' => '0'])->value);
    }

    #[Test]
    public function under_the_least_coverage_there_is_no_value_and_the_score_says_how_much_is_known(): void
    {
        $score = $this->worked(['trust' => '100', 'price' => '100', 'reach' => null]);
        $this->assertSame(['100.00', '50.00'], [$score->value, $score->coverage]);

        $score = $this->worked(['trust' => '100']);
        $this->assertSame([null, '30.00'], [$score->value, $score->coverage]);
        $this->assertStringContainsString('30%', $score->whyNone->in('en'));
        $this->assertStringContainsString('50%', $score->whyNone->in('ar'));
        $this->assertSame([null, null, null], array_column($score->parts, 'contribution'));

        // Two of three equal parts are 66.666…, which is less than 66.67 however it is written.
        $thirds = new ScoreModel('thirds', ['a' => '1', 'b' => '1', 'c' => '1'], '66.67', 'strategy_core.score');
        $this->assertNull(ScoreDesk::weigh($thirds, 1, ['a' => '100', 'b' => '100'])->value);
        $this->assertSame('50.00', ScoreDesk::weigh($thirds, 1, ['a' => '100', 'b' => '0', 'c' => '50'])->value);

        $nothing = new ScoreModel('any', ['a' => '1'], '0', 'strategy_core.score');
        $this->assertNull(ScoreDesk::weigh($nothing, 1, [])->value);
    }

    #[Test]
    public function what_stands_in_the_way_is_told_beside_a_high_value_and_does_not_lower_it(): void
    {
        $score = $this->worked(['reach' => '100', 'trust' => '100', 'price' => '100'], [Said::of('strategy_core.law.blocked')]);

        $this->assertSame('100.00', $score->value);
        $this->assertSame(['strategy_core.law.blocked'], array_column($score->blockers, 'key'));
    }

    /** By the other weights: (80 × 20 + 60 × 30 + 10 × 50) ÷ 100 = 39. */
    #[Test]
    public function weights_somebody_approved_hold_for_that_company_alone_and_two_models_lie_side_by_side(): void
    {
        $inputs = ['reach' => '80', 'trust' => '60', 'price' => '10'];
        $other = new ScoreModel('brand.health', ['reach' => '20', 'trust' => '30', 'price' => '50'], '50', 'strategy_core.score');

        $this->assertSame(['60.00', '39.00'], [$this->worked($inputs)->value, ScoreDesk::weigh($other, 2, $inputs)->value]);

        $this->unattended($this->ours, fn () => StrategyScoreModel::query()->create([
            'legal_entity_id' => $this->ours->id, 'model' => 'brand.health', 'version' => 2, 'weights' => $other->weights,
            'least_coverage' => '50', 'because' => 'Price decides here', 'changed_by' => $this->owner->id,
        ]));

        $now = $this->worked($inputs);
        $this->assertSame(['39.00', 2, ['reach', 'trust', 'price']], [$now->value, $now->modelVersion, array_column($now->parts, 'key')]);
        $theirs = $this->unattended($this->theirs, fn (): Score => app(ScoreDesk::class)->work('brand.health', $inputs, $this->theirs));
        $this->assertSame(['60.00', 1], [$theirs->value, $theirs->modelVersion]);
    }

    #[Test]
    public function a_part_nobody_declared_and_a_value_out_of_range_are_refused(): void
    {
        foreach ([['fame' => '10'], ['reach' => '100.01'], ['reach' => '-1']] as $wrong) {
            try {
                $this->worked($wrong);
                $this->fail(json_encode($wrong));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_kept_score_is_one_row_a_day_for_each_state_of_it_and_nobody_changes_it(): void
    {
        $first = $this->kept(['reach' => '80', 'trust' => '60', 'price' => '10']);
        $this->assertTrue($first->is($this->kept(['reach' => '80', 'trust' => '60', 'price' => '10'])));
        $this->assertFalse($first->is($this->kept(['reach' => '81', 'trust' => '60', 'price' => '10'])));

        $foreign = $this->unattended($this->theirs, fn () => StrategyScore::query()->create([
            ...$first->only(['model', 'model_version', 'coverage', 'parts', 'blockers', 'digest', 'worked_on']), 'legal_entity_id' => $this->theirs->id,
        ]));

        try {
            $this->unattended($this->ours, fn () => app(ScoreDesk::class)->keep($this->worked(['reach' => '1']), app(CompanyKnowledge::class)->of($this->ours), $foreign));
            $this->fail('A score of one company was kept of a record of another.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(QueryException::class);
        $this->unattended($this->ours, fn () => $first->update(['value' => '99']));
    }

    #[Test]
    public function two_days_are_compared_only_by_the_same_weights_over_the_same_parts(): void
    {
        $all = ['reach' => '80', 'trust' => '60', 'price' => '10'];
        $this->on('2027-03-01', fn () => $this->kept($all));
        $this->assertSame('strategy_core.score.not_compared.only_one', $this->trend('2027-03-01')->whyNotCompared->key);

        // 90 × 50 + 60 × 30 + 10 × 20 = 6,500: five more.
        $this->on('2027-03-02', fn () => $this->kept(['reach' => '90'] + $all));
        $this->assertSame(['5.00', null], [$this->trend('2027-03-02')->change, $this->trend('2027-03-02')->whyNotCompared]);

        $this->on('2027-03-03', fn () => $this->kept(['reach' => '90', 'trust' => '60']));
        $trend = $this->trend('2027-03-03');
        $this->assertSame([3, null, 'strategy_core.score.not_compared.other_parts'], [count($trend->scores), $trend->change, $trend->whyNotCompared->key]);
    }

    #[Test]
    public function a_score_that_rests_on_the_profit_is_not_there_for_whoever_may_not_see_it(): void
    {
        $this->kept(['reach' => '80', 'trust' => '60'], [P::FINANCE_VIEW_PROFIT]);

        $this->assertSame([], $this->readingAs($this->insider, fn (): ScoreTrend => app(ScoreDesk::class)->trend('brand.health', $this->ours))->scores);
        $this->assertCount(1, $this->readingAs($this->owner, fn (): ScoreTrend => app(ScoreDesk::class)->trend('brand.health', $this->ours))->scores);
    }

    /** 80 in all on the first day, 90 on the second morning, and 20 later that day out of what not everybody may see. */
    #[Test]
    public function a_trend_leaves_out_a_day_whose_last_score_is_withheld_and_says_that_it_does(): void
    {
        $of = static fn (string $value): array => ['reach' => $value, 'trust' => $value, 'price' => $value];
        $this->on('2027-03-01', fn () => $this->kept($of('80')));
        $this->on('2027-03-02', fn () => [$this->kept($of('90')), $this->kept($of('20'), [P::FINANCE_VIEW_PROFIT])]);
        $read = fn ($reader): ScoreTrend => $this->on('2027-03-02', fn () => $this->readingAs($reader, fn (): ScoreTrend => app(ScoreDesk::class)->trend('brand.health', $this->ours)));

        $trend = $read($this->insider);
        $this->assertSame([['80.00'], true, null, 'strategy_core.score.not_compared.withheld'], [array_column($trend->jsonSerialize()['points'], 'value'), $trend->withheld, $trend->change, $trend->whyNotCompared->key]);
        $this->assertSame(['-60.00', false], [$read($this->owner)->change, $read($this->owner)->withheld]);
    }

    /** 100 for reach alone is 50 by the weights of before and 10 by those of after. */
    #[Test]
    public function two_scores_are_not_compared_where_the_declared_weights_became_others(): void
    {
        $its = ['reach' => '100', 'trust' => '0', 'price' => '0'];
        $this->on('2027-03-01', fn () => $this->kept($its));
        app(ScoreModels::class)->register(new ScoreModel('brand.health', ['reach' => '10', 'trust' => '70', 'price' => '20'], '50', 'strategy_core.score'));
        $this->on('2027-03-02', fn () => $this->kept($its));

        $trend = $this->trend('2027-03-02');
        $this->assertSame([['50.00', '10.00'], null, 'strategy_core.score.not_compared.other_weights'], [array_column($trend->jsonSerialize()['points'], 'value'), $trend->change, $trend->whyNotCompared->key]);
    }

    /**
     * @param  array<string, string|Said|null>  $inputs
     * @param  list<Said>  $blockers
     */
    private function worked(array $inputs, array $blockers = []): Score
    {
        return $this->unattended($this->ours, fn (): Score => app(ScoreDesk::class)->work('brand.health', $inputs, $this->ours, $blockers));
    }

    /**
     * @param  array<string, string>  $inputs
     * @param  list<string>  $needs
     */
    private function kept(array $inputs, array $needs = []): StrategyScore
    {
        return $this->unattended($this->ours, fn (): StrategyScore => app(ScoreDesk::class)->keep(
            $this->worked($inputs), app(CompanyKnowledge::class)->of($this->ours), needs: $needs,
        ));
    }

    private function trend(string $day): ScoreTrend
    {
        return $this->on($day, fn (): ScoreTrend => $this->unattended($this->ours, fn (): ScoreTrend => app(ScoreDesk::class)->trend('brand.health', $this->ours)));
    }

    private function on(string $day, \Closure $work): mixed
    {
        $this->travelTo($day.' 09:00:00');

        try {
            return $work();
        } finally {
            $this->travelBack();
        }
    }
}
