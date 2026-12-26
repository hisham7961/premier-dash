<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Quality\Issues;
use App\Domain\Workforce\Quality\MeasureCatalogue;
use App\Domain\Workforce\Quality\Measured;
use App\Domain\Workforce\Quality\Measures;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeasure;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/**
 * An invented July, counted by hand. Five pieces of work of one analyst:
 *
 * | work | figures agreed | sources | looked at          | due and finished    |
 * | one  | 10 of 10       | yes     | accepted, a person | 10 July, the 9th    |
 * | two  | 3 of 5, then 5 | yes     | returned, accepted | 12 July, the 13th   |
 * | three| 5 of 5         | no      | nobody             | 20 July, on the day |
 * | four | none           | yes     | accepted, an AI    | no day              |
 * | five | not made       |         |                    | 25 July, still open |
 */
final class MeasuresTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    private WorkforceDeployment $analyst;

    /** @var array<string, WorkforceOrder> */
    private array $work = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-08-05 09:00:00');
        $this->openTheQuality();
        $this->analyst = $this->financial('Layla', [['measure' => 'accuracy', 'target' => '95'], ['measure' => 'evidence', 'target' => '70']]);
        $this->july($this->analyst);
    }

    #[Test]
    public function an_invented_month_counted_by_hand(): void
    {
        $july = $this->measures('from=2027-07-01&until=2027-07-31');

        $this->is($july['accuracy'], 'verified', 18, 20, 3, 4);
        $this->is($july['evidence'], 'verified', 3, 4, 4, 4);
        $this->is($july['accepted_first_time'], 'sampled', 2, 3, 3, 4);
        self::assertSame(['by_people' => 2, 'by_ai' => 1], $july['accepted_first_time']['extra']);
        $this->is($july['rework'], 'verified', 1, 4, 4, 4);
        $this->is($july['on_time'], 'verified', 2, 4, 4, 4);
        $this->is($july['broke_off'], 'verified', 1, 5, 5, 5);
        self::assertSame(['unavailable', 'nothing_was_forecast', null], [$july['forecast_error']['state']['code'], $july['forecast_error']['why']['code'], $july['forecast_error']['numerator']]);
        // Nothing here is a count of work, of tokens or of hours.
        self::assertSame([], array_filter(array_keys(MeasureCatalogue::ALL), static fn (string $one): bool => preg_match('/token|hour|count|volume|number|speed/', $one) === 1));
    }

    #[Test]
    public function no_share_is_given_where_too_little_was_counted(): void
    {
        $july = $this->measures('from=2027-07-01&until=2027-07-31');
        self::assertSame([null, 'too_few_to_say', null, 20], [$july['accuracy']['share'], $july['accuracy']['why']['code'], $july['accuracy']['reaches'], $july['accuracy']['least_sample']]);

        // An office may be content with fewer, and not with fewer than ten.
        $this->rule(['least_sample' => 9], 422);
        $this->rule(['least_sample' => 10]);
        $july = $this->measures('from=2027-07-01&until=2027-07-31');
        self::assertSame([null, 10], [$july['evidence']['share'], $july['evidence']['least_sample']]);

        $of = static fn (string $key, int $n, int $all, string $target): Measured => new Measured($key, Measured::VERIFIED, $n, $all, 20, 20, 20, target: $target);
        self::assertSame(['90.0', false], [$of('accuracy', 18, 20, '95')->share(), $of('accuracy', 18, 20, '95')->reaches()]);
        // Of what is better the less there is of it, less reaches the target.
        self::assertSame(['66.7', true], [$of('rework', 2, 3, '70 %')->share(), $of('rework', 2, 3, '70 %')->reaches()]);
        self::assertNull($of('accuracy', 18, 20, 'as good as it gets')->reaches());
    }

    #[Test]
    public function days_without_work_are_not_available_and_not_nought(): void
    {
        foreach ($this->measures('from=2027-05-01&until=2027-05-31') as $one) {
            self::assertSame(['unavailable', null, null, null], [$one['state']['code'], $one['numerator'], $one['denominator'], $one['share']], $one['key']);
            self::assertNotNull($one['why']);
        }
    }

    #[Test]
    public function what_a_model_says_of_its_own_accuracy_counts_for_nothing(): void
    {
        $counted = fn (): array => [($one = $this->counted('accuracy', '08'))->state, $one->numerator, $one->denominator];
        $work = $this->made($this->analyst, 'sure of itself', '2027-08-02');
        $this->deliverable($work, '2027-08-02', content: json_encode(['asked' => [], 'answer' => [['en' => 'I am 99% accurate.', 'ar' => 'دقتي 99%.']], 'confidence' => 0.99, 'accuracy' => '0.99', 'figures' => []], JSON_THROW_ON_ERROR));
        $this->checked($work, 'has_its_sources', 'passed', [], '2027-08-02');
        self::assertSame(['unavailable', null, null], $counted());

        // The books are asked, and only one figure of its four is the one they hold.
        $this->checked($work, 'agrees_with_the_engine', 'failed', ['compared' => 4, 'agreed' => 1, 'moved_on' => 0, 'not_asked' => 0], '2027-08-02');
        self::assertSame([1, 4], array_slice($counted(), 1));
    }

    #[Test]
    public function a_month_that_is_over_is_kept_once_and_stays_what_it_was(): void
    {
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        $kept = $this->pastTheDoors(static fn (): array => WorkforceMeasure::query()->orderBy('id')->get()->toArray());
        self::assertNotSame([], $kept);
        self::assertSame(['2027-07-01', '2027-07-31'], [substr($kept[0]['from_on'], 0, 10), substr($kept[0]['until_on'], 0, 10)]);

        $this->checked($this->work['three'], 'agrees_with_the_engine', 'failed', ['compared' => 100, 'agreed' => 0, 'moved_on' => 0, 'not_asked' => 0], '2027-07-30', plan: 2);
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        self::assertSame($kept, $this->pastTheDoors(static fn (): array => WorkforceMeasure::query()->orderBy('id')->get()->toArray()));

        $months = $this->performance('')['months'];
        $accuracy = collect($months[0]['measures'])->firstWhere('key', 'accuracy');
        self::assertSame([18, 20, MeasureCatalogue::METHOD], [$accuracy['numerator'], $accuracy['denominator'], $months[0]['method_version']]);
    }

    #[Test]
    public function only_like_work_of_the_same_role_is_laid_side_by_side(): void
    {
        $other = $this->financial('Salem');
        $days = 'from=2027-07-01&until=2027-07-31&with=d'.$other->id;
        self::assertSame('no_work_in_common', $this->performance($days)['beside']['why']['code']);

        $its = $this->made($other, 'one', '2027-07-08', ['work' => 'sales']);
        $this->checked($its, 'agrees_with_the_engine', 'passed', ['compared' => 4, 'agreed' => 4, 'moved_on' => 0, 'not_asked' => 0], '2027-07-08');
        $beside = $this->performance($days)['beside'];
        self::assertSame([true, ['sales']], [$beside['comparable'], $beside['works']]);
        self::assertSame([4, 4], [collect($beside['other'])->firstWhere('key', 'accuracy')['numerator'], collect($beside['other'])->firstWhere('key', 'accuracy')['denominator']]);

        $lawyer = $this->employ($this->oursOffice, [], ['template_key' => 'chief_auditor', 'template_version' => 1]);
        self::assertSame('another_role', $this->performance('with=d'.$lawyer->id)['beside']['why']['code']);
        self::assertSame(['d'.$other->id], array_column($this->performance('')['others'], 'id'), 'only whoever has the same role is offered');
    }

    #[Test]
    public function what_it_cost_is_the_ledger_for_those_who_may_see_costs_and_a_call_without_a_price_is_no_nought(): void
    {
        $address = $this->at('performance/'.$this->analyst->id.'?from=2027-07-01&until=2027-07-31');
        self::assertNull($this->callAs($this->insider, 'GET', $address)->assertOk()->json('data.cost'));

        $cost = $this->callAs($this->owner, 'GET', $address)->assertOk()->json('data.cost');
        // 0.10, 0.20 and 0.05 dollars, and two runs with a call nobody was told the price of.
        self::assertSame(['runs' => 5, 'unknown' => 2, 'results' => 3, 'spent' => [['currency' => 'USD', 'amount' => '0.350000', 'per_result' => null]]], $cost);

        // The bill of one of them comes later, and the other asked for nothing that costs.
        [$first, $second] = DB::table('ai_spend')->where('workforce_office_id', $this->oursOffice->id)->where('cost_known', false)->orderBy('id')->pluck('id')->all();
        DB::table('ai_spend')->where('id', $first)->update(['cost_known' => true, 'actual_cost' => '0.10', 'billed_at' => '2027-07-25 09:00:00']);
        DB::table('ai_spend')->where('id', $second)->delete();
        $cost = $this->callAs($this->owner, 'GET', $address)->assertOk()->json('data.cost');
        self::assertSame(['runs' => 5, 'unknown' => 0, 'results' => 3, 'spent' => [['currency' => 'USD', 'amount' => '0.450000', 'per_result' => '0.150000']]], $cost);
    }

    #[Test]
    public function work_its_reader_may_not_open_is_not_counted_for_them_and_they_are_told_that_some_is_left_out(): void
    {
        $this->pastTheDoors(fn (): int => app(Measures::class)->keepTheMonth($this->oursOffice));
        $page = fn (): array => $this->callAs($this->insider, 'GET', $this->at("performance/{$this->analyst->id}?from=2027-07-01&until=2027-07-31"))->assertOk()->json('data');
        $before = $page();
        self::assertSame([4, 0, []], [$before['results'], $before['left_out'], $before['months_left_out']]);
        self::assertNotSame([], $before['months']);

        // One piece of work rests on what the reader does not hold.
        $this->pastTheDoors(fn () => DB::table('workforce_orders')->where('id', $this->work['one']->id)->update(['needs' => json_encode([P::LEGAL_APPROVE_CLOSING])]));
        $after = $page();
        self::assertSame([3, 1, [], ['2027-07-01']], [$after['results'], $after['left_out'], $after['months'], $after['months_left_out']]);
        self::assertSame([1], array_column(array_filter($this->callAs($this->insider, 'GET', $this->at('performance?from=2027-07-01&until=2027-07-31'))->json('data.staff'), fn (array $one): bool => $one['who']['id'] === 'd'.$this->analyst->id), 'left_out'));

        // Whoever holds everything sees all of it still.
        self::assertSame([4, 0], [($all = $this->callAs($this->owner, 'GET', $this->at("performance/{$this->analyst->id}?from=2027-07-01&until=2027-07-31"))->assertOk()->json('data'))['results'], $all['left_out']]);
    }

    #[Test]
    public function the_page_of_everybody_says_what_lies_on_their_tables_and_ranks_nobody(): void
    {
        $said = $this->callAs($this->insider, 'GET', $this->at('performance?from=2027-07-01&until=2027-07-31'))->assertOk()->json('data');
        self::assertSame(['open' => 1, 'late' => 1, 'in_review' => 0, 'stuck' => 0], $said['staff'][0]['load']);
        self::assertStringNotContainsString('rank', json_encode($said, JSON_THROW_ON_ERROR));
        // No measure of a person is anywhere: whoever is told of here is an AI employee.
        self::assertSame(['ai'], array_values(array_unique(array_column(array_column($said['staff'], 'who'), 'being'))));

        // So many days until today, today among them, and one department alone.
        $month = $this->callAs($this->insider, 'GET', $this->at('performance?days=30&department='.$this->analyst->department_id))->assertOk()->json('data');
        self::assertSame(29, (int) CarbonImmutable::parse($month['from'])->diffInDays($month['until']));
        self::assertSame($this->callAs($this->insider, 'GET', $this->at('performance'))->json('data.until'), $month['until']);
        self::assertContains('d'.$this->analyst->id, array_column(array_column($month['staff'], 'who'), 'id'));
        self::assertSame([], $this->callAs($this->insider, 'GET', $this->at('performance?department=999999'))->assertOk()->json('data.staff'));
        $this->callAs($this->insider, 'GET', $this->at('performance?days=30&from=2027-07-01&until=2027-07-31'))->assertStatus(422);

        $this->callAs($this->stranger, 'GET', $this->at('performance'))->assertNotFound();
        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/performance/{$this->analyst->id}")->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->at('performance?from=2020-01-01&until=2027-07-31'))->assertStatus(422);
    }

    #[Test]
    public function an_estimate_is_held_to_what_was_measured_later(): void
    {
        // Said to come to 105, 90 and 60. It came to 100 each time but the last, which nobody measured yet.
        foreach (['105.000' => '100.000', '90.000' => '80.000', '60.000' => null] as $said => $came) {
            $day = $came === null ? '2027-07-31' : ($said === '105.000' ? '2027-07-10' : '2027-07-11');
            $this->deliverable($this->made($this->analyst, 'forecast', '2027-07-05'), '2027-07-05', content: $this->figure($said, $day, true));
            $came === null || $this->deliverable($this->made($this->analyst, 'came', '2027-07-20'), '2027-07-20', content: $this->figure($came, $day, false));
        }

        $one = $this->measures('from=2027-07-01&until=2027-07-31')['forecast_error'];
        // 5 of a hundred off is near, 10 on 80 is 125 of a thousand and is not.
        $this->is($one, 'sampled', 1, 2, 2, 3);
        self::assertSame(['median_error_thousandths' => 50], $one['extra']);
    }

    #[Test]
    public function a_false_alert_counts_by_the_first_look_and_what_was_asked_for_is_no_alert(): void
    {
        $look = function (string $title, string $kind, ?string $verdict, bool $isFalse = false): WorkforceOrder {
            $order = $this->made($this->analyst, $title, '2027-07-05', ['kind' => $kind]);
            $made = $this->deliverable($order, '2027-07-05');
            $this->checked($order, 'has_its_sources', 'passed', [], '2027-07-05');
            $verdict === null || $this->looked($order, $made, $verdict, '2027-07-06', issues: $isFalse ? [Issues::FALSE_ALERT] : []);

            return $order;
        };
        $false = $look('It fell', 'event', 'returned', true);
        $look('It rose', 'event', 'accepted');
        $look('Of the week', 'scheduled', 'accepted');
        $look('Nobody looked', 'event', null);
        // Somebody asked for this one, so nothing was raised by it.
        $look('Asked for', 'direct', 'returned', true);
        $counted = fn (): array => [($one = $this->counted('false_alerts', '07'))->state, $one->numerator, $one->denominator, $one->sample, $one->ofAll];
        self::assertSame(['sampled', 1, 3, 3, 4], $counted());

        // Put right a day later, it was a false alert all the same, and both looks stay.
        $this->looked($false, $this->deliverable($false, '2027-07-07', number: 2), 'accepted', '2027-07-08');
        self::assertSame(['sampled', 1, 3, 3, 4], $counted());
        self::assertSame(['returned', 'accepted'], $this->pastTheDoors(static fn (): array => WorkforceReview::query()->where('order_id', $false->id)->orderBy('id')->pluck('verdict')->all()));
    }

    #[Test]
    public function an_outcome_counts_once_by_the_last_word_beside_those_nobody_spoke_of(): void
    {
        foreach (['a', 'b', 'c'] as $one) {
            $this->work[$one] = $this->made($this->analyst, $one, '2027-07-05', ['look_on' => '2027-07-20', 'expected_outcome' => 'The margin rises']);
            $this->deliverable($this->work[$one], '2027-07-05');
        }

        // The day of this one lies in August.
        $this->made($this->analyst, 'later', '2027-07-05', ['look_on' => '2027-08-02', 'expected_outcome' => 'The margin rises']);
        $say = fn (string $of, string $verdict) => $this->callAs($this->insider, 'POST', $this->at("orders/{$this->work[$of]->id}/outcome"), ['verdict' => $verdict, 'note' => 'It is so'])->assertCreated();
        $of = fn (string $days): array => [($one = $this->cameTrue($days))->state, $one->numerator, $one->denominator, $one->ofAll];
        self::assertSame(['pending', null, null, 3], $of('07'));

        $this->travelTo('2027-07-25 09:00:00');

        foreach (['did_not', 'came_true', 'came_true', 'came_true'] as $verdict) {
            $say('a', $verdict);
        }

        self::assertSame(['sampled', 1, 1, 3], $of('07'));
        $say('b', 'did_not');
        $say('c', 'came_true');
        self::assertSame(['verified', 2, 3, 3], $of('07'));
        $this->travelTo('2027-08-05 09:00:00');
        self::assertSame(['pending', null, null, 1], $of('08'));
    }

    #[Test]
    public function the_first_look_is_the_first_whenever_it_was_and_days_are_verified_by_their_own_results(): void
    {
        // Sent back in June and accepted in July is accepted, and not the first time.
        $late = $this->made($this->analyst, 'late', '2027-07-03');
        $this->looked($late, $this->deliverable($late, '2027-06-28', 'sent_back'), 'returned', '2027-06-28');
        $this->looked($late, $this->deliverable($late, '2027-07-03', number: 2), 'accepted', '2027-07-03');
        $this->is($this->measures('from=2027-07-01&until=2027-07-31')['accepted_first_time'], 'sampled', 2, 3, 3, 4);

        // Nobody looked at what was made in the first days of June. What was looked at then was made in May.
        foreach (['new' => '2027-06-05', 'old' => '2027-05-20'] as $title => $on) {
            $this->work[$title] = $this->made($this->analyst, $title, $on);
            $this->checked($this->work[$title], 'has_its_sources', 'passed', [], $on);
        }

        $this->looked($this->work['old'], $this->deliverable($this->work['old'], '2027-05-20'), 'accepted', '2027-06-02');
        $this->is($this->measures('from=2027-06-01&until=2027-06-20')['accepted_first_time'], 'sampled', 1, 1, 1, 2);
    }

    #[Test]
    public function work_that_is_late_is_late_in_the_month_of_its_day_and_in_no_other(): void
    {
        $this->made($this->analyst, 'x', '2027-08-04', ['due_at' => '2027-08-03 12:00:00', 'stage' => 'running']);

        $this->is($this->measures('from=2027-07-01&until=2027-07-31')['on_time'], 'verified', 2, 4, 4, 4);
        $this->is($this->measures('from=2027-08-01&until=2027-08-05')['on_time'], 'verified', 0, 1, 1, 1);
    }

    #[Test]
    public function an_estimate_of_what_came_to_nought_was_missed_and_did_come_due(): void
    {
        foreach ([['500.000', '2027-07-10', '0.000'], ['0.000', '2027-07-11', '0.000'], ['105.000', '2027-07-12', '100.000']] as [$said, $day, $came]) {
            $this->deliverable($this->made($this->analyst, 'forecast', '2027-07-05'), '2027-07-05', content: $this->figure($said, $day, true));
            $this->deliverable($this->made($this->analyst, 'came', '2027-07-20'), '2027-07-20', content: $this->figure($came, $day, false));
        }

        $one = $this->measures('from=2027-07-01&until=2027-07-31')['forecast_error'];
        $this->is($one, 'verified', 2, 3, 3, 3);
        self::assertSame(['came_to_nought' => 1, 'median_error_thousandths' => 0], collect($one['extra'])->sortKeys()->all());
    }

    private function cameTrue(string $month): Measured
    {
        return $this->counted('came_true', $month);
    }

    private function counted(string $key, string $month): Measured
    {
        return $this->inOffice($this->oursOffice, $this->insider, function () use ($key, $month): Measured {
            $all = app(Measures::class)->records($this->oursOffice, [(int) $this->analyst->id], "2027-{$month}-01", $month === '07' ? '2027-07-31' : '2027-08-05');

            return Measures::one($key, $all, 20);
        });
    }

    private function financial(string $name, array $goals = []): WorkforceDeployment
    {
        $one = $this->employ($this->oursOffice, ['goals' => $goals], ['name_en' => $name, 'template_key' => 'financial_analyst', 'template_version' => 1]);

        return $this->pastTheDoors(function () use ($one): WorkforceDeployment {
            $one->forceFill(['department_id' => WorkforceDepartment::query()->firstOrCreate(['office_id' => $this->oursOffice->id, 'key' => 'finance'], ['name_en' => 'Finance', 'name_ar' => 'المالية'])->id])->save();

            return $one;
        });
    }

    private function july(WorkforceDeployment $one): void
    {
        $all = static fn (int $agreed, int $of): array => ['compared' => $of, 'agreed' => $agreed, 'moved_on' => 0, 'not_asked' => 0];
        $this->work['one'] = $this->made($one, 'one', '2027-07-09', ['due_at' => '2027-07-10 12:00:00']);
        $this->work['two'] = $this->made($one, 'two', '2027-07-13', ['due_at' => '2027-07-12 12:00:00']);
        $this->work['three'] = $this->made($one, 'three', '2027-07-20', ['due_at' => '2027-07-20 09:00:00']);
        $this->work['four'] = $this->made($one, 'four', '2027-07-22');
        $this->work['five'] = $this->made($one, 'five', '2027-07-22', ['due_at' => '2027-07-25 12:00:00', 'stage' => 'running']);

        foreach ([['one', 'passed', $all(10, 10), 'passed'], ['two', 'failed', $all(3, 5), 'passed'], ['three', 'passed', $all(5, 5), 'failed'], ['four', 'not_applicable', [], 'passed']] as [$work, $books, $saw, $sources]) {
            $this->checked($this->work[$work], 'agrees_with_the_engine', $books, $saw, '2027-07-09');
            $this->checked($this->work[$work], 'has_its_sources', $sources, [], '2027-07-09');
        }

        // The same work gone over again: what it came to at first is what is counted.
        $this->checked($this->work['two'], 'agrees_with_the_engine', 'passed', $all(5, 5), '2027-07-13');
        $first = $this->deliverable($this->work['two'], '2027-07-11', 'sent_back');
        $this->looked($this->work['two'], $first, 'returned', '2027-07-11');
        $this->looked($this->work['two'], $this->deliverable($this->work['two'], '2027-07-13', run: '0.10', number: 2), 'accepted', '2027-07-13');
        $this->looked($this->work['one'], $this->deliverable($this->work['one'], '2027-07-09', run: '0.20'), 'accepted', '2027-07-09');
        $auditor = $this->employ($this->oursOffice, [], ['name_en' => 'Salem', 'template_key' => 'chief_auditor', 'template_version' => 1], state: WorkforceDeployment::DRAFT);
        $this->looked($this->work['four'], $this->deliverable($this->work['four'], '2027-07-22', run: '0.05'), 'accepted', '2027-07-23', $auditor);
        $this->ran($this->work['three'], '2027-07-20', null);
        $this->ran($this->work['five'], '2027-07-22', null, 'failed');
    }

    private function made(WorkforceDeployment $one, string $title, string $on, array $as = []): WorkforceOrder
    {
        $work = $as['work'] ?? 'sales';
        unset($as['work']);
        $order = $this->order($this->oursOffice, $one, $as + ['stage' => 'completed', 'skill_key' => $work, 'purpose' => $title, 'due_zone' => isset($as['due_at']) ? 'Asia/Kuwait' : null, 'due_on' => isset($as['due_at']) ? substr($as['due_at'], 0, 10) : null]);
        $this->pastTheDoors(static function () use ($order, $on): void {
            $order->forceFill(['created_at' => '2027-07-02 08:00:00'])->save();
            DB::table('tasks')->where('id', $order->task_id)->whereNotNull('completed_at')->update(['completed_at' => $on.' 09:00:00']);
        });

        return $order;
    }

    private function checked(WorkforceOrder $order, string $key, string $state, array $saw, string $on, int $plan = 1): void
    {
        DB::table('workforce_checks')->insert(['office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $this->deliverableOf($order), 'gate' => (string) Str::uuid(), 'moment' => 'after', 'key' => $key, 'state' => $state, 'severity' => 'material',
            'why' => $state === 'passed' ? null : 'another_amount', 'saw' => json_encode((object) $saw), 'plan_version' => $plan, 'deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'digest' => str_repeat('a', 64), 'list_version' => 1, 'created_at' => $on.' 09:00:00']);
    }

    private function deliverableOf(WorkforceOrder $order): int
    {
        return (int) (DB::table('workforce_deliverables')->where('order_id', $order->id)->min('id') ?? DB::table('workforce_deliverables')->insertGetId(['office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 99, 'form' => 'answer', 'content' => json_encode((new WorkResult(['purpose' => 'To know', 'form' => 'answer', 'plan' => 1], []))->toArray()),
            'digest' => str_repeat('a', 64), 'state' => 'made', 'plan_version' => 1, 'deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'created_at' => '2027-07-09 09:00:00', 'updated_at' => '2027-07-09 09:00:00']));
    }

    /** @param  string|null  $run  what the run that made it cost, or null where no run did */
    private function deliverable(WorkforceOrder $order, string $on, string $state = 'passed', ?string $run = null, int $number = 1, ?string $content = null): int
    {
        return DB::table('workforce_deliverables')->insertGetId(['office_id' => $order->office_id, 'order_id' => $order->id, 'run_id' => $run === null ? null : $this->ran($order, $on, $run), 'number' => $number, 'form' => 'answer', 'content' => $content ?? json_encode((new WorkResult(['purpose' => 'To know', 'form' => 'answer', 'plan' => 1], []))->toArray()), 'digest' => str_repeat('b', 64),
            'state' => $state, 'why' => $state === 'passed' ? null : 'sent_back', 'plan_version' => 1, 'deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'checked_at' => $on.' 09:00:00', 'settled_at' => $on.' 09:00:00', 'created_at' => $on.' 09:00:00', 'updated_at' => $on.' 09:00:00']);
    }

    /** @param  string|null  $cost  in dollars, or null where the provider named no price */
    private function ran(WorkforceOrder $order, string $on, ?string $cost, string $outcome = 'completed'): int
    {
        $run = DB::table('workforce_runs')->insertGetId(['office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'state' => 'ended', 'deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'on_behalf_of' => $order->on_behalf_of,
            'queued_at' => $on.' 08:00:00', 'began_at' => $on.' 08:00:00', 'ended_at' => $on.' 09:00:00', 'outcome' => $outcome, 'why' => $outcome === 'completed' ? null : 'went_wrong', 'cost' => $cost, 'cost_currency' => $cost === null ? null : 'USD', 'created_at' => $on.' 08:00:00', 'updated_at' => $on.' 09:00:00']);
        DB::table('ai_spend')->insert(['state' => 'settled', 'estimated_cost' => '0.90', 'actual_cost' => $cost, 'cost_known' => $cost !== null, 'purpose' => 'strategy_words', 'provider' => 'invented', 'reserved_at' => $on.' 08:10:00', 'settled_at' => $on.' 08:11:00',
            'workforce_office_id' => $order->office_id, 'workforce_deployment_id' => $order->deployment_id, 'workforce_order_id' => $order->id, 'workforce_run_id' => $run, 'calls' => 1]);

        return $run;
    }

    /** @param  list<string>  $issues */
    private function looked(WorkforceOrder $order, int $deliverable, string $verdict, string $on, ?WorkforceDeployment $by = null, array $issues = []): void
    {
        $this->pastTheDoors(fn () => WorkforceReview::query()->create([
            'office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $deliverable, 'kind' => 'due', 'level' => $by === null ? 'person' : 'reviewer', 'why' => 'asked_by_its_risk', 'state' => 'given', 'verdict' => $verdict, 'method' => 'read_by_a_person',
            'digest' => str_repeat('b', 64), 'plan_version' => 1, 'worker_id' => $order->deployment_id, 'worker_version_id' => $order->version_id, 'reviewer_user_id' => $by === null ? $this->owner->id : null, 'reviewer_deployment_id' => $by?->id, 'answers_to' => $by === null ? null : $this->owner->id,
            'given_at' => CarbonImmutable::parse($on.' 10:00:00'), 'findings' => array_map(static fn (string $one): array => ['issue' => $one, 'severity' => 'material'], $issues),
        ]));
    }

    private function figure(string $value, string $day, bool $isEstimated): string
    {
        return json_encode(['asked' => [], 'figures' => [['part' => 'sales', 'key' => 'net_sales', 'value' => $value, 'basis' => 'before_tax', 'currency' => 'KWD', 'as_of' => $day, 'estimated' => $isEstimated]]], JSON_THROW_ON_ERROR);
    }

    private function rule(array $body, int $status = 200): void
    {
        $this->callAs($this->owner, 'PUT', $this->at('quality/rules'), ['rules' => $body, 'why' => 'So few pieces of work in a month', 'seen' => 0])->assertStatus($status);
    }

    /** @return array<string, mixed> */
    private function performance(string $asked): array
    {
        return $this->callAs($this->insider, 'GET', $this->at('performance/'.$this->analyst->id.'?'.$asked))->assertOk()->json('data');
    }

    /** @return array<string, array<string, mixed>> */
    private function measures(string $asked): array
    {
        return collect($this->performance($asked)['measures'])->keyBy('key')->all();
    }

    private function is(array $one, string $state, int $numerator, int $denominator, int $sample, int $ofAll): void
    {
        self::assertSame([$state, $numerator, $denominator, $sample, $ofAll], [$one['state']['code'], $one['numerator'], $one['denominator'], $one['sample'], $one['of_all']], $one['key']);
        self::assertContains($state, [Measured::VERIFIED, Measured::SAMPLED]);
    }
}
