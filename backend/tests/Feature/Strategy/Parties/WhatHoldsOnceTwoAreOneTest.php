<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Parties;

use App\Domain\Access\Permissions as P;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Chances\ChanceBook;
use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Chances\StagesOfAnOpportunity;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Markets\PartnerDesk;
use App\Domain\Strategy\Parties\FollowsWhoWasLeft;
use App\Domain\Strategy\Parties\JoinedParties;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Rivals\ItemDraft;
use App\Domain\Strategy\Rivals\PriceDraft;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalReading;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Domain\Strategy\Rivals\SightingDraft;
use App\Domain\Strategy\Said;
use App\Http\Support\LookView;
use App\Models\StrategyFind;
use App\Models\StrategyMention;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPaperVersion;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RivalsWorld;
use Tests\Support\TwoThatBecomeOne;
use Tests\TestCase;

/** MASTER_V5 §6 and §8 to §11: what was seen, said, decided or is being written of two who are one. Every name, price and day is invented. */
final class WhatHoldsOnceTwoAreOneTest extends TestCase
{
    use RefreshDatabase;
    use RivalsWorld;
    use TwoThatBecomeOne;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTwoShops();
    }

    #[Test]
    public function what_was_seen_of_both_is_seen_once_from_the_first_day_of_either_to_the_last(): void
    {
        [$quay, $twin] = $this->twoShops();

        foreach ([[$quay, '2027-06-10'], [$twin, '2027-06-05'], [$twin, '2027-06-15']] as [$party, $day]) {
            $this->say('POST', "rivals/{$party}/sightings", ['seen_on' => $day, 'kind' => 'campaign', 'value' => 'Summer of roses'])->assertCreated();
        }

        $before = $this->everything();
        $this->join($twin, $quay);

        $this->say('GET', "rivals/{$quay}/sightings")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.seen_on', '2027-06-05')->assertJsonPath('data.0.last_seen_on', '2027-06-15');
        $this->assertSame([], $this->standingOn($twin));
        $this->nothingWasLostOrTold($before);
    }

    #[Test]
    public function one_that_cannot_be_followed_holds_nobody_else_back_and_is_told_of_until_it_has_been(): void
    {
        [$quay, $twin] = $this->twoShops();
        [$shore, $wave] = [$this->named('Shore Care'), $this->named('Shore Care Shop')];
        $this->shows($wave, '2027-06-11', ['name' => 'Olive soap 100 g']);
        $breaks = new class implements KeepsRowsOfAParty
        {
            public static ?int $at = null;

            public static function answersFor(): array
            {
                return [];
            }

            public function goesOver(Knowledge $who, int $went, int $stayed): int
            {
                return $went === self::$at ? throw new LogicException('Something broke.') : 0;
            }
        };
        $breaks::$at = $twin;
        $this->app->instance($breaks::class, $breaks);
        $this->app->tag([$breaks::class], KeepsRowsOfAParty::class);
        $this->merge($twin, $quay);
        $this->join($wave, $shore);

        $this->assertSame([], $this->standingOn($wave));
        $this->assertNotSame([], $this->standingOn($twin));

        $waits = fn (): array => array_values(array_filter(array_map(static fn ($entry): array => [$entry->first->kind, $entry->first->title->in('en'), $entry->first->link], $this->readingAs($this->insider, fn (): array => app(Inbox::class)->of($this->ours, $this->insider)['entries'])), static fn (array $one): bool => $one[0] === 'look.joined'));
        // The job has its three tries first.
        $this->assertSame([], $waits());
        $this->travel(2)->hours();
        $this->assertSame([['look.joined', 'What is kept of Quay Goods Online has not come over to Quay Goods, with which it was joined. It is tried again every day.', '/strategy/competitors/'.$quay]], $waits());

        $this->assertSame([['partly', ['followed' => 0, 'left' => 1]], true], [$this->takesItsTurn(), $this->standingOn($twin) !== []]);
        $breaks::$at = null;
        $this->assertSame([['done', ['followed' => 1, 'left' => 0]], []], [$this->takesItsTurn(), $this->standingOn($twin)]);
        $this->assertSame([], $waits());
        $this->assertSame(['nothing', ['followed' => 0, 'left' => 0]], $this->takesItsTurn());
    }

    /** @return array<string, array{string, string, array{string, bool}, array{string, bool}}> of the one that went, of the one that stays, and for both the stage afterwards and whether it was joined to the other */
    public static function stages(): array
    {
        return [
            'approved, and turned down' => ['approved', 'rejected', ['approved', false], ['rejected', false]],
            'under way, and given up' => ['in_progress', 'abandoned', ['in_progress', false], ['abandoned', false]],
            'under way, and completed' => ['in_progress', 'completed', ['in_progress', false], ['completed', false]],
            'approved, and put off' => ['approved', 'deferred', ['approved', false], ['deferred', false]],
            'approved, and under way' => ['approved', 'in_progress', ['approved', false], ['in_progress', false]],
            'judged, and turned down' => ['evaluate', 'rejected', ['evaluate', false], ['rejected', false]],
            'turned down, and approved' => ['rejected', 'approved', ['rejected', false], ['approved', false]],
            'both being prepared, that of the other further' => ['evaluate', 'qualify', ['evaluate', false], ['rejected', true]],
            'begun, and approved' => ['discover', 'approved', ['rejected', true], ['approved', false]],
        ];
    }

    /**
     * @param  array{string, bool}  $ofWent
     * @param  array{string, bool}  $ofStays
     */
    #[Test]
    #[DataProvider('stages')]
    public function an_opportunity_somebody_decided_about_stands_as_decided_and_a_person_is_asked_which_goes_on(string $goes, string $stays, array $ofWent, array $ofStays): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        [$one, $other] = [$this->chance($twin, $goes), $this->chance($quay, $stays)];

        $this->join($twin, $quay);
        $this->follow($twin);

        $now = fn (int $id): array => (array) DB::table('strategy_opportunities')->where('id', $id)->first(['stage', 'joined_to_id', 'key']);
        $this->assertSame([$ofWent, $ofStays], array_map(static fn (array $its): array => [$its['stage'], $its['joined_to_id'] !== null], [$now($one), $now($other)]));

        $isAsked = ! $ofWent[1] && ! $ofStays[1];
        $waits = $this->readingAs($this->insider, fn (): array => app(Inbox::class)->of($this->ours, $this->insider)['entries']);
        $this->assertCount($isAsked ? 1 : 0, array_filter($waits, static fn ($entry): bool => in_array('chances.twice', [$entry->first->kind, ...array_map(static fn ($more): string => $more->kind, $entry->also)], true)));
        $this->say('GET', "opportunities/{$one}")->assertOk()->assertJsonPath('data.twins', $isAsked ? [['id' => $other, 'title' => 'Buy from them', 'title_ar' => 'الشراء منهم', 'stage' => $this->say('GET', "opportunities/{$other}")->json('data.stage'), 'link' => "/strategy/pipeline/{$other}?entity={$this->ours->id}"]] : []);
        // What is found of them from now on is told of one that is open.
        $key = Sign::keyOf((int) $this->ours->id, 'buy', 'party:'.$quay);
        $told = DB::table('strategy_opportunities')->where('key', $key)->first();
        $this->assertContains(DB::table('strategy_opportunities')->where('id', $told->joined_to_id ?? $told->id)->value('stage'), StrategyOpportunity::OPEN);
    }

    #[Test]
    public function one_that_was_turned_down_can_be_joined_by_hand_to_the_approved_one_and_stays_as_it_was_closed(): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        [$approved, $put] = [$this->chance($twin, 'approved'), $this->chance($quay, 'deferred')];
        $this->join($twin, $quay);

        $this->say('POST', "opportunities/{$put}/join", ['into' => $approved, 'because' => 'One firm', 'revision' => 1])->assertOk()
            ->assertJsonPath('data.stage.value', 'deferred')->assertJsonPath('data.joined_to', $approved)->assertJsonPath('data.twins', []);
        $this->say('GET', "opportunities/{$approved}")->assertJsonPath('data.stage.value', 'approved')->assertJsonPath('data.twins', []);
    }

    #[Test]
    public function an_article_written_down_without_a_place_and_one_read_on_a_site_stay_two_and_the_next_reading_tells_nothing(): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        $this->asks($quay, $this->shows($quay, '2027-06-17', self::ROSE), '2027-06-19', '2.000');
        $this->reads($twin, '2027-06-17', 'https://twin.example.test/', '1.900');
        $this->reads($twin, '2027-06-18', 'https://twin.example.test/', '1.900');
        $told = DB::table('strategy_rival_changes')->count();

        $this->join($twin, $quay);
        $this->reads($quay, '2027-06-20', 'https://twin.example.test/', '1.900');
        // Another page of the same site speaks of the article of that site.
        $this->reads($quay, '2027-06-20', 'https://twin.example.test/offers', '1.900');
        $this->travel(1)->days();
        $this->reads($quay, '2027-06-21', 'https://twin.example.test/', '1.900');

        $this->say('GET', "rivals/{$quay}/items")->assertJsonPath('meta.total', 2);
        $this->assertSame($told, DB::table('strategy_rival_changes')->count());
    }

    #[Test]
    public function terms_said_in_two_ways_are_both_readable_and_hold_for_no_price_until_a_person_says_which(): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        $this->say('PATCH', "rivals/{$quay}", ['tax' => 'excluded', 'shipping' => 'extra', 'scope' => 'Shampoo'])->assertOk();
        $this->travel(1)->minutes();
        $this->say('PATCH', "rivals/{$twin}", ['tax' => 'included', 'shipping' => 'extra', 'scope' => 'Whole range'])->assertOk();
        $this->looks($twin, 'https://twin.example.test/', '2027-06-18', price: '1.900');
        $this->join($twin, $quay);

        $this->assertSame([], $this->looks($quay, 'https://twin.example.test/', '2027-06-20', price: '1.900'));
        $terms = fn (): array => $this->unattended($this->ours, static fn (): array => array_slice(StrategyRivalPrice::query()->orderByDesc('id')->firstOrFail()->only(['tax', 'shipping']), 0));
        $this->assertSame(['tax' => 'unknown', 'shipping' => 'extra'], $terms());
        $this->say('GET', "rivals/{$quay}")->assertJsonPath('data.tax', 'excluded')->assertJsonPath('data.scope', 'Shampoo')->assertJsonPath('data.terms.disputed', ['tax'])
            ->assertJsonPath('data.terms.said_by', $this->insider->name)->assertJsonPath('data.terms.said_at', '2027-06-20T08:00:00+00:00')
            ->assertJsonPath('data.terms.also_said', [['tax' => 'included', 'shipping' => 'extra', 'scope' => 'Whole range', 'by' => $this->insider->name, 'at' => '2027-06-20T08:01:00+00:00']]);
        $asked = fn (): int => count(array_filter($this->readingAs($this->insider, fn (): array => app(Inbox::class)->of($this->ours, $this->insider)['entries']), static fn ($entry): bool => $entry->first->kind === 'rivals.terms'));
        $this->assertSame(1, $asked());

        $this->say('PATCH', "rivals/{$quay}", ['tax' => 'included'])->assertOk()->assertJsonPath('data.terms.disputed', []);
        $this->assertSame([], $this->looks($quay, 'https://twin.example.test/', '2027-06-21', price: '1.900'));
        $this->assertSame([['tax' => 'included', 'shipping' => 'extra'], 0], [$terms(), $asked()]);
    }

    #[Test]
    public function what_two_sites_say_of_themselves_is_compared_with_what_each_of_them_said_before(): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        $this->looks($quay, 'https://quay.example.test/', '2027-06-18', rating: '4.5');
        $this->looks($twin, 'https://twin.example.test/', '2027-06-18', rating: '3.9');
        $this->join($twin, $quay);

        foreach (['2027-06-19', '2027-06-20'] as $day) {
            $this->assertSame([[], []], [$this->looks($quay, 'https://quay.example.test/', $day, rating: '4.5'), $this->looks($quay, 'https://twin.example.test/', $day, rating: '3.9')]);
        }

        // Another page of theirs that says the same says nothing more.
        $this->assertSame([], $this->looks($quay, 'https://quay.example.test/about', '2027-06-20', rating: '4.5'));
        $this->say('GET', "rivals/{$quay}/sightings")->assertJsonCount(2, 'data');
        // From 3.9 to 4.2 is 0.3 of 3.9, which is 7.69 percent.
        $this->assertSame([['rating', '3.9', '4.2', '7.69', true]], array_map(static fn (StrategyRivalChange $one): array => [$one->kind, $one->was['value'], $one->is['value'], $one->percent, $one->is_news], $this->looks($quay, 'https://twin.example.test/', '2027-06-21', rating: '4.2')));
    }

    /** @return array<string, array{?string, string, string, string}> what is noted beside that nobody knew, and then the answer that counts and the one that is readable beside it, each with its note */
    public static function notKnown(): array
    {
        return [
            'with words' => ['A rival may hold shares', 'unknown', 'A rival may hold shares', 'yes'],
            'without a word' => [null, 'yes', 'Looks fine', 'unknown'],
        ];
    }

    #[Test]
    #[DataProvider('notKnown')]
    public function that_somebody_did_not_know_stands_where_they_said_why_and_is_readable_with_its_name_in_any_case(?string $note, string $counts, string $itsNote, string $beside): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        $answer = fn (int $party, array $says, $by) => $this->unattended($this->ours, fn () => app(PartnerDesk::class)->answer(app(CompanyKnowledge::class)->of($this->ours), StrategyParty::query()->findOrFail($party), 'no_conflict', $says, $by));
        $answer($quay, ['answer' => 'unknown', 'note' => $note], $this->insider);
        $answer($twin, ['answer' => 'yes', 'note' => 'Looks fine'], $this->owner);
        $this->join($twin, $quay);

        [$own, $other] = $this->unattended($this->ours, function () use ($quay): array {
            $own = StrategyPartnerCheck::query()->with('thoseThatWent')->where('strategy_party_id', $quay)->sole();

            return [$own, $own->thoseThatWent->sole()];
        });
        $of = fn (string $answer): int => (int) ($answer === 'yes' ? $this->owner : $this->insider)->id;
        $this->assertSame([$counts, $itsNote, $of($counts)], [$own->answer, $own->note, (int) $own->answered_by]);
        $this->assertSame([$beside, $beside === 'yes' ? 'Looks fine' : $note, $of($beside)], [$other->answer, $other->note, (int) $other->answered_by]);
    }

    #[Test]
    public function a_paper_written_before_all_that_was_kept_of_the_other_came_over_is_of_before(): void
    {
        [$quay, $twin] = $this->twoShops();
        [, , $chance] = $this->more($twin);
        $this->merge($twin, $quay);
        $this->travelTo('2027-06-21 09:00:00');
        $this->follow($twin);
        $this->travelTo('2027-06-21 12:00:00');
        $this->follow($twin);

        $chance = $this->unattended($this->ours, static fn () => StrategyOpportunity::query()->findOrFail($chance));
        $isOfBefore = static fn (string $at): bool => StagesOfAnOpportunity::isOfBefore($chance, (new StrategyPaperVersion)->forceFill(['created_at' => $at]));
        // Written after the two were joined and before the prices of the other were there, and then an hour after they were.
        $this->assertSame([true, false], [$isOfBefore('2027-06-20 13:00:00'), $isOfBefore('2027-06-21 10:00:00')]);
    }

    /** @return array<string, array{Closure(self, int, int): mixed}> */
    public static function whatAPersonWrites(): array
    {
        return [
            'an article' => [static fn (self $test, int $twin): mixed => $test->say('POST', "rivals/{$twin}/items", ['seen_on' => '2027-06-19', 'kind' => 'product', 'name' => 'Jasmine soap 90 g'])->assertCreated()],
            'a price' => [static fn (self $test, int $twin, int $item): mixed => $test->say('POST', "rivals/{$twin}/items/{$item}/prices", ['seen_on' => '2027-06-19', 'kind' => 'list', 'amount' => '1.250', 'currency' => 'KWD', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra'])->assertCreated()],
            'something seen' => [static fn (self $test, int $twin, int $item): mixed => $test->say('POST', "rivals/{$twin}/sightings", ['seen_on' => '2027-06-19', 'kind' => 'campaign', 'value' => 'Summer of roses', 'item' => $item])->assertCreated()],
            'the kind of competitor' => [static fn (self $test, int $twin): mixed => $test->say('PATCH', "rivals/{$twin}", ['kind' => 'direct', 'because' => 'Same shelf'])->assertOk()],
            'the terms of their prices' => [static fn (self $test, int $twin): mixed => $test->say('PATCH', "rivals/{$twin}", ['tax' => 'included'])->assertOk()],
            'a page to follow' => [static fn (self $test, int $twin): mixed => $test->say('POST', "rivals/{$twin}/pages", ['address' => 'https://twin.example.test/soap', 'kind' => 'catalogue'])->assertCreated()],
            'an answer about a partner' => [static fn (self $test, int $twin): mixed => $test->ofAPartner($twin, static fn (PartnerDesk $desk, Knowledge $who, StrategyParty $party) => $desk->answer($who, $party, 'no_conflict', ['answer' => 'yes', 'note' => 'Looks fine'], $test->insider))],
            'what a partner handles' => [static fn (self $test, int $twin): mixed => $test->ofAPartner($twin, static fn (PartnerDesk $desk, Knowledge $who, StrategyParty $party) => $desk->describe($who, $party, ['handles' => ['Shampoo']], $test->insider))],
        ];
    }

    /** @param  Closure(self, int, int): mixed  $write */
    #[Test]
    #[DataProvider('whatAPersonWrites')]
    public function what_a_person_writes_while_the_two_are_joined_is_kept_of_the_one_there_is(Closure $write): void
    {
        [$quay, $twin, , $item] = $this->twoShops();
        $this->ofAPartner($quay, static fn (PartnerDesk $desk, Knowledge $who, StrategyParty $party) => $desk->sheet($party));
        $rows = fn (): int => array_sum(array_map(static fn (string $table): int => DB::table($table)->count(), ['strategy_rival_items', 'strategy_rival_prices', 'strategy_rival_sightings', 'strategy_rival_pages', 'strategy_partner_checks', 'audit_logs']));
        $isJoined = false;
        // Whoever joins two holds the book of the company. Once it is free for the entry, they are one and everything has gone over.
        DB::listen(function ($query) use (&$isJoined, $quay, $twin): void {
            if (! $isJoined && ($query->bindings[0] ?? null) === 'strategy.parties.'.$this->ours->id) {
                $isJoined = true;
                $this->unattended($this->ours, function () use ($quay, $twin): void {
                    app(PartyBook::class)->merge(StrategyParty::query()->findOrFail($quay), StrategyParty::query()->findOrFail($twin), $this->owner, 'One firm');
                    app(JoinedParties::class)->follow(app(CompanyKnowledge::class)->of($this->ours), $twin);
                });
            }
        });
        $before = $rows();
        $write($this, $twin, $item);

        $this->assertTrue($isJoined);
        $this->assertGreaterThan($before, $rows());
        $this->assertSame([], $this->standingOn($twin));
    }

    #[Test]
    public function what_the_center_had_begun_of_the_one_that_went_is_kept_of_the_one_there_is(): void
    {
        [$quay, $twin] = $this->twoShops();
        $title = ['en' => 'Buy from them', 'ar' => 'الشراء منهم'];
        $sign = new Sign('confirmed_parties', 'supplier', 'supplier', 'buy', 'party:'.$twin, $title, $title, $title, partyId: $twin);
        $old = $this->unattended($this->ours, static fn (): StrategyParty => StrategyParty::query()->findOrFail($twin));
        $this->join($twin, $quay);

        $this->unattended($this->ours, function () use ($sign, $old, $quay): void {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            [, $one] = app(ChanceBook::class)->record($who, $sign, now()->toImmutable()->startOfDay());
            $this->assertSame([$quay, 'party:'.$quay], [(int) $one->party_id, $one->subject]);
            $this->assertSame(0, app(RivalsAtWork::class)->think($who, now()->addHour()->toDateTimeImmutable(), $old)['looked_at']);
        });
        $this->assertSame([], $this->standingOn($twin));

        // Whatever else was written late goes over in the turn of the day.
        $this->more($twin);
        $this->assertNotSame([], $this->standingOn($twin));
        $this->assertSame(['done', ['followed' => 1, 'left' => 0]], $this->takesItsTurn());
        $this->assertSame([], $this->standingOn($twin));
    }

    #[Test]
    public function every_row_that_goes_over_asks_for_what_it_asked_and_for_what_the_one_that_stays_asks(): void
    {
        [$quay, $twin] = $this->twoShops();
        [$place, $mention, $chance] = $this->more($twin);
        $this->unattended($this->ours, static function () use ($quay, $mention): void {
            StrategyParty::query()->findOrFail($quay)->update(['needs' => [P::FINANCE_VIEW_PROFIT]]);
            StrategyMention::query()->findOrFail($mention)->update(['needs' => [P::STRATEGY_VIEW_FINANCE]]);
        });
        $this->say('GET', "opportunities/{$chance}")->assertOk();
        $this->join($twin, $quay);

        $needs = $this->unattended($this->ours, static fn (): array => [StrategyPresencePlace::query()->findOrFail($place)->needs, StrategyMention::query()->findOrFail($mention)->needs, StrategyOpportunity::query()->findOrFail($chance)->needs, StrategyRival::query()->where('strategy_party_id', $quay)->sole()->needs]);
        $this->assertSame([[P::FINANCE_VIEW_PROFIT], [P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW_PROFIT], [P::FINANCE_VIEW_PROFIT], [P::FINANCE_VIEW_PROFIT]], $needs);
        $this->say('GET', "opportunities/{$chance}")->assertNotFound();
    }

    #[Test]
    public function a_find_names_the_number_of_its_party_to_whoever_may_read_that_party_and_to_nobody_else(): void
    {
        $quay = $this->named('Quay Goods');
        $this->unattended($this->ours, static fn (): bool => StrategyParty::query()->findOrFail($quay)->update(['needs' => [P::FINANCE_VIEW_PROFIT]]));
        $number = fn ($reader): mixed => $this->readingAs($reader, static fn (): mixed => LookView::find((new StrategyFind)->forceFill([
            'id' => 1, 'kind' => 'competitor', 'name' => 'Quay Goods', 'strength' => 'strong', 'closeness' => 'close', 'state' => 'suggested', 'strategy_party_id' => $quay, 'confidence' => ['level' => 'low', 'because' => [Said::of('strategy_rivals.fit.named_by_a_person')->toKept()]],
            'why' => [], 'against' => [], 'places' => [], 'found_on' => '2027-06-19', 'seen_on' => '2027-06-19',
        ]))['party_id']);

        $this->assertSame([$quay, null], [$number($this->owner), $number($this->insider)]);
    }

    /** @param  Closure(PartnerDesk, Knowledge, StrategyParty): mixed  $do */
    private function ofAPartner(int $party, Closure $do): mixed
    {
        return $this->unattended($this->ours, fn (): mixed => $do(app(PartnerDesk::class), app(CompanyKnowledge::class)->of($this->ours), StrategyParty::query()->findOrFail($party)));
    }

    /** @return array{string, array<string, int>} */
    private function takesItsTurn(): array
    {
        $told = $this->unattended($this->ours, fn () => app(FollowsWhoWasLeft::class)->take(new Turn($this->ours, Carbon::now()->toDateString(), now()->addMinutes(5)->toDateTimeImmutable())));

        return [$told->state, $told->counts];
    }

    private function chance(int $party, string $stage): int
    {
        return $this->unattended($this->ours, fn (): int => (int) StrategyOpportunity::query()->create([
            'legal_entity_id' => $this->ours->id, 'key' => Sign::keyOf((int) $this->ours->id, 'buy', 'party:'.$party), 'idea' => 'buy', 'subject' => 'party:'.$party, 'stage' => $stage, 'type' => 'supplier', 'scope' => 'supplier',
            'titled' => ['en' => 'Buy from them', 'ar' => 'الشراء منهم'], 'party_id' => $party, 'found_on' => '2027-06-10', 'last_seen_on' => '2027-06-10', 'confidence' => ['level' => 'unknown', 'because' => []],
        ])->id);
    }

    /** A site read by the reader's own recorder, which says a rating or a price and nothing of the terms. @return list<StrategyRivalChange> what is new */
    private function looks(int $party, string $address, string $day, ?string $rating = null, ?string $price = null): array
    {
        return $this->unattended($this->ours, function () use ($party, $address, $day, $rating, $price): array {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            $its = StrategyParty::query()->findOrFail($party);
            $recorder = app(RivalReading::class)->recorder($who, $its, $day, true, app(RivalBook::class)->follow($who, $its, $address, 'catalogue', StrategyRivalPage::SITE));
            $rating === null || $recorder->sighting(new SightingDraft('rating', $rating, null, $rating, '5', 200));
            $price === null || $recorder->price($recorder->item(new ItemDraft('product', 'Rose shampoo 250 ml', identifiers: ['gtin' => '6291041500213'])), new PriceDraft('list', Money::of($price, 'KWD')));

            return array_values(array_filter($recorder->finish(), static fn (StrategyRivalChange $one): bool => $one->kind !== 'item_new'));
        });
    }
}
