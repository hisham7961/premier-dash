<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * Scenario B: the budget of the campaign `Spring` goes from 10 to 30 dinars a day on 24 May 2026. On 27 May the feast of
 * the sacrifice begins, and from 30 May to 2 June the article is out of stock. Four orders of 100 come in every day, and
 * each article cost 40. Worked out by hand:
 *
 *                                       11 to 24 May             25 May to 7 June
 *   sold                                14 x 400 = 5,600         14 x 400 = 5,600
 *   left before advertising             14 x 240 = 3,360         14 x 240 = 3,360
 *   spent                               14 x 10 = 140            14 x 30 = 420
 *   left                                3,360 - 140 = 3,220      3,360 - 420 = 2,940
 *   orders the platform claims          14 x 4 = 56              14 x 3 = 42: 25 in a hundred less
 *   spent for each of them              140 / 56 = 2.500         420 / 42 = 10.000: 300 in a hundred more
 *
 *   the next four weeks at 10 a day     280 x 40 = 11,200, of which 60 in a hundred are 6,720, less 280: 6,440
 *   at 30 a day                         840 x 13.333333 = 11,200, of which 6,720, less 840: 5,880
 *   two weeks at 10 instead of 30       14 x 20 = 280 not spent
 */
final class BTest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    private const array BEFORE = ['start' => '2026-05-11', 'end' => '2026-05-24', 'currency' => 'KWD'];

    private const array AFTER = ['start' => '2026-05-25', 'end' => '2026-06-07', 'currency' => 'KWD'];

    /** What the four who work on it see of it. */
    private const array SEES = [P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::LEGAL_VIEW, P::STRATEGY_VIEW_FINANCE, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_OPERATIONS];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheScene('2026-05-20 04:00:00', [P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES]);
        $this->campaign('2026-04-01', '10');
        $this->days('2026-04-13', '2026-05-19', '10', 4);
        $this->stock('2026-05-19', '200');

        foreach (['invented_shop', 'invented_warehouse', 'invented_ads'] as $provider) {
            $this->connects($this->insider, $this->ours, $provider);
        }

        $this->anHourGoesBy();
        $this->callAs($this->owner, 'PUT', "/api/v1/strategy/companies/{$this->ours->id}/guard/guardians/marketing", ['is_on' => true, 'because' => 'We advertise every day.'])->assertOk();

        $this->travelTo('2026-05-25 04:00:00');
        $this->campaign('2026-05-24', '30');
        $this->days('2026-05-20', '2026-05-24', '10', 4);
        $this->anHourGoesBy();

        $this->travelTo('2026-06-08 03:00:00');
        $this->days('2026-05-25', '2026-06-07', '30', 3);
        $this->stock('2026-05-30', '0');
        $this->stock('2026-06-03', '400');
        $this->anHourGoesBy(2);
        $this->artisan('premier:strategy-turns')->assertSuccessful();
    }

    #[Test]
    public function a_budget_that_was_raised_is_one_finding_four_people_read_and_one_of_them_answers(): void
    {
        $advertises = $this->somebody(P::STRATEGY_PREPARE, P::ENTERPRISE_SIMULATE, P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW, P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW, P::ENTERPRISE_IMPROVE);
        $counts = $this->somebody(P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT);
        $checks = $this->somebody(P::ENTERPRISE_VIEW_TRUST, P::ENTERPRISE_VERIFY_VALUE);
        $answers = $this->somebody(P::ENTERPRISE_IMPROVE);

        // The four of them find the same one matter, and it names what else happened in these days without calling it the cause.
        foreach ([$advertises, $counts, $checks, $answers] as $who) {
            $found = array_values(array_filter($this->guard($who, 'incidents'), static fn (array $one): bool => $one['guardian'] === 'marketing'));
            self::assertSame(['ad_budget_moved'], array_column($found, 'cause'));
        }

        $incident = $found[0]['id'];
        $told = $this->guard($advertises, "incidents/{$incident}");
        self::assertStringContainsString('claimed orders a day moved by -25.0 of a hundred, and the cost of one by 300.0 of a hundred', $told['said']['text']);
        self::assertSame(['alternative'], array_values(array_unique(array_column($told['diagnosis']['clues'], 'role'))));
        self::assertContains('season', array_column($told['diagnosis']['clues'], 'key'));

        // Whoever advertises sees what was changed, and asks what either way would come to.
        $budget = $this->sees($advertises, 'marketing.budget', $this->ofOurs(self::BEFORE));
        self::assertSame([['Spring', 'On 24 May 2026 from 10 to 30 KWD a day', '-25.0', '300.0']], array_map(static fn (array $one): array => [$one['name'], $one['what'], $one['orders'], $one['cost']], self::rowsOf($budget, 'changed')));
        self::assertSame(['Eid al-Adha: days of it before 0, since 5.', 'Articles that sold before and were out of stock on a day since: 1.', 'Two things that happen in the same days need not have to do with each other.'],
            array_map(static fn (array $one): string => $one['said']['text'], $budget['blocks']['else']['sentences']));
        self::assertSame(['6440.000 KWD', '5880.000 KWD'], [$this->wouldLeave($advertises, '280', '40'), $this->wouldLeave($advertises, '840', '13.333333')]);

        // Whoever counts the money sees what is left before and after advertising, in both spans.
        self::assertSame([['5600.000 KWD', '-2240.000 KWD', '-140.000 KWD', '3220.000 KWD'], ['5600.000 KWD', '-2240.000 KWD', '-420.000 KWD', '2940.000 KWD']], array_map(fn (array $days): array => $this->contribution($counts, $days), [self::BEFORE, self::AFTER]));

        // Whoever checks sees how far the facts behind it are to be trusted, and moves nothing of it on.
        $ads = array_column(self::rowsOf($this->sees($checks, 'data.trust', $this->ofOurs(self::AFTER)), 'matrix'), null, 'dataset')['Advertising by day'];
        self::assertSame(['Second hand', '100% (56 of 56)'], [$ads['state'], $ads['validity']]);

        $asked = count($this->sent);
        $begins = ['kind' => 'saving', 'cause' => 'spent_without_result', 'about' => 'c-1', 'area' => 'marketing', 'title' => 'The budget of Spring', 'from_day' => '2026-06-09', 'until_day' => '2026-06-22', 'links' => [['kind' => 'incident', 'id' => $incident]]];
        $this->says($checks, $this->ours, 'POST', 'improvements', $begins)->assertForbidden();
        $one = $this->says($advertises, $this->ours, 'POST', 'improvements', $begins)->assertCreated()->json('data.id');
        $this->moves($advertises, $one, 'recommend', ['options' => [['name' => 'Back to 10', 'says' => 'As it was'], ['name' => 'Stay at 30', 'says' => 'Until the feast is over'], ['name' => 'Wait', 'says' => 'Look once more in two weeks']], 'recommended' => 0, 'worth' => self::worth()]);
        $this->moves($advertises, $one, 'ask', ['where' => 'approvals']);
        $approval = Approval::query()->withoutGlobalScopes()->where('operation', 'enterprise.improvement.approve')->sole();
        $this->callAs($answers, 'POST', "/api/v1/legal/approvals/{$approval->id}/approval", ['note' => 'Back to 10, as it is said there.', 'seen_digest' => $approval->payload_digest])->assertOk();
        $this->anHourGoesBy();

        // A yes changes nothing at the platform: it is asked what it is asked every hour, and only to read.
        self::assertGreaterThan($asked, count($this->sent));
        self::assertSame(['GET'], array_values(array_unique(array_map(static fn (Request $sent): string => $sent->method(), $this->sent))));
        self::assertSame('30', $this->held[self::rightTo($this->ours, 'invented_ads')]['act-1']['rows']['campaigns']['c-1']['budget_day']);

        // A person sets it back there. Two weeks later it is told what was not spent, and that other things happened too.
        $this->travelTo('2026-06-09 05:00:00');
        $this->campaign('2026-06-09', '10');
        $this->moves($advertises, $one, 'carried-out', ['on' => '2026-06-09', 'look_on' => '2026-06-23', 'says' => 'Set back at the platform', 'worth' => self::worth()]);
        $this->travelTo('2026-06-23 03:00:00');
        $this->days('2026-06-08', '2026-06-08', '30', 3);
        $this->days('2026-06-09', '2026-06-22', '10', 4);
        $this->anHourGoesBy();
        self::assertSame('140.000 KWD', self::tilesOf($this->sees($counts, 'marketing.overview', $this->ofOurs(['start' => '2026-06-09', 'end' => '2026-06-22', 'currency' => 'KWD'])), 'spent')['ad_spend']);
        $measured = ['by' => 'person', 'from_day' => '2026-06-09', 'until_day' => '2026-06-22'];
        // Whoever reads it says where, and what else happened in those days: one budget is not all that moves.
        $this->says($advertises, $this->ours, 'POST', "improvements/{$one}/measure", ['lock_version' => $this->lock($one), 'worth' => self::worth()] + $measured)->assertUnprocessable()->assertJsonStructure(['errors' => ['worth.beside', 'worth.note']]);
        $seen = self::worth(['note' => 'Read from what was spent', 'beside' => 'The feast was over, and the article was in stock again']);
        $this->moves($advertises, $one, 'measure', ['worth' => $seen] + $measured);
        $this->says($checks, $this->ours, 'POST', "improvements/{$one}/verify", ['lock_version' => $this->lock($one), 'worth' => $seen])->assertOk()->assertJsonPath('data.outcome', 'won');
        self::assertStringContainsString('The feast was over, and the article was in stock again', (string) $this->says($answers, $this->ours, 'GET', "improvements/{$one}")->assertOk()->getContent());
    }

    private function somebody(string ...$also): User
    {
        return $this->letInto($this->userWith([...self::SEES, ...$also], [$this->books['ours']->id]), $this->ours);
    }

    /** @param  array<string, string>  $days  @return array<string, string> */
    private function ofOurs(array $days): array
    {
        return ['companies' => (string) $this->ours->id] + $days;
    }

    /** @return array<array-key, mixed> */
    private function guard(User $who, string $at): array
    {
        return $this->callAs($who, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/guard/{$at}")->assertOk()->json('data');
    }

    /** What four weeks with this spend and this return would leave after advertising. It is told as supposed. */
    private function wouldLeave(User $who, string $spend, string $return): ?string
    {
        $run = $this->callAs($who, 'POST', "/api/v1/enterprise/views/what-if/models/marketing_budget/run?companies={$this->ours->id}", ['start' => '2026-05-11', 'end' => '2026-06-07', 'starts_on' => '2026-06-09', 'whole' => ['margin' => '60', 'weeks' => '4'],
            'parts' => [['key' => 'spring', 'name' => 'Spring', 'values' => ['spend' => $spend, 'return' => $return]]]])->assertOk()->json('data.blocks');
        $left = array_column(array_column($run, null, 'key')['cases']['questions'], null, 'key')['after_ads']['values']['middle'];
        self::assertSame('estimated', $left['state']);

        return ltrim((string) self::plain($left), '~');
    }

    /**
     * What was sold, what the goods and the advertising took of it, and what is left. That nobody told what carriers and
     * payers took makes it an estimate.
     *
     * @param  array<string, string>  $days
     * @return list<string>
     */
    private function contribution(User $who, array $days): array
    {
        $left = $this->sees($who, 'marketing.overview', $this->ofOurs($days))['blocks']['left'];
        $steps = array_column($left['steps'], 'value', 'key');
        self::assertSame('estimated', $left['to']['value']['state']);

        return array_map(static fn (array $one): string => ltrim((string) self::plain($one), '~'), [$left['from']['value'], $steps['store_cost_of_goods'], $steps['ad_spend'], $left['to']['value']]);
    }

    /** @param  array<string, mixed>  $with */
    private function moves(User $who, int $one, string $what, array $with): void
    {
        $said = $this->says($who, $this->ours, 'POST', "improvements/{$one}/{$what}", ['lock_version' => $this->lock($one)] + $with);
        self::assertTrue($said->isSuccessful(), $what.' '.$said->getContent());
    }

    private function lock(int $one): int
    {
        return $this->says($this->owner, $this->ours, 'GET', "improvements/{$one}")->assertOk()->json('data.lock_version');
    }

    /** @param  array<string, string>  $as  @return array<string, string> */
    private static function worth(array $as = []): array
    {
        return $as + ['from' => '280', 'to' => '280', 'currency' => 'KWD', 'cost' => '0'];
    }

    private function campaign(string $day, string $budget): void
    {
        $this->at($this->ours, 'invented_ads', 'act-1', ['campaigns' => [['key' => 'c-1', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on', 'currency' => 'KWD', 'budget_day' => $budget, 'changed_at' => $day.'T06:00:00Z']]]);
    }

    private function stock(string $day, string $left): void
    {
        $this->at($this->ours, 'invented_warehouse', 'own', ['stock' => [['key' => "{$day}-SKU-1", 'on_day' => $day, 'place_key' => 'own', 'place_kind' => 'own', 'product_key' => 'p1', 'sku' => 'SKU-1', 'on_hand' => $left, 'free' => $left]]]);
    }

    private function days(string $from, string $until, string $spent, int $claimed): void
    {
        $rows = ['orders' => [], 'ad_days' => []];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $until; $day = $day->addDay()) {
            $on = $day->toDateString();
            $rows['ad_days'][] = ['key' => 'c-1|'.$on, 'on_day' => $on, 'campaign_key' => 'c-1', 'currency' => 'KWD', 'spend' => $spent, 'shown' => 1000, 'clicks' => 50, 'is_final' => true, 'changed_at' => $on.'T21:00:00Z',
                'ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'number' => (string) $claimed, 'value' => (string) ($claimed * 100), 'currency' => 'KWD', 'is_counted' => true]]];

            for ($n = 1; $n <= 4; $n++) {
                $rows['orders'][] = ['key' => "{$on}-{$n}", 'number' => str_replace('-', '', $on).$n, 'placed_at' => $on.'T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => '100', 'tax' => '0', 'is_tax_inside' => false, 'changed_at' => $on.'T09:05:00Z',
                    'order_lines' => [['key' => 'l1', 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Invented article', 'quantity' => 1, 'unit_price' => '100', 'total' => '100', 'cost' => '40']]];
            }
        }

        $this->at($this->ours, 'invented_shop', 'store-1', ['orders' => $rows['orders']]);
        $this->at($this->ours, 'invented_ads', 'act-1', ['ad_days' => $rows['ad_days']]);
    }
}
