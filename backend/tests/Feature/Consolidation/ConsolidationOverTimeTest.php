<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Models\Company;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunPart;
use App\Models\ConsolidationStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * Companies whose place in a group changed: another share or another method within the period, and a
 * company that joined.
 *
 * Without any change the quarter comes to assets of 6003.1: 5180 in the bank of the first and the 320
 * it paid for shares, 396.5 for the 1300 dollars of the second at 0.305, and 106.6 for half of the 2600
 * riyals of the third at 0.082. The second sold 400 dollars in January (124.6) and paid 100 of rent on
 * 10 February (32), so it earned 92.6. The third sold 600 riyals on 5 March, which is 49.2.
 */
final class ConsolidationOverTimeTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- another share

    /** All of the 92.6 was earned while others had 40 of every hundred, whatever they have at the end. */
    #[Test]
    public function what_was_earned_is_shared_by_what_was_held_on_the_day_it_was_earned(): void
    {
        $this->approveTheBasis([], $this->held($this->dollars, ['ownership' => '60']));
        $this->restated('2026-02-15', $this->held($this->dollars, ['ownership' => '80']));
        $run = $this->report();

        $this->assertTotals(['assets' => '6003.1', 'income' => '849.2', 'result' => '617.2', 'net_worth' => '6003.1'], $run);
        self::assertSame(['37.04', '580.16'], $this->shared($run, 'result'));
        self::assertSame(['79.3', '5923.8'], $this->shared($run, 'net_worth'), 'a fifth of 396.5, which is what they have at the end');
        self::assertContains('The share the group holds of Beta Second Company went from 60% to 80% on 15 February 2026. What it earned is shared by what was held on each day.', $this->noted($run));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);

        // 50 dollars sold after the change in the month it fell in: 16 at the average of February, of which a fifth is theirs.
        $this->booked($this->dollarBooks, '2026-02-20', ['asset_cash', 'Bank'], ['income', 'Sales'], '50');
        self::assertSame('40.24', $this->shared($this->report(), 'result')[0]);

        // Two changes were approved: the share went up two weeks earlier than was thought.
        $this->restated('2026-02-01', $this->held($this->dollars, ['ownership' => '80']));
        self::assertSame('46.64', $this->shared($this->report(), 'result')[0], '49.84 of January, and a fifth of what February lost');

        // Bought out in the end. They have nothing any more, and what they had of the result stays theirs.
        $this->restated('2026-03-01', $this->held($this->dollars, ['ownership' => '100']));
        $run = $this->report();
        self::assertSame(['46.64', '0'], [$this->shared($run, 'result')[0], $this->shared($run, 'net_worth')[0]]);
        self::assertTrue($run->is_reconciled);
    }

    /** With the books of the company in the currency of the group nothing is translated, and the days count all the same. */
    #[Test]
    public function a_company_in_the_currency_of_the_group_is_cut_at_the_same_days(): void
    {
        foreach (['2025-12-01', '2026-01-01', '2026-02-01', '2026-03-01'] as $day) {
            $this->headBooks->rate('USD', $day, '3.25');
        }

        $without = [$this->riyals->id => ['control' => ConsolidationMember::NONE, 'method' => ConsolidationMember::EXCLUDED, 'ownership' => '0', 'basis' => 'A fixture reason.']];
        $this->approveTheBasis(['currency_code' => 'USD'], $without + $this->held($this->dollars, ['ownership' => '60']));
        $this->restated('2026-02-01', $without + $this->held($this->dollars, ['ownership' => '80']));
        $run = $this->report();

        // 5500 dinars at 3.25 and 1300 dollars. The first earned 500 dinars, the second 400 dollars in January and lost 100 in February.
        $this->assertTotals(['assets' => '19175', 'result' => '1925'], $run);
        self::assertSame(['140', '1785'], $this->shared($run, 'result'));
        self::assertSame('260', $this->shared($run, 'net_worth')[0]);
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);
    }

    /**
     * Half of the third until 9 March and three quarters from then on, with 100 riyals of rent on the
     * twentieth: half of 49.2 less three quarters of 8.2. Of the 49.2 another quarter came with the shares
     * that were bought, and is no result.
     */
    #[Test]
    public function a_company_taken_by_the_share_owned_is_taken_by_the_share_of_each_day(): void
    {
        $this->booked($this->riyalBooks, '2026-03-20', ['expense', 'Rent'], ['asset_cash', 'Bank'], '100');
        $this->approveTheBasis([], $this->held($this->riyals, ['ownership' => '50']));
        $this->restated('2026-03-10', $this->held($this->riyals, ['ownership' => '75']));
        $run = $this->report();

        $this->assertTotals(['assets' => '6050.25', 'equity' => '5439.2', 'income' => '849.2', 'expenses' => '238.15', 'result' => '611.05', 'net_worth' => '6050.25'], $run);
        self::assertSame(['12.3'], $this->plainParts($run, 'own:change_of_share'));
        self::assertSame(['5000', '120', '300'], array_map($this->plain(...), $this->partsOf($run, 'equity')));
        self::assertSame(['3', '3.9'], $this->plainParts($run, 'own:translation'));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);

        // Each of the two is of the days it was earned on, by the share of those days.
        $of = fn (string $type): ConsolidationRunPart => $this->lineOf($run, 'account:'.$this->groupAccount($type))->madeOf->firstWhere('company_id', $this->riyals->id);
        self::assertSame(['50', '2026-01-01', '2026-03-09'], $this->daysAndShare($of('income')));
        self::assertSame(['75', '2026-03-10', '2026-03-31'], $this->daysAndShare($of('expense')));
    }

    /** 40 of every hundred in January and 50 from February: 49.84 less 16. */
    #[Test]
    public function a_company_taken_in_as_one_line_follows_the_share_as_well(): void
    {
        $influenced = ['control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EQUITY];
        $this->approveTheBasis([], $this->held($this->dollars, $influenced + ['ownership' => '40']));
        $this->restated('2026-02-01', $this->held($this->dollars, $influenced + ['ownership' => '50']));
        $run = $this->report();

        $line = fn (string $key): string => $this->plain($this->lineOf($run, 'own:'.$key)->amount);
        self::assertSame(['198.25', '150', '33.84', '12.46'], [$line('share_of_net_worth'), $line('share_of_equity'), $line('share_of_result'), $line('change_of_share')]);
        $this->assertTotals(['assets' => '5804.85', 'equity' => '5246.41', 'result' => '558.44', 'net_worth' => '5804.85'], $run);
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);
    }

    // -------------------------------------------------------------- another method, or nobody said

    /**
     * Influenced until February and controlled from March. The report of the quarter takes all of it as on
     * the last day and says so. Each of the two stretches has a report of its own that is complete.
     */
    #[Test]
    public function a_company_that_was_taken_in_otherwise_before_makes_the_report_incomplete(): void
    {
        $said = 'How Beta Second Company is taken in changed on 1 March 2026. This report does not show the days before as they were approved then. Ask for them in a report that ends before 1 March 2026.';
        $this->approveTheBasis([], $this->held($this->dollars, ['ownership' => '40', 'control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EQUITY]));
        $this->restated('2026-03-01', $this->held($this->dollars, ['ownership' => '80']));

        $run = $this->report();
        self::assertSame([$said], $this->said($run, $this->dollars));
        self::assertFalse($run->is_complete);
        self::assertTrue($this->report(to: '2026-02-28')->is_complete);
        self::assertTrue($this->report(from: '2026-03-01')->is_complete);
        // 40 of every hundred of what was earned until then, as it was approved for those days.
        self::assertSame('37.04', $this->plain($this->lineOf($this->report(to: '2026-02-28'), 'own:share_of_result')->amount));

        // Said to have joined on the first of March: what it brought in before is still not in the report.
        $this->restated('2026-03-01', $this->held($this->dollars, ['ownership' => '80', 'joined_on' => '2026-03-01']));
        $run = $this->report();
        $this->assertTotals(['income' => '724.6', 'result' => '524.6'], $run);
        self::assertSame([$said], $this->said($run, $this->dollars));

        // Left out from the first of March on, with nothing said about the two months before.
        $this->restated('2026-03-01', $this->held($this->dollars, ['ownership' => '40', 'control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EXCLUDED, 'basis' => 'A fixture reason.']));
        $run = $this->report();
        self::assertSame([$said], $this->said($run, $this->dollars));
        self::assertFalse($run->is_complete);

        // Sold on that day. The report has said so ever since, and says it once.
        $this->restated('2026-03-01', $this->held($this->dollars, ['ownership' => '40', 'control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EQUITY, 'left_on' => '2026-03-01']));
        self::assertSame(['result_until_it_left'], $this->lacking($this->report(), $this->dollars));
    }

    /** Left out until February, and taken in from March by a version that does not say when it joined. */
    #[Test]
    public function a_company_that_was_left_out_before_has_to_say_when_it_joined(): void
    {
        $this->approveTheBasis([], $this->held($this->dollars, ['ownership' => '0', 'control' => ConsolidationMember::NONE, 'method' => ConsolidationMember::EXCLUDED, 'basis' => 'A fixture reason.']));
        $this->restated('2026-02-01', $this->held($this->dollars, ['ownership' => '80']));
        $run = $this->report();
        $this->assertTotals(['income' => '849.2'], $run);
        self::assertSame(['taken_in_otherwise_before'], $this->lacking($run, $this->dollars));

        $this->restated('2026-02-01', $this->held($this->dollars, ['ownership' => '80', 'joined_on' => '2026-02-01']));
        $run = $this->report();
        $this->assertTotals(['income' => '724.6'], $run);
        self::assertTrue($run->is_complete);
    }

    #[Test]
    public function days_before_the_first_approved_structure_are_named(): void
    {
        $this->approved(ConsolidationStructure::class, ['effective_from' => '2026-02-01'] + $this->structure($this->held($this->dollars)));
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $this->approveAccounts();
        $run = $this->report();

        self::assertSame(['Nobody has approved how Beta Second Company was held before 1 February 2026. This report uses the share of that day for the days before. Approve a structure that takes effect earlier.'], $this->said($run, $this->dollars));
        self::assertSame([], $this->said($run, $this->head), 'the company at the head is always owned in full');
        self::assertFalse($run->is_complete);
        self::assertTrue($this->report(from: '2026-02-01')->is_complete);
    }

    // -------------------------------------------------------------- a company that joined

    /**
     * It joined on 1 February with 1400 dollars: 1000 of capital and the 400 it had sold. The group bought
     * them at the rate of that day, 0.320, which is 320 and 128. Of the 396.5 it has at the end, 32 were
     * spent on rent since, so currencies took 19.5.
     */
    #[Test]
    public function what_a_company_had_when_it_joined_is_taken_at_the_rate_of_that_day(): void
    {
        $this->approveTheBasis([], $this->held($this->dollars, ['ownership' => '80', 'joined_on' => '2026-02-01']));
        $run = $this->report();

        $this->assertTotals(['assets' => '6003.1', 'equity' => '5510.5', 'income' => '724.6', 'expenses' => '232', 'result' => '492.6', 'net_worth' => '6003.1'], $run);
        $this->assertAmounts(['5000', '80', '320'], $this->partsOf($run, 'equity'));
        self::assertSame(['128'], $this->plainParts($run, 'own:earlier_results'));
        self::assertSame(['2', '-19.5'], $this->plainParts($run, 'own:translation'));
        self::assertSame(['-6.4', '79.3'], [$this->shared($run, 'result')[0], $this->shared($run, 'net_worth')[0]]);
        self::assertContains('What Beta Second Company had when it joined the group on 1 February 2026 is taken at the rate of that day.', $this->noted($run));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);

        // In a later period too: 128 it was bought with, less the 32 it lost since.
        $run = $this->report(from: '2026-03-01');
        $this->assertAmounts(['5000', '80', '320'], $this->partsOf($run, 'equity'));
        self::assertSame(['-32', '128'], $this->earlierOf($run, $this->dollars));
        self::assertSame(['2', '-19.5'], $this->plainParts($run, 'own:translation'));
        self::assertTrue($run->is_reconciled);
    }

    /** The rates begin in December 2025. Nobody needs the one of the year it was founded in, and everybody needs that of the day it joined. */
    #[Test]
    public function the_rates_of_the_years_before_it_joined_are_not_needed(): void
    {
        $this->booked($this->dollarBooks, '2015-01-10', ['asset_cash', 'Bank'], ['equity', 'Capital'], '300');
        $this->approveTheBasis([], $this->held($this->dollars, ['ownership' => '80']));
        $run = $this->report();
        self::assertSame(['none', ['rate_missing']], [$this->plain($this->stated($run, 'equity')), $this->lacking($run, $this->dollars)]);

        $this->restated('2025-01-01', $this->held($this->dollars, ['ownership' => '80', 'joined_on' => '2026-02-01']));
        $run = $this->report();
        $this->assertAmounts(['5000', '80', '416'], $this->partsOf($run, 'equity'));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);

        // Joined five days before the first rate there is: nothing of what it had can be stated.
        $this->restated('2025-01-01', $this->held($this->dollars, ['ownership' => '80', 'joined_on' => '2025-12-10']));
        $run = $this->report();
        self::assertSame('none', $this->plain($this->stated($run, 'equity')));
        self::assertContains('There is no rate to turn USD into KWD on 10 December 2025.', $this->said($run, $this->dollars));
    }

    /**
     * 100 dollars sold in January and taken back in February come to nought in dollars, and to 31.15 less 32
     * in dinars. The two are earlier results by March, whether or not anything is entered on the account again.
     */
    #[Test]
    public function an_account_that_came_to_nought_before_the_period_keeps_what_currencies_did_to_it(): void
    {
        $this->booked($this->dollarBooks, '2026-01-12', ['asset_cash', 'Bank'], ['income_other', 'Other sales'], '100');
        $this->booked($this->dollarBooks, '2026-02-12', ['income_other', 'Other sales'], ['asset_cash', 'Bank'], '100');
        $this->approveTheBasis([], $this->held($this->dollars));
        $run = $this->report(from: '2026-03-01');

        self::assertSame(['-32', '-0.85', '124.6'], $this->earlierOf($run, $this->dollars));
        self::assertSame(['2', '4.75'], $this->plainParts($run, 'own:translation'), '396.5 less 300 and less 91.75');
        $this->assertTotals(['net_worth' => '6003.1'], $run);
        self::assertTrue($run->is_reconciled);
    }

    // -------------------------------------------------------------- helpers

    /**
     * How the members differ, with nothing left to take out for what was paid for any of them.
     *
     * @param  array<string, mixed>  $differs
     * @return array<int, array<string, mixed>>
     */
    private function held(Company $company, array $differs = []): array
    {
        $paid = ['investment' => ConsolidationMember::NOT_CARRIED];

        return [$company->id => $differs + $paid] + [$this->dollars->id => $paid, $this->riyals->id => $paid];
    }

    /** @param  array<int, array<string, mixed>>  $members */
    private function restated(string $day, array $members): void
    {
        $this->approved(ConsolidationStructure::class, ['effective_from' => $day] + $this->structure($members));
    }

    /** @return array{0: string, 1: string} what is the outside owners', and what is the group's own */
    private function shared(ConsolidationRun $run, string $what): array
    {
        return array_map(fn (string $whose): string => $this->plain($run->totals['owners'][$what][$whose]['amount']), ['outside', 'group']);
    }

    /** @return list<string> the smallest first */
    private function earlierOf(ConsolidationRun $run, Company $company): array
    {
        return $this->lineOf($run, 'own:earlier_results')->madeOf->where('company_id', $company->id)->pluck('amount')->map($this->plain(...))->sort(SORT_NUMERIC)->values()->all();
    }

    /** @return array{0: string, 1: string|null, 2: string|null} */
    private function daysAndShare(ConsolidationRunPart $part): array
    {
        return [$this->plain($part->share), $part->counted_from?->toDateString(), $part->counted_to?->toDateString()];
    }
}
