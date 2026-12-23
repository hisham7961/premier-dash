<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\LossRelief;
use App\Domain\Legal\Tax\LossReliefInForce;
use App\Domain\Legal\Tax\LossSchedule;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RunsATaxLedger;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * The tax loss schedule — V4 R10.17.
 *
 * Every result here was proposed, approved and recorded through the register, and every relief was
 * drafted, cited, approved and published through the registries. The schedule is a function of those
 * two and of nothing else, so a fixture that wrote either by hand would be testing the arithmetic of
 * a state the product cannot be in.
 *
 * The reliefs are nobody's law. Their years and ceilings are chosen so that a mistake shows in a
 * figure: 60 per cent and not 75, four years and not five.
 */
final class LossScheduleTest extends TestCase
{
    use RefreshDatabase, RunsATaxLedger, SupersedesAnApprovedRule;

    private const PACK = 'FIX.losses';

    private const RULE = 'corporate_income.losses';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedATaxLedger();
    }

    // ------------------------------------------------------------------ balance, movement, balance

    #[Test]
    public function a_ceiling_leaves_part_of_a_loss_unused_and_it_is_carried_on(): void
    {
        $relief = $this->relief();
        $lost = $this->year(2023, '-100000');
        $this->year(2024, '80000');
        $this->year(2025, '20000');

        $schedule = $this->schedule();

        $this->assertRows([
            // carried in, arising, utilised, expired, carried out
            ['0.000', '100000.000', '0.000', '0.000', '100000.000'],
            ['100000.000', '0.000', '48000.000', '0.000', '52000.000'],
            ['52000.000', '0.000', '12000.000', '0.000', '40000.000'],
        ], $schedule);

        // Sixty per cent of each profit, and what of that profit is still there to be taxed.
        self::assertSame([null, '48000.000', '12000.000'], self::amounts($schedule, 'ceiling'));
        self::assertSame([null, '32000.000', '8000.000'], self::amounts($schedule, 'profit_after_losses'));

        self::assertSame($lost, $schedule['periods'][0]['result_id']);
        self::assertSame(
            [['arose_in' => ['from' => '2023-01-01', 'to' => '2023-12-31'], 'left' => '40000.000', 'last_day' => '2027-12-31']],
            self::carriedOutOf($schedule['periods'][2]),
        );
        self::assertSame([
            'carry_forward' => 'years',
            'carry_forward_years' => 4,
            'carry_back_years' => 0,
            'cap_percent' => '60',
            'rules' => [['rule_key' => self::RULE, 'rule_version_id' => (int) $relief->id]],
        ], $schedule['periods'][2]['relief']);

        $this->assertClosesAt('40000.000', '2025-12-31', $schedule);
        self::assertNull($schedule['stopped']);
    }

    /** What rests on figures somebody wrote down is an estimate, however exact the arithmetic. */
    #[Test]
    public function the_closing_balance_is_an_estimate_that_says_what_it_rests_on(): void
    {
        $this->relief();
        $this->year(2025, '-1000');

        $response = $this->asked()->assertOk();
        $closing = $response->json('data.closing_balance');

        self::assertSame(Metric::ESTIMATED, $closing['state']);
        self::assertSame('KWD', $closing['currency']);
        self::assertStringContainsString('31 December 2025', $closing['basis']);
        self::assertStringContainsString('31 ديسمبر 2025', $closing['basis_ar']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $closing['basis_ar']);
        self::assertStringContainsString('transitional provisions are not modelled', $response->json('data.methodology'));
        self::assertStringContainsString('الأحكام الانتقالية', $response->json('data.methodology_ar'));
        self::assertTrue($response->json('meta.is_estimate'));
        self::assertNotSame('legal.loss_schedule_is_not_a_return', $response->json('meta.schedule_note'));
    }

    /**
     * Results are kept to six places and printed at the currency's three. Worked at six and rounded
     * one figure at a time, a row would miss by a thousandth. So the walk starts from what the
     * register shows.
     */
    #[Test]
    public function every_row_adds_up_as_it_is_printed_and_opens_where_the_last_one_closed(): void
    {
        $this->relief(['cap' => '33.333', 'carry_forward_years' => 2]);
        $this->year(2021, '-100.0004');
        $this->year(2022, '10.0015');
        $this->year(2023, '-0.0005');
        $this->year(2024, '7.7777');

        $schedule = $this->schedule();
        $carried = '0.000';

        foreach ($schedule['periods'] as $row) {
            [$in, $arising, $utilised, $expired, $out] = self::across($row);

            self::assertSame($carried, $in, $row['period']['to']);
            self::assertSame($out, bcsub(bcsub(bcadd($in, $arising, 3), $utilised, 3), $expired, 3), $row['period']['to']);
            self::assertSame($out, array_reduce(
                self::carriedOutOf($row),
                static fn (string $sum, array $loss): string => bcadd($sum, $loss['left'], 3),
                '0.000',
            ), 'the losses listed are the balance');

            $carried = $out;
        }

        self::assertSame($carried, $schedule['closing_balance']['value']);
        self::assertSame('10.002', $schedule['periods'][1]['result']['amount']);
        self::assertSame('3.333', $schedule['periods'][1]['ceiling']['amount']);
    }

    /** Half of 100.005 is 50.0025. Rounded to the nearest, a loss would absorb more than half. */
    #[Test]
    public function a_ceiling_is_never_rounded_up(): void
    {
        $this->relief(['cap' => '50']);
        $this->year(2024, '-1000');
        $this->year(2025, '100.005');

        self::assertSame('50.002', $this->schedule()['periods'][1]['movement']['utilised']['amount']);
    }

    /** The oldest is the one about to expire. Spending the newer one first would lose it. */
    #[Test]
    public function the_oldest_loss_is_used_first(): void
    {
        $this->relief(['carry_forward_years' => 2, 'cap' => '100']);
        $this->year(2021, '-100');
        $this->year(2022, '-40');
        $this->year(2023, '30');
        $this->year(2024, '200');

        $schedule = $this->schedule();

        $this->assertRows([
            ['0.000', '100.000', '0.000', '0.000', '100.000'],
            ['100.000', '40.000', '0.000', '0.000', '140.000'],
            ['140.000', '0.000', '30.000', '70.000', '40.000'],
            ['40.000', '0.000', '40.000', '0.000', '0.000'],
        ], $schedule);
        self::assertSame([['arose_in' => ['from' => '2022-01-01', 'to' => '2022-12-31'], 'left' => '40.000', 'last_day' => '2024-12-31']],
            self::carriedOutOf($schedule['periods'][2]));
    }

    // ------------------------------------------------------------------ how long a loss lasts

    #[Test]
    public function what_is_left_of_a_loss_expires_when_the_rule_says_so(): void
    {
        $this->relief(['carry_forward_years' => 2, 'cap' => '100']);
        $this->year(2021, '-100000');
        $this->year(2022, '30000');
        $this->year(2023, '20000');
        $this->year(2024, '90000');

        $schedule = $this->schedule();

        $this->assertRows([
            ['0.000', '100000.000', '0.000', '0.000', '100000.000'],
            ['100000.000', '0.000', '30000.000', '0.000', '70000.000'],
            // Good for 2023, which is its last year, and for nothing after it.
            ['70000.000', '0.000', '20000.000', '50000.000', '0.000'],
            ['0.000', '0.000', '0.000', '0.000', '0.000'],
        ], $schedule);

        self::assertSame('90000.000', $schedule['periods'][3]['profit_after_losses']['amount']);
        $this->assertClosesAt('0.000', '2024-12-31', $schedule);
    }

    #[Test]
    public function a_law_that_carries_nothing_forward_leaves_a_loss_in_its_own_period(): void
    {
        $this->relief(['carry_forward' => 'none', 'carry_forward_years' => null, 'cap' => '100']);
        $this->year(2024, '-500');
        $this->year(2025, '800');

        $schedule = $this->schedule();

        $this->assertRows([
            ['0.000', '500.000', '0.000', '500.000', '0.000'],
            ['0.000', '0.000', '0.000', '0.000', '0.000'],
        ], $schedule);
        self::assertSame('none', $schedule['periods'][0]['relief']['carry_forward']);
        self::assertNull($schedule['periods'][0]['relief']['carry_forward_years']);
    }

    #[Test]
    public function a_law_with_no_limit_carries_a_loss_until_it_is_used(): void
    {
        $this->relief(['carry_forward' => 'indefinite', 'carry_forward_years' => null, 'cap' => '100']);
        $this->year(2004, '-500');
        // One row for the eighteen quiet years after it.
        $this->year(2005, '0', ['period_to' => '2022-12-31']);
        $this->year(2023, '120');

        $schedule = $this->schedule();

        $this->assertRows([
            ['0.000', '500.000', '0.000', '0.000', '500.000'],
            ['500.000', '0.000', '0.000', '0.000', '500.000'],
            ['500.000', '0.000', '120.000', '0.000', '380.000'],
        ], $schedule);
        self::assertNull($schedule['periods'][2]['carried'][0]['last_day'], 'no day is invented for it');
    }

    /**
     * A year that ends with February. Its last day is the 28th or the 29th, and one year on from
     * either is the end of the next February and not the same number.
     *
     * @return iterable<string, array{list<array{0: string, 1: string}>}>
     */
    public static function yearsThatEndWithFebruary(): iterable
    {
        yield 'from a 28th into a leap year' => [[['2022-03-01', '2023-02-28'], ['2023-03-01', '2024-02-29'], ['2024-03-01', '2025-02-28']]];
        yield 'from a 29th out of one' => [[['2023-03-01', '2024-02-29'], ['2024-03-01', '2025-02-28'], ['2025-03-01', '2026-02-28']]];
    }

    /** @param  list<array{0: string, 1: string}>  $years */
    #[Test]
    #[DataProvider('yearsThatEndWithFebruary')]
    public function a_loss_good_for_one_year_is_good_for_exactly_one_that_ends_in_february(array $years): void
    {
        $this->relief(['carry_forward_years' => 1, 'cap' => '100']);

        foreach (['-100', '30', '30'] as $i => $result) {
            $this->carried(self::RESULTS, $result, ['period_from' => $years[$i][0], 'period_to' => $years[$i][1]]);
        }

        $this->assertRows([
            ['0.000', '100.000', '0.000', '0.000', '100.000'],
            ['100.000', '0.000', '30.000', '70.000', '0.000'],
            ['0.000', '0.000', '0.000', '0.000', '0.000'],
        ], $this->schedule());
    }

    /** Where the business moved its year end, the last day falls inside a period and not on its edge. */
    #[Test]
    public function a_period_that_ends_after_the_last_day_of_a_loss_cannot_use_it(): void
    {
        $this->relief(['carry_forward_years' => 1, 'cap' => '100']);
        $this->year(2022, '-100');
        $this->year(2023, '10', ['period_to' => '2023-06-30']);
        $this->year(2023, '50', ['period_from' => '2023-07-01', 'period_to' => '2024-06-30']);

        $this->assertRows([
            ['0.000', '100.000', '0.000', '0.000', '100.000'],
            ['100.000', '0.000', '10.000', '0.000', '90.000'],
            ['90.000', '0.000', '0.000', '90.000', '0.000'],
        ], $this->schedule());
    }

    // ------------------------------------------------------------------ replay

    #[Test]
    public function an_earlier_year_asked_for_alone_is_the_first_part_of_the_longer_schedule(): void
    {
        $this->relief(['carry_forward_years' => 2]);
        $this->year(2021, '-100');
        $this->year(2022, '50');
        $this->year(2023, '-20');
        $this->year(2024, '90');

        $whole = $this->schedule();

        foreach ([1 => '2021-12-31', 2 => '2022-12-31', 3 => '2023-12-31'] as $periods => $upTo) {
            $earlier = $this->schedule(['up_to' => $upTo]);

            self::assertSame(array_slice($whole['periods'], 0, $periods), $earlier['periods'], $upTo);
            $this->assertClosesAt($whole['periods'][$periods - 1]['closing_balance']['amount'], $upTo, $earlier);
        }

        // A day inside a period is before that period ended, so the balance is the one before it
        // and says which day it is of.
        $midway = $this->schedule(['up_to' => '2023-06-30']);
        self::assertCount(2, $midway['periods']);
        self::assertSame('2023-06-30', $midway['up_to']);
        self::assertSame('2022-12-31', $midway['closing_as_at']);
    }

    /**
     * The acceptance this requirement states for itself, on a rule that was really replaced: a new
     * pack version, a successor naming what it supersedes, approved and published. The registry marks
     * the old version superseded, and the years it governed go on being answered by it.
     */
    #[Test]
    public function a_relief_replaced_later_still_governs_the_years_it_was_in_force_for(): void
    {
        $old = $this->relief(['carry_forward_years' => 4, 'cap' => '60']);
        $this->year(2021, '-1000');
        $this->year(2022, '500');
        $this->year(2023, '500');
        $this->year(2024, '500');

        $before = $this->schedule(['up_to' => '2023-12-31']);
        $this->assertClosesAt('400.000', '2023-12-31', $before);

        $new = $this->supersedeApprovedRule(
            $old,
            self::terms(['carry_forward_years' => 4, 'cap' => '20']),
            packVersionLabel: '2024.01',
            ruleVersionLabel: '2024.01.1',
            effectiveFrom: '2024-01-01',
        );
        self::assertSame(LegalRuleVersion::SUPERSEDED, $old->fresh()?->status);

        self::assertSame($before, $this->schedule(['up_to' => '2023-12-31']), 'the same question, the same answer');

        $whole = $this->schedule();
        self::assertSame(
            [(int) $old->id, (int) $old->id, (int) $old->id, (int) $new->id],
            array_map(static fn (array $row): int => $row['relief']['rules'][0]['rule_version_id'], $whole['periods']),
        );

        // The new ceiling decides the new year, for a loss that arose under the old one.
        self::assertSame(['400.000', '0.000', '100.000', '0.000', '300.000'], self::across($whole['periods'][3]));
    }

    #[Test]
    public function correcting_one_year_corrects_every_balance_after_it_and_only_once_approved(): void
    {
        $this->relief();
        $wrong = $this->year(2023, '-100');
        $this->year(2024, '50');
        $before = $this->schedule();

        $revision = $this->revise(self::RESULTS, $wrong, '-60');
        self::assertSame($before, $this->schedule(), 'a proposal is not a result');

        $this->carry(self::RESULTS, $revision);

        $this->assertRows([
            ['0.000', '60.000', '0.000', '0.000', '60.000'],
            ['60.000', '0.000', '30.000', '0.000', '30.000'],
        ], $this->schedule());
    }

    // ------------------------------------------------------------------ where it stops

    #[Test]
    public function a_year_nobody_recorded_stops_the_schedule_there(): void
    {
        $this->relief();
        $this->year(2021, '-100');
        $this->year(2023, '50');
        $this->year(2024, '50');
        // Proposed, and so not recorded.
        $this->propose(self::RESULTS, '40', ['period_from' => '2022-01-01', 'period_to' => '2022-12-31']);

        $schedule = $this->schedule();

        $this->assertRows([['0.000', '100.000', '0.000', '0.000', '100.000']], $schedule);
        $this->assertStoppedAt(['from' => '2022-01-01', 'to' => '2022-12-31'], Unavailable::TAXABLE_RESULT_NOT_RECORDED, 2, $schedule);
        self::assertStringContainsString('Nothing is recorded for the year 2022.', $schedule['closing_balance']['detail']);
        self::assertStringContainsString('سنة 2022', $schedule['closing_balance']['detail_ar']);

        // The years before it are in no doubt, and are answered.
        $this->assertClosesAt('100.000', '2021-12-31', $this->schedule(['up_to' => '2022-06-30']));
    }

    /** One missing day is a missing period. What happened on it is as unknown as a missing year. */
    #[Test]
    public function a_single_missing_day_stops_it_too(): void
    {
        $this->relief();
        $this->year(2023, '-100');
        $this->year(2024, '50', ['period_from' => '2024-01-02']);

        $this->assertStoppedAt(['from' => '2024-01-01', 'to' => '2024-01-01'], Unavailable::TAXABLE_RESULT_NOT_RECORDED, 1, $this->schedule());
    }

    #[Test]
    public function with_nothing_recorded_there_is_no_balance_and_not_a_balance_of_nought(): void
    {
        $this->relief();

        $schedule = $this->schedule();

        self::assertSame(Metric::UNAVAILABLE, $schedule['closing_balance']['state']);
        self::assertSame(Unavailable::TAXABLE_RESULT_NOT_RECORDED, $schedule['closing_balance']['reason']);
        self::assertNull($schedule['closing_balance']['value']);
        self::assertSame([], $schedule['periods']);
        self::assertNull($schedule['closing_as_at']);
        self::assertNull($schedule['begins']);
        self::assertNull($schedule['stopped']);

        $this->year(2025, '-1');
        self::assertStringContainsString('31 December 2024', $this->schedule(['up_to' => '2024-12-31'])['closing_balance']['detail']);
    }

    #[Test]
    public function a_loss_with_no_approved_relief_stops_the_schedule_and_is_not_carried_for_ever(): void
    {
        $this->year(2023, '10');
        $this->year(2024, '-100');
        $this->year(2025, '50');

        $schedule = $this->schedule();

        // A profit with nothing carried into it is nought whatever a rule says, so it needs none.
        $this->assertRows([['0.000', '0.000', '0.000', '0.000', '0.000']], $schedule);
        self::assertNull($schedule['periods'][0]['relief']);
        $this->assertStoppedAt(['from' => '2024-01-01', 'to' => '2024-12-31'], Unavailable::NO_LOSS_RELIEF_RULE_IN_FORCE, 2, $schedule);
    }

    #[Test]
    public function a_business_that_never_made_a_loss_carries_nought_and_needs_no_rule_to_say_so(): void
    {
        $this->year(2023, '10');
        $this->year(2024, '0');
        // Four ten-thousandths of a dinar, which the register shows as nought.
        $this->year(2025, '-0.0004');

        $this->assertClosesAt('0.000', '2025-12-31', $this->schedule());
    }

    #[Test]
    public function a_result_in_another_currency_stops_it_and_nothing_is_converted(): void
    {
        $this->relief();
        $this->year(2023, '-100');
        $this->year(2024, '50', ['currency_code' => 'AED']);

        $schedule = $this->schedule();

        self::assertSame('KWD', $schedule['currency']);
        $this->assertRows([['0.000', '100.000', '0.000', '0.000', '100.000']], $schedule);
        $this->assertStoppedAt(['from' => '2024-01-01', 'to' => '2024-12-31'], Unavailable::MISSING_EXCHANGE_RATE, 1, $schedule);
    }

    // ------------------------------------------------------------------ which relief

    /**
     * Asked of the reader itself, because the register accepts results for one tax only today. The
     * day a second tax bears losses, the first one's relief must not be lent to it.
     */
    #[Test]
    public function a_relief_answers_for_the_tax_it_names_and_no_other(): void
    {
        $this->relief();
        $this->asReader();
        $reader = app(LossReliefInForce::class);

        $other = $reader->for($this->entity, (int) $this->jurisdiction->id, TaxType::WITHHOLDING, '2025-12-31');

        self::assertInstanceOf(Metric::class, $other);
        self::assertSame(Unavailable::NO_LOSS_RELIEF_RULE_IN_FORCE, $other->reason);
        self::assertInstanceOf(
            LossRelief::class,
            $reader->for($this->entity, (int) $this->jurisdiction->id, TaxType::CORPORATE_INCOME, '2025-12-31'),
        );
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function oneTermApart(): iterable
    {
        yield 'the ceiling' => [['cap' => '61']];
        yield 'the years' => [['carry_forward_years' => 5]];
        yield 'the term' => [['carry_forward' => 'indefinite', 'carry_forward_years' => null]];
        yield 'the reach back' => [['carry_back_years' => 1]];
    }

    /** @param  array<string, mixed>  $with */
    #[Test]
    #[DataProvider('oneTermApart')]
    public function two_reliefs_that_disagree_settle_nothing_and_neither_is_chosen(array $with): void
    {
        $one = $this->relief(publish: false);
        $two = $this->relief($with, key: 'corporate_income.losses_again');
        $this->year(2025, '-100');

        $schedule = $this->schedule();

        self::assertSame([], $schedule['periods']);
        $this->assertStoppedAt(['from' => '2025-01-01', 'to' => '2025-12-31'], Unavailable::LOSS_RELIEF_NOT_SETTLED, 1, $schedule);
        self::assertSame([(int) $one->id, (int) $two->id], $schedule['closing_balance']['meta']['rule_version_ids']);
    }

    #[Test]
    public function two_reliefs_that_say_the_same_thing_are_both_cited(): void
    {
        $one = $this->relief(publish: false);
        $two = $this->relief(['cap' => '60.000', 'carry_back_years' => 0], key: 'corporate_income.losses_again');
        $this->year(2025, '-100');

        $schedule = $this->schedule();

        $this->assertClosesAt('100.000', '2025-12-31', $schedule);
        self::assertSame([
            ['rule_key' => self::RULE, 'rule_version_id' => (int) $one->id],
            ['rule_key' => 'corporate_income.losses_again', 'rule_version_id' => (int) $two->id],
        ], $schedule['periods'][0]['relief']['rules']);
    }

    /** By what was on record on the period's last day, so a fact recorded later does not reach back. */
    #[Test]
    public function a_relief_that_turns_on_an_unrecorded_fact_settles_nothing_until_it_is_recorded(): void
    {
        $rule = $this->relief(
            expression: ['compare' => ['input' => 'staff', 'op' => '<', 'value' => 50]],
            inputs: ['staff' => ['type' => 'integer', 'source' => 'fact', 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        );
        $this->year(2024, '-100');

        $schedule = $this->schedule();
        $this->assertStoppedAt(['from' => '2024-01-01', 'to' => '2024-12-31'], Unavailable::LOSS_RELIEF_NOT_SETTLED, 1, $schedule);
        self::assertStringContainsString('turns on what nobody has recorded: Employees.', $schedule['closing_balance']['detail']);
        self::assertSame([(int) $rule->id], $schedule['closing_balance']['meta']['rule_version_ids']);

        $this->employees(12, from: '2025-01-01');
        self::assertSame(Unavailable::LOSS_RELIEF_NOT_SETTLED, $this->schedule()['closing_balance']['reason']);

        $this->employees(12, from: '2020-01-01', to: '2024-12-31');
        $this->assertClosesAt('100.000', '2024-12-31', $this->schedule());
    }

    /** A rule that does not cover this business is not a relief it has. The answer says one exists. */
    #[Test]
    public function a_relief_that_does_not_cover_the_entity_is_not_applied_to_it(): void
    {
        $this->relief(
            expression: ['compare' => ['input' => 'staff', 'op' => '<', 'value' => 50]],
            inputs: ['staff' => ['type' => 'integer', 'source' => 'fact', 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        );
        $this->employees(120, from: '2020-01-01');
        $this->year(2024, '-100');

        $schedule = $this->schedule();

        $this->assertStoppedAt(['from' => '2024-01-01', 'to' => '2024-12-31'], Unavailable::NO_LOSS_RELIEF_RULE_IN_FORCE, 1, $schedule);
        self::assertStringContainsString('not covering this entity: '.$this->ruleNamed(self::RULE), $schedule['closing_balance']['detail']);
    }

    /** Two versions of one rule with one start and no link. The registry cannot make it; a repair could. */
    #[Test]
    public function a_relief_whose_own_history_is_unclear_settles_nothing(): void
    {
        $one = $this->relief();
        $two = $this->supersedeApprovedRule($one, self::terms(['cap' => '20']), effectiveFrom: '2000-01-01');
        LegalRuleVersion::query()->whereKey($one->id)->update(['superseded_by_id' => null]);
        $this->year(2025, '-100');

        $schedule = $this->schedule();

        $this->assertStoppedAt(['from' => '2025-01-01', 'to' => '2025-12-31'], Unavailable::LOSS_RELIEF_NOT_SETTLED, 1, $schedule);
        self::assertSame([(int) $one->id, (int) $two->id], $schedule['closing_balance']['meta']['rule_version_ids']);

        // And it is no doubt about a tax the rule does not name.
        $this->asReader();
        self::assertSame(Unavailable::NO_LOSS_RELIEF_RULE_IN_FORCE, app(LossReliefInForce::class)
            ->for($this->entity, (int) $this->jurisdiction->id, TaxType::WITHHOLDING, '2025-12-31')->reason);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function storedRulesNobodyCanRead(): iterable
    {
        yield 'a condition that reads an input nobody declared' => [['expression' => ['compare' => ['input' => 'gone', 'op' => '=', 'value' => 1]]]];
        yield 'terms with the ceiling gone' => [['outcome' => ['tax' => 'corporate_income', 'carry_forward' => 'indefinite', 'unit' => 'percent']]];
    }

    /**
     * A row corrupted past the registry and the freeze. It is an unsettled relief and not a missing
     * one: read as missing it would drop out, and whatever other rule was in force would look agreed.
     *
     * @param  array<string, mixed>  $columns
     */
    #[Test]
    #[DataProvider('storedRulesNobodyCanRead')]
    public function a_stored_relief_that_cannot_be_read_settles_nothing(array $columns): void
    {
        $sound = $this->relief(publish: false);
        $broken = $this->relief(key: 'corporate_income.losses_again');
        $this->year(2025, '-100');

        DB::unprepared('alter table legal_rule_versions disable trigger legal_rule_versions_active_is_frozen');
        DB::table('legal_rule_versions')->where('id', $broken->id)->update(array_map(json_encode(...), $columns));
        DB::unprepared('alter table legal_rule_versions enable trigger legal_rule_versions_active_is_frozen');

        $schedule = $this->schedule();

        self::assertSame(Unavailable::LOSS_RELIEF_NOT_SETTLED, $schedule['closing_balance']['reason']);
        self::assertStringContainsString($this->ruleNamed('corporate_income.losses_again').' could not be read', $schedule['closing_balance']['detail']);
        self::assertSame([(int) $broken->id], $schedule['closing_balance']['meta']['rule_version_ids']);
        self::assertNotSame((int) $sound->id, (int) $broken->id);
    }

    // ------------------------------------------------------------------ carrying back

    #[Test]
    public function a_carry_back_is_named_with_the_profit_left_to_reach_and_never_applied(): void
    {
        $this->relief(['carry_back_years' => 2, 'cap' => '50']);
        $this->year(2020, '-30');
        $this->year(2021, '100');
        $this->year(2022, '40');
        $this->year(2023, '10');
        $this->year(2024, '-60');

        $schedule = $this->schedule();
        $loss = $schedule['periods'][4];

        // 2021 is three years back and out of reach. 2022 and 2023 are in it, and nothing of the
        // 2020 loss was left by then, so all of both profits is there.
        self::assertSame([
            ['period' => ['from' => '2022-01-01', 'to' => '2022-12-31'], 'profit_left' => '40.000'],
            ['period' => ['from' => '2023-01-01', 'to' => '2023-12-31'], 'profit_left' => '10.000'],
        ], self::within($loss));
        self::assertFalse($loss['carry_back']['applied']);
        self::assertSame('60.000', $loss['carry_back']['loss']['amount']);
        self::assertSame(2, $loss['carry_back']['years']);
        self::assertStringContainsString('both results have to be amended', $loss['carry_back']['note']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $loss['carry_back']['note_ar']);

        // Named, and the whole loss is still in the balance.
        self::assertSame(['0.000', '60.000', '0.000', '0.000', '60.000'], self::across($loss));
        self::assertNull($schedule['periods'][1]['carry_back'], 'a profit has nothing to carry back');
        $this->assertClosesAt('60.000', '2024-12-31', $schedule);
    }

    /** A second loss set against a profit the first one already took relieves nothing. */
    #[Test]
    public function the_profit_a_loss_could_reach_is_what_other_losses_left_of_it(): void
    {
        $this->relief(['carry_back_years' => 2, 'cap' => '100']);
        $this->year(2021, '-130');
        $this->year(2022, '100');
        $this->year(2023, '50');
        $this->year(2024, '-60');

        $schedule = $this->schedule();

        // 100 of the first loss went against 2022 and its last 30 against 2023. Both years are in
        // reach, and only one of them has anything left in it.
        self::assertSame(['0.000', '20.000'], array_slice(self::amounts($schedule, 'profit_after_losses'), 1, 2));
        self::assertSame(
            [['period' => ['from' => '2023-01-01', 'to' => '2023-12-31'], 'profit_left' => '20.000']],
            self::within($schedule['periods'][3]),
        );
        self::assertSame([], self::within($schedule['periods'][0]), 'nothing before the first period is recorded');
    }

    #[Test]
    public function a_law_that_allows_no_carry_back_has_none_named(): void
    {
        $this->relief(['carry_back_years' => 0]);
        $this->year(2024, '100');
        $this->year(2025, '-60');

        self::assertNull($this->schedule()['periods'][1]['carry_back']);
    }

    // ------------------------------------------------------------------ what the first balance leaves out

    #[Test]
    public function the_first_opening_balance_says_what_it_does_not_know(): void
    {
        $this->relief();
        $this->year(2024, '-100');

        // Nobody said when the business was formed.
        $begins = $this->schedule()['begins'];
        self::assertSame(['2024-01-01', null, null], [$begins['on'], $begins['formation_date'], $begins['is_complete']]);

        // Older than its first recorded year. The balance itself has to say so, because the balance
        // is what gets copied out.
        $this->entity->forceFill(['formation_date' => '2019-05-01'])->save();
        $schedule = $this->schedule();
        self::assertFalse($schedule['begins']['is_complete']);
        self::assertStringContainsString('formed on 1 May 2019', $schedule['closing_balance']['basis']);
        self::assertStringContainsString('1 مايو 2019', $schedule['closing_balance']['basis_ar']);

        // Formed inside it, so there was no earlier year to lose anything in.
        $this->entity->forceFill(['formation_date' => '2024-03-01'])->save();
        $schedule = $this->schedule();
        self::assertTrue($schedule['begins']['is_complete']);
        self::assertStringNotContainsString('not in these balances', $schedule['closing_balance']['basis']);
    }

    // ------------------------------------------------------------------ whose, where and who

    #[Test]
    public function each_jurisdiction_has_a_schedule_of_its_own(): void
    {
        $this->relief();
        $elsewhere = Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->year(2025, '-100');
        $this->year(2025, '-7', ['jurisdiction_id' => (int) $elsewhere->id]);

        $this->assertClosesAt('100.000', '2025-12-31', $this->schedule());

        // The other one's results are found, and it has no relief of its own to carry them by.
        $other = $this->schedule(['jurisdiction_id' => (int) $elsewhere->id]);
        self::assertSame((int) $elsewhere->id, $other['jurisdiction_id']);
        $this->assertStoppedAt(['from' => '2025-01-01', 'to' => '2025-12-31'], Unavailable::NO_LOSS_RELIEF_RULE_IN_FORCE, 1, $other);
    }

    /** A country writes the relief, and a business in one of its cities carries its losses by it. */
    #[Test]
    public function a_countrys_relief_reaches_a_part_of_it(): void
    {
        $relief = $this->relief();
        $city = Jurisdiction::query()->create([
            'code' => $this->jurisdiction->code.'-FIX',
            'level' => 'emirate',
            'country_code' => $this->jurisdiction->country_code,
            'parent_id' => $this->jurisdiction->id,
            'name' => 'Fixture City',
            'name_ar' => 'مدينة تجريبية',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->year(2024, '-100', ['jurisdiction_id' => (int) $city->id]);
        $this->year(2025, '50', ['jurisdiction_id' => (int) $city->id]);

        $schedule = $this->schedule(['jurisdiction_id' => (int) $city->id]);

        $this->assertClosesAt('70.000', '2025-12-31', $schedule);
        self::assertSame([(int) $relief->id], array_column($schedule['periods'][1]['relief']['rules'], 'rule_version_id'));
    }

    #[Test]
    public function each_business_has_a_schedule_of_its_own(): void
    {
        $this->relief();
        $this->year(2024, '-100');
        [$mine, $company] = [$this->entity, $this->company];

        // A second business with its own people, who reach theirs and not this one.
        $this->company = Company::query()->whereKeyNot($company->id)->firstOrFail();
        $this->entity = $theirs = $this->anEntityOwning($this->company, 'Neighbour Fixture LLC');
        $this->staff = [];
        $this->year(2025, '-7');
        $this->assertClosesAt('7.000', '2025-12-31', $this->schedule());

        $this->entity = $mine;
        $this->asked()->assertNotFound();

        // And somebody who runs both and has asked to see both. Any other request is scoped to one
        // of them, so this is the only one that could be shown the two run together.
        $this->staff['reader'] = $this->userWithEverything([(int) $company->id, (int) $this->company->id]);
        $this->assertClosesAt('100.000', '2024-12-31', $this->schedule(['entities' => 'all']));

        $this->entity = $theirs;
        $this->assertClosesAt('7.000', '2025-12-31', $this->schedule(['entities' => 'all']));
    }

    #[Test]
    public function it_costs_the_grant_its_figures_cost_on_the_register(): void
    {
        $this->actingAs($this->staff('reader without the exposure grant'))->getJson($this->url())->assertForbidden();
        $this->asked()->assertOk();
    }

    #[Test]
    public function it_is_asked_about_one_tax_that_bears_losses_in_one_jurisdiction(): void
    {
        $this->asked(['tax_type' => null])->assertJsonValidationErrorFor('tax_type');
        $this->asked(['tax_type' => TaxType::VAT])->assertJsonValidationErrorFor('tax_type');
        $this->asked(['jurisdiction_id' => 999999])->assertJsonValidationErrorFor('jurisdiction_id');
        $this->asked(['up_to' => '31/12/2025'])->assertJsonValidationErrorFor('up_to');

        $this->entity->forceFill(['jurisdiction_id' => null])->save();
        $this->asked()->assertJsonValidationErrorFor('jurisdiction_id');
        $this->asked(['jurisdiction_id' => (int) $this->jurisdiction->id])->assertOk();
    }

    /** §10: "not stored as a running total nobody can re-derive". */
    #[Test]
    public function working_it_out_writes_nothing(): void
    {
        $this->relief();
        $this->year(2024, '-100');
        $this->year(2025, '50');
        $this->asReader();

        $statements = [];
        DB::listen(static function (QueryExecuted $query) use (&$statements): void {
            $statements[] = strtolower(ltrim($query->sql));
        });

        $schedule = app(LossSchedule::class)->for($this->entity, (int) $this->jurisdiction->id, TaxType::CORPORATE_INCOME);

        self::assertSame('70.000', $schedule['closing_balance']->money()?->toResponseString());
        self::assertNotSame([], $statements);
        self::assertSame([], array_values(array_filter(
            $statements,
            static fn (string $sql): bool => ! str_starts_with($sql, 'select'),
        )));
    }

    // ------------------------------------------------------------------ the fixtures

    /** @param  array<string, mixed>  $with */
    private static function terms(array $with = []): array
    {
        return [
            'tax' => TaxType::CORPORATE_INCOME,
            'carry_forward' => 'years',
            'carry_forward_years' => 4,
            'cap' => '60',
            'unit' => 'percent',
            ...$with,
        ];
    }

    /**
     * An approved relief, in force since before any period here.
     *
     * The pack is made first so that it is. The shared fixture's own begins in 2026, and every year
     * these tests are about would be a year with no law.
     *
     * @param  array<string, mixed>  $with
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     */
    private function relief(
        array $with = [],
        string $key = self::RULE,
        array $expression = ['always' => true],
        array $inputs = [],
        bool $publish = true,
    ): LegalRuleVersion {
        if (CountryPack::query()->where('code', self::PACK)->doesntExist()) {
            $packs = app(CountryPackRegistry::class);

            [$pack, $problems] = $packs->createPack([
                'jurisdiction_id' => $this->jurisdiction->id,
                'topic' => 'corporate_tax',
                'code' => self::PACK,
                'title' => 'Fixture pack of losses',
                'title_ar' => 'حزمة خسائر اختبارية',
            ], $this->ruleCurator());
            $this->assertNoProblems($problems, 'createPack');

            /** @var CountryPack $pack */
            [, $problems] = $packs->recordVersion($pack, [
                'version_label' => '2026.01',
                'effective_from' => '2000-01-01',
            ], $this->ruleCurator());
            $this->assertNoProblems($problems, 'recordVersion');
        }

        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::LOSS_RELIEF,
            self::terms($with),
            key: $key,
            packCode: self::PACK,
            topic: 'corporate_tax',
            effectiveFrom: '2000-01-01',
            expression: $expression,
            inputs: $inputs,
            publish: $publish,
        );
    }

    /**
     * The taxable result of a calendar year, recorded and approved.
     *
     * @param  array<string, mixed>  $with
     */
    private function year(int $year, string $result, array $with = []): int
    {
        return $this->carried(self::RESULTS, $result, [
            'period_from' => $year.'-01-01',
            'period_to' => $year.'-12-31',
            ...$with,
        ]);
    }

    private function employees(int $count, string $from, ?string $to = null): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id,
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            'value' => ['count' => $count],
            'provenance' => LegalFactKey::OBSERVED,
            'effective_from' => $from,
            'effective_to' => $to,
        ]);
    }

    /** A reader's own scope, for the tests that ask an engine and not a route. */
    private function asReader(): void
    {
        app(CompanyContext::class)->resolve($this->staff('reader'));
        app(LegalEntityContext::class)->resolve($this->staff('reader'));
    }

    // ------------------------------------------------------------------ the question and its answer

    /** @param  array<string, mixed>  $asked */
    private function url(array $asked = []): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/tax-loss-schedule?'
            .http_build_query(['tax_type' => TaxType::CORPORATE_INCOME, ...$asked]);
    }

    /** @param  array<string, mixed>  $asked */
    private function asked(array $asked = []): TestResponse
    {
        return $this->actingAs($this->staff('reader'))->getJson($this->url($asked));
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array<string, mixed>
     */
    private function schedule(array $asked = []): array
    {
        return $this->asked($asked)->assertOk()->json('data');
    }

    /**
     * One row, read across: carried in, arising, utilised, expired, carried out.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private static function across(array $row): array
    {
        return array_column([
            $row['opening_balance'],
            $row['movement']['arising'],
            $row['movement']['utilised'],
            $row['movement']['expired'],
            $row['closing_balance'],
        ], 'amount');
    }

    /**
     * One figure of every row, null where a row has none.
     *
     * @param  array<string, mixed>  $schedule
     * @return list<?string>
     */
    private static function amounts(array $schedule, string $figure): array
    {
        return array_map(static fn (array $row): ?string => $row[$figure]['amount'] ?? null, $schedule['periods']);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private static function carriedOutOf(array $row): array
    {
        return array_map(static fn (array $loss): array => [...$loss, 'left' => $loss['left']['amount']], $row['carried']);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private static function within(array $row): array
    {
        return array_map(
            static fn (array $reached): array => [...$reached, 'profit_left' => $reached['profit_left']['amount']],
            $row['carry_back']['could_reach'],
        );
    }

    /**
     * @param  list<list<string>>  $expected
     * @param  array<string, mixed>  $schedule
     */
    private function assertRows(array $expected, array $schedule): void
    {
        self::assertSame($expected, array_map(self::across(...), $schedule['periods']));
    }

    /** @param  array<string, mixed>  $schedule */
    private function assertClosesAt(string $balance, string $day, array $schedule): void
    {
        self::assertSame(
            [Metric::ESTIMATED, $balance, $day],
            [$schedule['closing_balance']['state'], $schedule['closing_balance']['value'], $schedule['closing_as_at']],
        );
    }

    /**
     * Where it stopped and why, with no closing figure and no day for one.
     *
     * @param  array{from: string, to: string}  $period
     * @param  array<string, mixed>  $schedule
     */
    private function assertStoppedAt(array $period, string $reason, int $without, array $schedule): void
    {
        self::assertSame(
            ['period' => $period, 'reason' => $reason, 'periods_without_a_balance' => $without],
            $schedule['stopped'],
        );
        self::assertSame(
            [Metric::UNAVAILABLE, $reason, null, null],
            [
                $schedule['closing_balance']['state'],
                $schedule['closing_balance']['reason'],
                $schedule['closing_balance']['value'],
                $schedule['closing_as_at'],
            ],
        );
    }
}
