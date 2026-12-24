<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

/** A paper says go only by figures that are known, that decide something, and that hold in every case it describes. */
final class WhatAPaperMayRecommendTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $one;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->theLawIs();
        $this->one = $this->toPlan($this->begun());
    }

    public function test_nothing_is_recommended_while_the_cash_of_a_way_is_not_known_and_the_line_is_named(): void
    {
        $lines = static fn (array $stock): array => [
            self::line('fit', 'outlay', ['amounts' => ['6000'], 'useful_life_months' => 12]), self::line('stock', 'working_capital', $stock),
            self::line('sales', 'revenue', ['amount' => '3000', 'from' => 1, 'to' => 12]), self::line('rent', 'fixed_cost', ['amount' => '1000', 'from' => 1, 'to' => 12]),
        ];
        $asked = ['criteria' => [['measure' => 'profit', 'at_least' => '1000']], 'budget' => ['amount' => '1', 'currency' => 'KWD']];

        foreach (['nobody filled it in' => ['amounts' => [1 => null]], 'no rate' => ['amounts' => [1 => '500'], 'currency' => 'USD']] as $why => $stock) {
            $its = $this->tried(['lines' => $lines($stock)], $asked);
            // 36000 less 12000 less 6000 that wore out: the condition is met, and the money it takes is not known.
            self::assertSame('18000.000', $its['figures']['alternatives']['shop']['cases']['base']['figures']['profit']['value'], $why);
            self::assertSame(['open', ['cash_not_known'], null], [$its['verdict']['value'], array_column($its['gaps']['rows'], 'key'), $its['figures']['needed']], $why);
            self::assertStringContainsString('A shop: stock', $its['gaps']['rows'][0]['said']['text']);
        }

        $its = $this->tried([], [], [...$this->plan(), 'lines' => [self::line('before', 'revenue', ['amounts' => array_fill(0, 13, null)])]]);
        self::assertSame(['open', ['cash_not_known']], [$its['verdict']['value'], array_column($its['gaps']['rows'], 'key')], 'Doing nothing is asked the same.');
    }

    public function test_the_money_needed_is_that_of_the_case_that_takes_the_most(): void
    {
        $goods = ['lines' => [
            self::line('fit', 'outlay', ['amounts' => ['2000']]), self::line('goods', 'variable_cost', ['amounts' => array_replace(array_fill(0, 13, '0'), [1 => '20000'])]),
            self::line('sales', 'revenue', ['amounts' => array_replace(array_fill(0, 13, '0'), [1 => '30000']), 'cash_after_months' => 3]),
        ], 'cases' => ['worst' => ['changes' => ['revenue' => '-50', 'variable_cost' => '-50'], 'why' => 'Half as many']]];
        $try = fn (string $budget): array => $this->tried($goods, ['budget' => ['amount' => $budget, 'currency' => 'KWD'], 'criteria' => [['measure' => 'net_cash', 'at_least' => '1000']]]);
        // As planned 2000 and 20000 are out before anything comes in; in the worse case 2000 and 10000.
        self::assertSame(['22000.000', ['budget_below_need']], [$try('12000')['figures']['needed']['amount'], array_column($try('12000')['gaps']['rows'], 'key')]);
        self::assertSame('go', $try('22000')['verdict']['value']);
    }

    public function test_a_worse_case_that_is_no_worse_than_the_plan_leaves_the_outcome_open(): void
    {
        foreach (['revenue' => '50', 'residual' => '-10'] as $what => $by) {
            $its = $this->tried(['cases' => ['worst' => ['changes' => [$what => $by], 'why' => 'Somebody thought so']]]);
            self::assertSame(['open', ['cases_not_in_order']], [$its['verdict']['value'], array_column($its['gaps']['rows'], 'key')], $what);
        }
    }

    public function test_a_yearly_return_that_decides_nothing_meets_no_condition(): void
    {
        $nought = array_fill(0, 25, '0');
        $try = fn (array $out, array $in): array => $this->tried(['months' => 24, 'lines' => [self::line('out', 'outlay', ['amounts' => array_replace($nought, $out)]), self::line('in', 'revenue', ['amounts' => array_replace($nought, $in)])]], ['criteria' => [['measure' => 'irr', 'at_least' => '15']]]);
        // -1000, +3200 after a year and -2520 after two: 40% and 80% are both right, and 320 are lost.
        $two = $try([0 => '1000', 24 => '2520'], [12 => '3200']);
        self::assertSame(['open', ['criterion_without_figure'], null, null], [$two['verdict']['value'], array_column($two['gaps']['rows'], 'key'), $two['criteria'][0]['is_met'], $two['criteria'][0]['came_to']]);
        // 1000 comes in first and 1500 go out a year later: 50% is what that money costs.
        $loan = $try([12 => '1500'], [0 => '1000']);
        self::assertNull($loan['criteria'][0]['is_met']);
        // -1000 and +1500 a year later: 50%.
        $plain = $try([0 => '1000'], [12 => '1500']);
        self::assertSame(['go', true], [$plain['verdict']['value'], $plain['criteria'][0]['is_met']]);
    }

    public function test_ways_are_compared_only_over_the_same_months_in_one_currency_and_the_one_that_brings_more_is_named(): void
    {
        $before = static fn (array $its): array => ['lines' => [self::line('before', 'revenue', ['amount' => '9000', 'from' => 1, 'to' => $its['months'] ?? 12, 'currency' => $its['currency'] ?? 'KWD'])], ...$its];

        foreach ([['currency' => 'USD'], ['starts_on' => '2020-01-01'], ['months' => 24], ['discount_rate' => ['percent' => '3', 'source' => 'Bank', 'on' => '2026-07-01']]] as $its) {
            $tried = $this->tried([], [], [...$this->plan(), ...$before($its)]);
            self::assertSame(['open', ['ways_not_alike']], [$tried['verdict']['value'], array_column($tried['gaps']['rows'], 'key')], (string) array_key_first($its));
        }

        $tried = $this->tried([], ['criteria' => [['measure' => 'net_cash', 'at_least' => '1000']]], [...$this->plan(), ...$before([])]);
        self::assertSame(['go', 2], [$tried['verdict']['value'], count($tried['verdict']['because'])]);
        self::assertStringContainsString('"Do nothing" brings more', $tried['verdict']['because'][1]['text']);
        self::assertCount(1, $this->tried([], [], [...$this->plan(), ...$before([]), 'lines' => [self::line('before', 'revenue', ['amount' => '10', 'from' => 1, 'to' => 12])]])['verdict']['because']);
    }

    public function test_money_that_was_never_out_is_back_and_money_that_never_comes_back_is_not(): void
    {
        $fees = static fn (string $sum): array => ['lines' => [self::line('fee', 'revenue', ['amount' => $sum, 'from' => 1, 'to' => 12]), self::line('work', 'fixed_cost', ['amount' => '200', 'from' => 1, 'to' => 12])]];
        $met = fn (array $plan, string $measure): ?bool => $this->tried($plan, ['criteria' => [['measure' => $measure, 'at_most' => '12']]])['criteria'][0]['is_met'];
        self::assertTrue($met($fees('1000'), 'payback_months'));
        self::assertFalse($met($fees('100'), 'payback_months'));
        self::assertFalse($met($fees('100'), 'break_even_month'));
        self::assertNull($met(['lines' => [self::line('work', 'fixed_cost', ['amount' => '200', 'from' => 1, 'to' => 12])]], 'break_even_month'), 'Without sales there is nothing to judge.');
    }

    public function test_the_file_names_every_month_nobody_knows_and_all_that_the_figures_rest_on(): void
    {
        $nought = array_fill(0, 25, '0');
        $plan = [
            'months' => 24, 'rates_on' => '2026-07-01', 'discount_rate' => ['percent' => '17.5', 'source' => 'Rate of the bank', 'on' => '2026-06-30'], 'cases' => ['worst' => ['changes' => ['revenue' => '-13'], 'why' => 'Fewer visitors']],
            'lines' => [
                self::line('fit', 'outlay', ['amounts' => array_replace($nought, [0 => '1000', 24 => '2520']), 'useful_life_months' => 36]), self::line('sales', 'revenue', ['amounts' => array_replace($nought, [12 => '3200'])]),
                self::line('rent', 'fixed_cost', ['amount' => '0.001', 'from' => 1, 'to' => 24, 'change_percent' => '11', 'change_every' => 3, 'cash_after_months' => 2]),
            ],
        ];
        $rows = $this->fileOf($plan);
        $has = static fn (string ...$words): bool => array_filter($rows, static fn (string $row): bool => array_filter($words, static fn (string $word): bool => ! str_contains($row, $word)) === []) !== [];

        foreach ([
            ['A shop: rent', 'Each month from 1 to 24', 'Changes by 11%', ': 3', 'money moves: 2', '0.001'], ['A shop: fit', 'At the start', 'Useful life in months: 36', '1000'], ['A shop: fit', 'In month 24', '2520'],
            ['Discount rate', '17.5%', 'Rate of the bank, 2026-06-30'], ['A shop: Worse', 'Sales -13%', 'Fewer visitors'], ['A shop: Better', 'Nobody described it'], ['Months of the plan', '24, from 2026-09-01'],
            ['Expected: Yearly return', '%', 'decides nothing'], ['Expected: Cash at the end', 'paid only after the last one'], ['Capacity', 'Staff', '4 / 3', 'Enough'],
        ] as $words) {
            self::assertTrue($has(...$words), implode(', ', $words)."\n".implode("\n", array_slice($rows, 0, 40)));
        }

        $plan['lines'][] = self::line('people', 'fixed_cost', ['amounts' => [1 => '41', 2 => null, 3 => '43', 5 => '43']]);
        $people = array_values(array_filter($this->fileOf($plan), static fn (string $row): bool => str_contains($row, '| A shop: people |')));
        self::assertCount(5, $people);
        self::assertStringContainsString('In month 2. Not known', $people[1]);
        self::assertStringContainsString('In month 4. Not known', $people[3]);
    }

    /** @return array<string, mixed> */
    private static function line(string $key, string $kind, array $its): array
    {
        return ['key' => $key, 'name' => $key, 'kind' => $kind, 'currency' => 'KWD', 'basis' => 'quoted', 'source' => 'Offer of 1 July', ...$its];
    }

    /** @return array<string, mixed> */
    private function plan(): array
    {
        return $this->paperOf($this->one)['content']['alternatives'][1]['plan'];
    }

    /** @return array<string, mixed> */
    private function bodyOf(array $plan, array $changes, ?array $nothing = null): array
    {
        $body = $this->paperOf($this->one, $changes);
        $body['content']['alternatives'][1]['plan'] = [...$body['content']['alternatives'][1]['plan'], ...$plan];

        if ($nothing !== null) {
            $body['content']['alternatives'][0]['plan'] = $nothing;
        }

        return $body;
    }

    /** @return array<string, mixed> */
    private function tried(array $plan, array $changes = [], ?array $nothing = null): array
    {
        return $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$this->one['id'].'/papers/try'), $this->bodyOf($plan, $changes, $nothing))->assertOk()->json('data');
    }

    /** @return list<string> the rows of the file, their cells between bars */
    private function fileOf(array $plan): array
    {
        $paper = $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$this->one['id'].'/papers'), $this->bodyOf($plan, []))->assertCreated()->json('data');
        $made = $this->callAs($this->insider, 'POST', $this->chancesAt('/papers/'.$paper['id'].'/versions/1/export?locale=en'), ['format' => 'xlsx'])->assertCreated()->json('data');
        $path = tempnam(sys_get_temp_dir(), 'paper');
        file_put_contents($path, $this->actingAs($this->insider)->get($made['download_url'])->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        self::assertTrue($zip->open($path));
        preg_match_all('/<si>(.*?)<\/si>/s', (string) $zip->getFromName('xl/sharedStrings.xml'), $shared);
        $rows = [];

        for ($at = 0; $at < $zip->numFiles; $at++) {
            if (str_contains((string) $zip->getNameIndex($at), 'worksheets/sheet')) {
                preg_match_all('/<row[^>]*>(.*?)<\/row>/s', (string) $zip->getFromIndex($at), $found);

                foreach ($found[1] as $row) {
                    preg_match_all('/<c ([^>]*?)(?:\/>|>(.*?)<\/c>)/s', $row, $cells, PREG_SET_ORDER);
                    $rows[] = implode(' | ', array_map(static fn (array $cell): string => html_entity_decode(strip_tags(str_contains($cell[1], 't="s"') ? ($shared[1][(int) strip_tags($cell[2] ?? '')] ?? '') : ($cell[2] ?? ''))), $cells));
                }
            }
        }

        unlink($path);

        return $rows;
    }
}
