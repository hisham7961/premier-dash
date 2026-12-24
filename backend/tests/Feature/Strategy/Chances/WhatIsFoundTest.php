<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Chances\ChanceBook;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\Finders\Answer;
use App\Domain\Strategy\Chances\Finders\Finder;
use App\Domain\Strategy\Chances\Finders\InOurFigures;
use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Chances\Finders\WhatThePartsFound;
use App\Domain\Strategy\Chances\LookForChances;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyParty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

final class WhatIsFoundTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    public function test_two_products_bought_together_are_an_opportunity_and_it_is_found_once(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets();

        $turn = $this->findChances();

        self::assertSame('done', $turn?->came_to['state'] ?? null, json_encode($turn?->toArray()));
        $answers = $this->answers();
        self::assertSame('found', $answers['bought_together'], json_encode($answers));
        $bundle = $this->chance('bundle');
        self::assertStringContainsString('Rose water', $bundle->titled['en']);
        self::assertNotNull($this->chance('enter_market'));
        self::assertNull($this->findChances(), 'Looked at once a day.');
        $count = $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->count());
        $this->laterBy(1);
        self::assertSame('done', $this->findChances()?->came_to['state']);
        self::assertSame($count, $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->count()));
        self::assertSame(1, $this->unattended($this->ours, fn (): int => $this->chance('bundle')->signs()->count()));
    }

    /** A shop, a house of plans, and one that is both. Each is told of what its own kind of business can make something of. */
    public function test_a_shop_a_house_of_plans_and_one_that_is_both_each_hear_of_their_own_kind(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        // Goods lie in store and are bought together. Eight plans are paid by the month and come up within the month.
        $goods = function (): void {
            $this->baskets();
            $this->mirror('ours')->stock('40', '400.000');
        };
        $plans = function (): void {
            foreach (range(1, 8) as $one) {
                $order = $this->mirror('ours')->subscription('P/'.$one, ['2026-04-0'.$one => ['3_progress', '50.000']], $this->mirror('ours')->partner('Invented member '.$one));
                DB::table('sales_orders')->where('id', $order->id)->update(['next_invoice_date' => '2026-07-1'.$one, 'subscription_end_date' => '2026-07-2'.$one]);
            }

            $this->mirror('ours')->readEverything();
        };
        $heard = function (): array {
            $this->laterBy(1);
            $this->mirror('ours')->read('subscription_plans');
            $this->assertSame('done', $this->findChances()?->came_to['state']);
            $answers = $this->answers();

            return [$answers['bought_together'] === 'found', $answers['upcoming_renewals'], $answers['excess_inventory'] === 'does_not_apply'];
        };

        $this->unattended($this->ours, $plans);
        $this->assertSame([false, 'found', true], $heard());
        $this->assertSame([false, true], [$this->chance('bundle') !== null, $this->chance('renewal') !== null]);

        $goods();
        $this->assertSame([true, 'found', false], $heard());
        $this->assertNotNull($this->chance('bundle'));

        DB::table('subscription_observations')->delete();
        DB::table('sales_order_items')->whereIn('sales_order_id', DB::table('sales_orders')->where('is_subscription', true)->select('id'))->delete();
        DB::table('sales_orders')->where('is_subscription', true)->delete();
        $this->assertSame([true, 'does_not_apply', false], $heard());
    }

    public function test_what_was_turned_down_stays_down_until_something_much_larger_is_seen_and_then_it_says_what(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets(6);
        $this->findChances();
        $one = $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$this->chance('bundle')->id))->assertOk()->json('data');
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'rejected'])->assertUnprocessable()->assertJsonPath('problems', ['reason_missing']);
        $one = $this->act($one, 'POST', '/moves', ['to' => 'rejected', 'because' => 'We pack nothing together.']);
        self::assertSame('rejected', $one['stage']['value']);

        $this->laterBy(1);
        $this->findChances();
        self::assertSame('rejected', $this->chance('bundle')->stage, 'Said once and remembered.');

        $this->baskets(28, '2026-05');
        $this->laterBy(1);
        $this->findChances();
        $again = $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$one['id']))->json('data');
        self::assertSame(['discover', 2, true], [$again['stage']['value'], $again['round'], $again['reopened']], json_encode([$this->answers(), array_column($again['signs'], 'body')]));
        self::assertSame('reopened', $again['moves'][0]['kind']['value']);
        self::assertSame($again['signs'][0]['id'], $again['moves'][0]['sign_id'], 'It names what was seen.');
        self::assertSame('We pack nothing together.', $again['moves'][1]['because']);
    }

    public function test_what_the_profile_leaves_out_is_not_brought_up(): void
    {
        $this->chancesFrom();
        $this->profiled([...self::usualProfile(), Section::EXCLUSIONS => [self::says('exclusion:kw', ['kind' => 'market', 'name' => 'Kuwait', 'name_ar' => 'الكويت'])]]);
        $this->findChances();

        self::assertNull($this->chance('enter_market'));
        $this->callAs($this->insider, 'POST', $this->chancesAt(), ['type' => 'market', 'scope' => 'market', 'title' => 'A shop there', 'country' => 'KW', 'because' => 'Customers ask.'])
            ->assertUnprocessable()->assertJsonPath('problems', ['left_out_by_the_profile']);
    }

    public function test_what_the_profile_leaves_out_since_stays_closed_whatever_is_seen_and_whoever_asks(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets(6);
        $this->findChances();
        $one = $this->act($this->callAs($this->insider, 'GET', $this->chancesAt('/'.$this->chance('bundle')->id))->json('data'), 'POST', '/moves', ['to' => 'rejected', 'because' => 'We stop with oud.']);
        $this->profiled([...self::usualProfile(), Section::EXCLUSIONS => [self::says('exclusion:oud', ['kind' => 'activity', 'name' => 'Oud oil', 'name_ar' => 'دهن العود'])]]);
        $this->baskets(28, '2026-05');
        $this->laterBy(1);
        $this->findChances();
        $now = $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$one['id']))->json('data');
        self::assertSame(['rejected', 1, 2], [$now['stage']['value'], $now['round'], count($now['signs'])], 'What was seen is kept, and opens nothing.');
        $again = ['revision' => $now['revision'], 'to' => 'qualify', 'because' => 'Let us try.'];
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), $again)->assertUnprocessable()->assertJsonPath('problems', ['left_out_by_the_profile']);
        $this->profiled(self::usualProfile());
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), $again)->assertOk()->assertJsonPath('data.stage.value', 'qualify');
    }

    public function test_what_was_seen_of_one_that_was_joined_is_nothing_new_to_the_one_it_was_joined_to(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets(6);
        $old = $this->act($this->begun(['title' => 'Rose and oud in one box']), 'POST', '/moves', ['to' => 'rejected', 'because' => 'We pack nothing together.']);
        $this->findChances();
        $this->act($this->callAs($this->insider, 'GET', $this->chancesAt('/'.$this->chance('bundle')->id))->json('data'), 'POST', '/join', ['into' => $old['id'], 'because' => 'The same case.']);
        $now = fn (): array => $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$old['id']))->json('data');
        $this->laterBy(1);
        $this->findChances();
        self::assertSame(['rejected', 1, 1], [$now()['stage']['value'], $now()['round'], count($now()['signs'])]);

        // Five times as many orders are something new, and open it.
        $this->baskets(28, '2026-05');
        $this->laterBy(1);
        $this->findChances();
        self::assertSame(['discover', 2], [$now()['stage']['value'], $now()['round']]);
    }

    public function test_a_line_that_grew_by_one_order_alone_is_no_opportunity_and_one_that_grew_by_many_is(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $its = $this->mirror('ours');
        $products = array_map(static fn (int $n): int => $its->product('Product '.$n), range(1, 5));

        foreach (['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'] as $month) {
            foreach ($products as $n => $product) {
                $its->order("O/{$month}/10/{$n}", $month.'-10', [['product' => $product]]);
                $its->order("O/{$month}/20/{$n}", $month.'-20', [['product' => $product]]);
            }
        }

        $its->order('LARGE', '2026-06-12', array_fill(0, 12, ['product' => $products[0]]));
        $this->linesKnowTheirProducts();
        $its->readEverything();
        $this->findChances();
        self::assertSame('nothing', $this->answers()['growing_product']);

        foreach (range(1, 12) as $n) {
            $its->order('MANY/'.$n, '2026-06-'.sprintf('%02d', $n), [['product' => $products[1]]]);
        }

        $this->linesKnowTheirProducts();
        $this->laterBy(1);
        $this->findChances();
        self::assertSame(['Sell more of Product 2', 1], [$this->chance('more_of_product')->titled['en'], $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->where('idea', 'more_of_product')->count())]);
    }

    public function test_growth_out_of_one_customer_is_told_as_that_weighs_less_and_names_them_only_to_whoever_may_read_customers(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $its = $this->mirror('ours');
        [$lone, $broad] = $products = array_map(static fn (int $n): int => $its->product('Product '.$n), range(1, 5));
        [$first, $second, $third] = array_map($its->partner(...), ['Harbour Trading', 'Palm House', 'Blue Door']);

        foreach (['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'] as $month) {
            foreach ($products as $n => $product) {
                $its->order("O/{$month}/10/{$n}", $month.'-10', [['product' => $product]], ['partner' => $first]);
                $its->order("O/{$month}/20/{$n}", $month.'-20', [['product' => $product]], ['partner' => $second]);
            }
        }

        // Each stood at 600 over ninety days. The one gains 1200, all of it from one; the other 900: 500, 300 and 100.
        foreach ([[$lone, $first, 12], [$broad, $first, 5], [$broad, $second, 3], [$broad, $third, 1]] as $at => [$product, $who, $orders]) {
            foreach (range(1, $orders) as $n) {
                $its->order("MORE/{$at}/{$n}", '2026-06-'.sprintf('%02d', $n), [['product' => $product]], ['partner' => $who]);
            }
        }

        $this->linesKnowTheirProducts();
        $its->readEverything();
        $this->findChances();
        $blind = $this->another(array_values(array_diff(self::READS_ALL, [P::SALES_VIEW_CUSTOMERS])));
        $told = function (string $name, ?User $by = null): array {
            $rows = array_values(array_filter($this->callAs($by ?? $this->insider, 'GET', $this->chancesAt())->assertOk()->json('data'), static fn (array $row): bool => str_contains($row['title'], $name)));

            return $this->callAs($by ?? $this->insider, 'GET', $this->chancesAt('/'.$rows[0]['id']))->assertOk()->json('data');
        };
        [$one, $many] = [$told('Product 1'), $told('Product 2')];
        self::assertStringContainsString('out of one customer', $one['signs'][0]['title']);
        self::assertStringContainsString('Customers who bought more of it: 1. The largest of them brought 100.0% of what was added, and without that customer', $one['signs'][0]['body']);
        self::assertStringNotContainsString('one customer', $many['signs'][0]['title']);
        self::assertStringContainsString('Customers who bought more of it: 3. The largest of them brought 55.6% of what was added.', $many['signs'][0]['body']);
        $demand = static fn (array $its): string => array_column($its['score']['parts'], 'value', 'key')['demand'];
        self::assertLessThan((float) $demand($many), (float) $demand($one));

        self::assertStringContainsString('Harbour Trading', $one['signs'][0]['body']);
        self::assertStringContainsString('Harbour Trading', $one['signs'][0]['body_ar']);

        foreach (['Product 1' => '1. The largest of them brought 100.0%', 'Product 2' => '3. The largest of them brought 55.6%'] as $name => $words) {
            $seen = $told($name, $blind);
            self::assertStringContainsString($words, $seen['signs'][0]['body']);
            self::assertStringNotContainsString('Harbour Trading', (string) json_encode($seen));
        }
    }

    public function test_a_customer_who_stopped_buying_shows_no_demand(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $its = $this->mirror('ours');
        [$soap, $who] = [$its->product('Soap'), $its->partner('Al Noor Trading')];

        foreach (['2026-05-20', '2026-05-27', '2026-06-03'] as $day) {
            $its->order('N/'.$day, $day, [['product' => $soap]], ['partner' => $who]);
        }

        $this->linesKnowTheirProducts();
        $its->readEverything();
        $this->findChances();
        $parts = array_column($this->callAs($this->insider, 'GET', $this->chancesAt('/'.$this->chance('win_back')->id))->json('data.score.parts'), null, 'key');
        self::assertSame([null, 'strategy_chances.missing.no_demand'], [$parts['demand']['value'], $parts['demand']['missing']['key']]);
    }

    public function test_nothing_is_found_in_books_that_were_not_read_and_nobody_is_told_that_there_was_nothing(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->findChances();
        $answers = $this->answers();
        self::assertSame('held', $answers['bought_together'], json_encode($answers));

        $look = $this->callAs($this->insider, 'GET', $this->chancesAt('/looks'))->assertOk()->json('data.0');
        $basket = array_values(array_filter($look['questions'], static fn (array $one): bool => $one['question']['value'] === 'bought_together'))[0];
        self::assertSame(['held', null], [$basket['answer']['value'], $basket['came']]);
        self::assertNotNull($basket['why']);

        $this->baskets();
        $this->laterBy(1);
        $this->findChances();
        self::assertNotNull($this->chance('bundle'), 'Asked again as soon as the books are read.');
    }

    public function test_a_question_that_breaks_holds_up_none_of_the_others(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets();
        $breaks = new class implements Finder
        {
            public bool $isBroken = true;

            public function questions(Knowledge $who): array
            {
                return ['breaks' => [], 'counts' => []];
            }

            public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer
            {
                return $question === 'breaks' && $this->isBroken ? throw new RuntimeException('Broken') : Answer::of([], $today->toDateString());
            }
        };
        $this->app->bind(LookForChances::class, fn (): LookForChances => new LookForChances([$breaks, $this->app->make(InOurFigures::class)], $this->app->make(ChanceBook::class), $this->app->make(ChanceScore::class)));

        self::assertSame('done', $this->findChances()?->came_to['state']);
        $answers = $this->answers();
        self::assertSame(['failed', 'nothing', 'found'], [$answers['breaks'], $answers['counts'], $answers['bought_together']]);
        $breaks->isBroken = false;
        $this->laterBy(1);
        $this->findChances();
        self::assertSame('nothing', $this->answers()['breaks']);
    }

    public function test_a_look_that_ran_out_of_time_goes_on_where_it_stopped_and_loses_and_repeats_nothing(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets();
        $this->unattended($this->ours, function (): void {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            $today = CarbonImmutable::parse('2026-07-06');
            $look = StrategyOpportunityLook::query()->create(['legal_entity_id' => $this->ours->id, 'slot' => '2026-07-06', 'state' => 'running', 'started_at' => now()]);
            $left = 5;
            self::assertFalse(app(LookForChances::class)->look($who, $look, $today, static function () use (&$left): bool {
                return $left-- > 0;
            }));
            self::assertCount(5, $look->refresh()->checks);
            self::assertSame(['partly', 1], [$look->state, $look->parts]);
        });
        $kept = $this->unattended($this->ours, static fn (): array => StrategyOpportunityLook::query()->sole()->checks);

        self::assertSame('done', $this->findChances()?->came_to['state']);
        $look = $this->unattended($this->ours, static fn (): StrategyOpportunityLook => StrategyOpportunityLook::query()->sole());
        self::assertSame('done', $look->state);
        self::assertSame($kept, array_slice($look->checks, 0, 5), 'What was asked is not asked again.');
        self::assertSame(1, $this->unattended($this->ours, fn (): int => $this->chance('bundle')->signs()->count()));
    }

    public function test_whoever_may_not_see_the_sales_learns_nothing_of_what_was_found_in_them(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->baskets();
        $this->findChances();
        $bundle = $this->chance('bundle');
        $reader = $this->another([P::STRATEGY_PREPARE]);

        $list = $this->callAs($reader, 'GET', $this->chancesAt())->assertOk();
        self::assertNotContains($bundle->id, array_column($list->json('data'), 'id'));
        self::assertSame(count($list->json('data')), $list->json('meta.total'));
        self::assertTrue($list->json('meta.withheld'));
        $asked = array_column(array_map(static fn (array $one): array => [$one['question']['value'], $one['answer']['value'], $one['came']], $list->json('meta.look.questions')), null, 0);
        self::assertSame(['bought_together', 'withheld', null], $asked['bought_together']);
        $this->callAs($reader, 'GET', $this->chancesAt('/'.$bundle->id))->assertNotFound();
        self::assertStringNotContainsString('Rose water', $this->callAs($reader, 'GET', $this->chancesAt('/board'))->assertOk()->getContent());

        // And another company learns nothing of it, whoever asks there.
        $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$bundle->id, $this->twoBooks))->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->chancesAt('', $this->twoBooks))->assertOk()->assertJsonPath('meta.total', 0);
        $this->callAs($this->insider, 'GET', $this->chancesAt('', $this->theirs))->assertNotFound();
    }

    public function test_what_the_other_parts_found_is_heard_day_by_day_and_a_silent_day_is_asked_for_again(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $speaks = new class implements SpeaksInABrief
        {
            /** @var array<string, list<BriefFact>> by day; a day that is not here is one it cannot speak of */
            public array $says = [];

            public function part(BriefAsk $ask): ?BriefPart
            {
                $its = $this->says[$ask->days->startDate()] ?? null;

                return $its === null ? null : ($its === [] ? BriefPart::nothingChanged('rivals', Said::of('strategy_chances.tower.title')) : BriefPart::of('rivals', Said::of('strategy_chances.tower.title'), $its));
            }
        };
        $breaks = new class implements SpeaksInABrief
        {
            public function part(BriefAsk $ask): ?BriefPart
            {
                throw new RuntimeException('Broken');
            }
        };
        $fact = static fn (string $link): BriefFact => new BriefFact(Said::of('strategy_core.party_may_be.same_name'), Severity::HIGH, needs: [P::SALES_VIEW], link: $link);
        $finder = new WhatThePartsFound([$breaks, $speaks]);
        $ask = fn (string $question, ?string $since): Answer => $this->unattended($this->ours, fn (): Answer => $finder->ask($question, app(CompanyKnowledge::class)->of($this->ours), CarbonImmutable::parse('2026-07-06', 'Asia/Kuwait'), $since));

        self::assertSame('failed', $ask('outside_rivals', '2026-07-02')->state, 'The one that broke may be the one that knows.');
        $speaks->says = ['2026-07-03' => [], '2026-07-04' => [], '2026-07-05' => []];
        self::assertSame(['nothing', '2026-07-05'], [($said = $ask('outside_rivals', '2026-07-02'))->state, $said->until]);
        $speaks->says = ['2026-07-03' => [], '2026-07-05' => []];
        self::assertSame('unavailable', $ask('outside_rivals', '2026-07-02')->state, 'Of one day it knew nothing.');
        $speaks->says['2026-07-05'] = [$fact('/strategy/rivals/3')];
        $said = $ask('outside_rivals', '2026-07-02');
        self::assertSame(['found', '2026-07-03', 1], [$said->state, $said->until, count($said->signs)], 'The day in between is asked for again.');
        self::assertSame([P::SALES_VIEW], $said->signs[0]->needs);
        self::assertSame('competitive_gap', $said->signs[0]->type);
    }

    public function test_a_party_is_an_opportunity_only_once_somebody_confirmed_what_it_is(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $party = $this->unattended($this->ours, fn (): StrategyParty => app(PartyBook::class)->suggest(app(CompanyKnowledge::class)->of($this->ours), new PartyDraft(
            name: 'Harbour Lines', foundBy: 'person', roles: [PartyRole::DISTRIBUTOR => []], confidence: Confidence::of(Confidence::MEDIUM, Said::of('strategy_core.party_may_be.same_name')),
        )));
        $this->findChances();
        self::assertNull($this->chance('reach_through'));
        $this->unattended($this->ours, fn () => StrategyParty::query()->whereKey($party->id)->update(['state' => StrategyParty::CONFIRMED, 'decided_at' => now(), 'decided_by' => $this->owner->id]));
        $this->laterBy(1);
        $this->findChances();
        $found = $this->chance('reach_through');
        self::assertSame(['distribution', (int) $party->id, 'discover'], [$found->type, (int) $found->party_id, $found->stage], 'It is a thing to look into, and not a relation that stands.');
    }

    public function test_somebody_may_ask_for_a_look_now_and_it_is_made_once(): void
    {
        $this->chancesFrom('2026-07-06 04:00:00');
        $this->profiled(self::usualProfile());
        self::assertNull($this->findChances(), 'Before the morning nobody looks.');
        $this->callAs($this->another([]), 'POST', $this->chancesAt('/looks'))->assertForbidden();
        $this->callAs($this->insider, 'POST', $this->chancesAt('/looks'))->assertStatus(202)->assertJsonPath('data.state.value', 'partly');
        $this->callAs($this->insider, 'POST', $this->chancesAt('/looks'))->assertStatus(409)->assertJsonPath('problems', ['look_is_under_way']);
        self::assertSame('done', $this->findChances()?->came_to['state']);
        self::assertNull($this->findChances());
        self::assertNotNull($this->chance('enter_market'));
    }

    public function test_an_opportunity_follows_a_party_that_was_joined_to_another(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        [$goes, $stays] = $this->unattended($this->ours, fn (): array => array_map(fn (string $name): StrategyParty => app(PartyBook::class)->suggest(app(CompanyKnowledge::class)->of($this->ours), new PartyDraft(name: $name, foundBy: 'person', roles: [PartyRole::PARTNER => []], confidence: Confidence::of(Confidence::MEDIUM, Said::of('strategy_core.party_may_be.same_name')))), ['Oud House', 'Silver Lamp']));
        $make = fn (StrategyParty $party): StrategyOpportunity => $this->unattended($this->ours, fn (): StrategyOpportunity => StrategyOpportunity::query()->create([
            'legal_entity_id' => $this->ours->id, 'key' => Sign::keyOf((int) $this->ours->id, 'win_back', 'party:'.$party->id), 'type' => 'customer_growth', 'scope' => 'customer', 'finder' => 'customer_inactivity', 'idea' => 'win_back', 'subject' => 'party:'.$party->id,
            'titled' => ['en' => 'Win back', 'ar' => 'استعادة عميل'], 'party_id' => $party->id, 'found_on' => '2026-07-06', 'last_seen_on' => '2026-07-06', 'confidence' => ['level' => 'unknown', 'because' => []],
        ]));
        [$first, $second] = [$make($goes), $make($stays)];
        $before = $this->begun();
        $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->whereKey($before['id'])->update(['stage' => 'rejected', 'joined_to_id' => $first->id]));
        $this->unattended($this->ours, fn () => app(PartyBook::class)->merge($stays, $goes, $this->owner, 'One firm'));
        [$first, $second] = $this->unattended($this->ours, static fn (): array => [$first->refresh(), $second->refresh()]);
        self::assertSame([$second->id, 'rejected'], [(int) $first->joined_to_id, $first->stage]);
        self::assertSame('discover', $second->stage);
        self::assertSame((int) $second->id, (int) $this->unattended($this->ours, static fn (): mixed => StrategyOpportunity::query()->findOrFail($before['id'])->joined_to_id), 'What was joined to it before goes along.');
    }
}
