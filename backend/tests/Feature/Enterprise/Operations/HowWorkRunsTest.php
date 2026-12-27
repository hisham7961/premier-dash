<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Operations;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorkThatRuns;
use Tests\TestCase;

/** The pages of how work runs, each number of them worked out by hand from what was put in. */
final class HowWorkRunsTest extends TestCase
{
    use RefreshDatabase;
    use WorkThatRuns;

    private ConnectSource $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-16 09:00:00');
        $this->openTheEnterprise(self::SEES_WORK);
        $this->shop = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks);
        $this->repairs();
    }

    /** Twelve repairs: six the usual way in a day, four sent back once, one lost its end, one from the week before. */
    private function repairs(): void
    {
        $cases = [];

        foreach (range(1, 6) as $n) {
            $cases["a{$n}"] = [['in', '2026-05-04T08:00'], ['repaired', '2026-05-04T20:00', ['cost' => '3', 'currency' => 'KWD']], ['handed_over', '2026-05-05T08:00', ['is_end' => true]]];
        }

        foreach (range(1, 4) as $n) {
            $cases["b{$n}"] = [['in', '2026-05-05T08:00'], ['repaired', '2026-05-06T08:00', ['cost' => '3', 'currency' => 'KWD']], ['in', '2026-05-07T08:00'], ['repaired', '2026-05-08T08:00', ['cost' => '3', 'currency' => 'KWD']], ['handed_over', '2026-05-10T08:00', ['is_end' => true]]];
        }

        $cases['c1'] = [['in', '2026-05-11T09:00', ['cost' => '1', 'currency' => 'KWD']]];
        $cases['d1'] = [['in', '2026-04-20T08:00'], ['handed_over', '2026-05-03T08:00', ['is_end' => true]]];
        $this->logged($this->shop, 'repair', $cases);
    }

    public function test_every_process_stands_with_what_went_through_it(): void
    {
        $told = $this->look('today', $this->ownBooks);

        self::assertSame(['repair', '12', '1', '24', '5', '33.3 %'], array_map(static fn (string $one, string $unit): string => $one.$unit, self::rows($told, 'processes', 'process', 'cases', 'open', 'usual', 'mostly', 'done_again')[$this->ownBooks->id.'|told:repair'], ['', '', '', '', '', ' %']));
        self::assertStringContainsString('in 4 of 12 cases a step was done again', implode(' ', self::sentences($told, 'look_at')));
    }

    public function test_the_ways_of_a_process_add_up_to_all_its_cases(): void
    {
        $told = $this->look('process', $this->ownBooks, ['process' => 'told:repair']);
        $ways = self::rows($told, 'ways', 'way', 'number', 'share');

        self::assertSame(['in > repaired > handed over', '6', '50'], $ways['way-0']);
        self::assertSame(12, array_sum(array_map(static fn (array $one): int => (int) $one[1], $ways)));
        self::assertSame(['12', '1', '-'], array_values(array_intersect_key(self::tiles($told, 'at_a_glance'), ['cases' => 1, 'open' => 1, 'in_time' => 1])));
        self::assertSame(['in', 'repaired', 'handed_over'], array_column($told['blocks']['map']['activities'], 'key'));
        // Fourteen repairs at 3 over the ten finished cases whose cost is told. The receipt at 1 is of one under way, and what the eleventh cost nobody tells.
        self::assertSame('~4.2 KWD', self::tiles($told, 'cost')['cost_each']);
        self::assertContains('Began before the first day on record, so how long they took is not told: 1.', self::sentences($told, 'not_whole'));
    }

    public function test_what_holds_things_up_is_told_by_the_time_that_passes_and_not_as_a_cause(): void
    {
        $told = $this->look('holdups', $this->ownBooks);
        $rows = array_values(self::rows($told, 'holdups', 'between', 'number', 'usual', 'agreed'));

        self::assertSame(['From “repaired” to “handed over”', '10', '12', 'Nothing agreed'], $rows[0]);
        self::assertSame(['in', '1'], array_values(self::rows($told, 'waiting_now', 'after', 'open'))[0]);
    }

    public function test_what_is_paid_and_not_used_and_what_renews(): void
    {
        $this->takeIn($this->shop, 'resources', [
            ['key' => 'r1', 'kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 4, 'price_month' => '50', 'currency' => 'USD', 'renews_on' => '2026-05-25'],
            ['key' => 'r2', 'kind' => 'server', 'name' => 'old-box', 'state' => 'off', 'price_month' => '12', 'currency' => 'USD'],
            ['key' => 'r3', 'kind' => 'licence', 'name' => 'Untold', 'state' => 'on', 'price_month' => '9', 'currency' => 'USD'],
        ]);
        $unused = $this->look('unused', $this->ownBooks);

        self::assertSame(['unused_usd' => '42 USD'], self::tiles($unused, 'sums'), 'Six of ten seats at 50 and one switched off at 12. What nobody tells the use of is not in it.');
        self::assertSame([['Desk Tool', '6 of 10 seats are free', '30 USD'], ['old-box', 'Switched off and still has a price', '12 USD']], array_values(self::rows($unused, 'unused', 'what', 'why', 'unused')));
        $again = $this->look('recurring', $this->ownBooks);
        self::assertSame([['Desk Tool', '2026-05-25', '50 USD', '40']], array_values(self::rows($again, 'renewals', 'what', 'renews', 'price', 'used')));
        self::assertSame(['Untold', '9 USD', '-', '-'], array_values(self::rows($again, 'rented', 'what', 'price', 'used', 'unused'))[2]);
    }

    public function test_the_same_tool_twice_is_a_question_and_room_elsewhere_too(): void
    {
        $second = $this->giveSource($this->accountOf($this->ownBooks, 'invented_pay'), $this->ownBooks, 'system', 'sys-2');
        $this->takeIn($this->shop, 'resources', [['key' => 'r1', 'kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 2, 'price_month' => '50', 'currency' => 'USD']]);
        $this->takeIn($second, 'resources', [['key' => 'r1', 'kind' => 'seat_plan', 'name' => 'desk-tool', 'state' => 'on', 'seats' => 5, 'seats_used' => 5, 'price_month' => '25', 'currency' => 'USD']]);

        self::assertSame(['2', '75 USD', 'Two teams may need it apart.'], array_values(self::rows($this->look('twice', $this->ownBooks), 'tools_twice', 'times', 'price', 'could_be'))[0]);
        self::assertSame([['in', '16', '12'], ['repaired', '14', '10']], array_values(self::rows($this->look('twice', $this->ownBooks), 'steps_twice', 'step', 'times', 'cases')));
        self::assertStringContainsString('8 seats are free', self::sentences($this->look('capacity', $this->ownBooks), 'could_be_moved')[0]);
    }

    /** What a page is made of asks for its own right: the process is named as closed, and nothing of it is told. */
    public function test_who_may_not_see_the_records_does_not_see_the_process(): void
    {
        $this->parcel($this->shop, 'p1', null, '2026-05-04T08:00:00Z', '2026-05-05T10:00:00Z');
        $only = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_VIEW_OPERATIONS], [$this->books['ours']->id]);
        UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $only->id, 'legal_entity_id' => $this->ownBooks->id]);
        $told = $this->look('today', $this->ownBooks, by: $only);

        self::assertSame(['told:repair'], array_map(static fn (string $one): string => explode('|', $one)[1], array_keys(self::rows($told, 'processes', 'process'))));
        self::assertContains('Processes of '.$this->ownBooks->displayName('en').' you have no right to see: 1.', array_map(static fn (array $one): string => preg_replace('/[\x{2066}-\x{2069}]/u', '', $one['text']), $told['gaps']));
        self::assertArrayNotHasKey('rented', $this->look('recurring', $this->ownBooks, by: $only)['blocks']);
        $this->actingAs($only)->getJson('/api/v1/enterprise/views/excellence.process?'.http_build_query(['companies' => $this->ownBooks->id, 'process' => 'fulfilment', ...self::DAYS]))->assertStatus(422);
    }

    public function test_a_stranger_and_somebody_without_the_right_get_nothing(): void
    {
        $this->actingAs($this->stranger)->getJson('/api/v1/enterprise/views/excellence.today?companies='.$this->ownBooks->id)->assertStatus(404);
        $blind = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW], [$this->books['ours']->id]);
        $this->actingAs($blind)->getJson('/api/v1/enterprise/views/excellence.today?companies='.$this->ours->id)->assertStatus(403);
    }

    public function test_a_page_does_not_grow_with_the_number_of_processes(): void
    {
        $this->look('today', $this->ownBooks);
        $asked = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->look('today', $this->ownBooks);

            return count(DB::getQueryLog());
        };
        $one = $asked();

        foreach (range(1, 5) as $n) {
            $this->logged($this->shop, 'kind_'.$n, ['x' => [['in', '2026-05-04T08:00'], ['out', '2026-05-05T08:00', ['is_end' => true]]]]);
        }

        $this->look('today', $this->ownBooks);
        self::assertLessThanOrEqual($one + 5 * 8, $asked());
    }
}
