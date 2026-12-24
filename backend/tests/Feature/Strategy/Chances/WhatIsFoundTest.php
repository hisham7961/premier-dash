<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Chances\ChanceBook;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\ChancesHear;
use App\Domain\Strategy\Chances\Finders\Answer;
use App\Domain\Strategy\Chances\Finders\Finder;
use App\Domain\Strategy\Chances\Finders\InOurFigures;
use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Chances\LookForChances;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Change;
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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->unattended($this->ours, fn () => app(ChancesHear::class)->changed($this->ours, new Change(Change::PARTY, now(), 'strategy_parties', $goes->id, ['party:'.$stays->id])));
        [$first, $second] = $this->unattended($this->ours, static fn (): array => [$first->refresh(), $second->refresh()]);
        self::assertSame([$second->id, 'rejected'], [(int) $first->joined_to_id, $first->stage]);
        self::assertSame('discover', $second->stage);
    }
}
