<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Rivals;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Domain\Strategy\Rivals\RivalsTold;
use App\Domain\Strategy\Standing;
use App\Jobs\Strategy\LookAtRivals;
use App\Models\LegalEntity;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyRivalPage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RivalsWorld;
use Tests\TestCase;

/** Who may see and change what about competitors, which company it belongs to, and what the shared pages are told. */
final class RivalDoorsTest extends TestCase
{
    use RefreshDatabase;
    use RivalsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'gtin' => '6291041500213', 'category' => 'Shampoo', 'price' => ['amount' => '2.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra']]]);
    }

    #[Test]
    public function what_a_company_knows_of_a_competitor_is_not_there_for_another(): void
    {
        [$quay, $item] = $this->seenTwice();
        $change = $this->say('GET', 'rival-changes')->json('data.0.id');

        foreach (["rivals/{$quay}", "rivals/{$quay}/items", "rivals/{$quay}/items/{$item}", "rivals/{$quay}/sightings", "rivals/{$quay}/pages", "rivals/{$quay}/evidence?of=item&id={$item}", "rival-changes/{$change}/effect", "rival-comparisons?rivals[]={$quay}"] as $where) {
            $this->say('GET', $where, company: $this->twoBooks)->assertNotFound();
        }

        foreach (['rivals', 'rival-changes', 'rival-outlooks', 'rival-matches', 'rival-responses'] as $list) {
            $this->say('GET', $list, company: $this->twoBooks)->assertOk()->assertJsonPath('data', []);
        }

        $this->say('POST', "rivals/{$quay}/items", ['seen_on' => '2027-06-15', 'kind' => 'product', 'name' => 'Another'], $this->twoBooks)->assertNotFound();
        $this->say('POST', 'rival-responses', ['change' => $change, 'chosen' => 'do_nothing', 'because' => 'Nothing', 'review_on' => '2027-07-15'], $this->twoBooks)->assertNotFound();
        $this->assertContains($this->say('GET', 'rivals', company: $this->theirs)->status(), [403, 404]);
    }

    #[Test]
    public function a_competitor_whose_name_or_site_another_party_has_is_told_with_that_one_beside_it(): void
    {
        $first = $this->named('Quay Beauty');
        $second = $this->named('Harbour Cosmetics', ['markets' => ['BH']]);
        $this->unattended($this->ours, static fn (): int => StrategyParty::query()->whereKey($second)->update(['name' => 'Quay Beauty']));

        $this->assertSame([['id' => $second, 'name' => 'Quay Beauty', 'domain' => null]], $this->say('GET', "rivals/{$first}")->assertOk()->json('data.may_be_the_same'));
    }

    #[Test]
    public function each_thing_takes_the_permission_that_is_named_for_it(): void
    {
        [$quay, $item] = $this->seenTwice();
        $looks = $this->userWith([P::STRATEGY_VIEW], [(int) $this->books['ours']->id]);
        $asks = fn (User $who, string $how, string $where, array $with = []) => $this->actingAs($who)->json($how, '/api/v1/strategy/companies/'.$this->ours->id.'/'.$where, $with);

        foreach (['rivals', "rivals/{$quay}", "rivals/{$quay}/items/{$item}", 'rival-comparisons', 'rival-comparisons/series?offers[]=offer.shampoo', 'rival-changes', 'rival-outlooks', 'rival-responses', 'rival-matches'] as $where) {
            $asks($looks, 'GET', $where)->assertOk();
        }

        foreach ([
            ['POST', 'rivals'], ['PATCH', "rivals/{$quay}"], ['POST', "rivals/{$quay}/decision"], ['POST', "rivals/{$quay}/reading"], ['POST', "rivals/{$quay}/items"], ['POST', "rivals/{$quay}/items/{$item}/prices"],
            ['POST', "rivals/{$quay}/sightings"], ['POST', "rivals/{$quay}/pages"], ['DELETE', "rivals/{$quay}/pages/1"], ['PUT', 'rival-matches'], ['POST', 'rival-outlooks/1/watch'], ['POST', 'rival-responses'], ['PATCH', 'rival-responses/1'],
        ] as [$how, $where]) {
            $asks($looks, $how, $where)->assertForbidden();
        }

        $asks($this->userWith([P::SALES_VIEW], [(int) $this->books['ours']->id]), 'GET', 'rivals')->assertForbidden();
    }

    #[Test]
    public function a_competitor_is_named_judged_joined_and_never_one_of_our_own(): void
    {
        $this->say('POST', 'rivals', ['name' => 'Rosalie Trading'])->assertStatus(422)->assertJsonPath('details.0.code', 'is_ours');
        $this->say('POST', 'rivals', ['name' => 'Quay Goods', 'address' => 'http://127.0.0.1/'])->assertStatus(422);
        $quay = $this->named('Quay Goods', ['address' => 'https://quay.example.test/', 'scope' => 'Shampoo in shops']);
        $twin = $this->named('Quay Goods Online');
        $item = $this->shows($twin, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);

        $this->say('PATCH', "rivals/{$quay}", ['kind' => 'direct'])->assertStatus(422);
        $this->say('PATCH', "rivals/{$quay}", ['kind' => 'direct', 'because' => 'Same shelf', 'tax' => 'included'])->assertOk()
            ->assertJsonPath('data.kind.value', 'direct')->assertJsonPath('data.kind.said_by', $this->insider->name)->assertJsonPath('data.tax', 'included');
        $this->say('POST', "rivals/{$twin}/decision", ['decision' => 'merge', 'because' => 'One shop'])->assertStatus(422);
        $this->say('POST', "rivals/{$twin}/decision", ['decision' => 'merge', 'because' => 'One shop', 'into' => $quay])->assertOk()->assertJsonPath('data.id', $quay)->assertJsonPath('data.items', 1);
        $this->say('GET', "rivals/{$quay}/items/{$item}")->assertOk();
        $this->say('GET', 'rivals')->assertJsonCount(1, 'data')->assertJsonPath('data.0.pages', 1);
        $this->say('POST', "rivals/{$quay}/decision", ['decision' => 'reject', 'because' => 'They closed'])->assertOk()->assertJsonPath('data.state.value', 'rejected');
        $this->say('POST', "rivals/{$quay}/reading")->assertStatus(422)->assertJsonPath('details.0.code', 'nobody_follows_them');
    }

    #[Test]
    public function what_kind_of_competitor_somebody_is_follows_from_what_both_sell_and_where(): void
    {
        [$quay] = $this->seenTwice();
        $far = $this->named('Dune Care', ['markets' => ['FR']]);
        $this->shows($far, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $empty = $this->named('Palm Shop');
        $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));

        $kinds = array_column($this->say('GET', 'rivals')->assertOk()->json('data'), null, 'id');
        $this->assertSame(['direct', 'aspirational', null], array_map(static fn (int $one): ?string => $kinds[$one]['kind']['value'], [$quay, $far, $empty]));
        $this->assertSame('strategy_rivals.fit.because.nothing_to_compare', $kinds[$empty]['kind']['because'][0]['key']);
        // Known are the catalogue, the market and the price: 35, 25 and 15 of 100. The price is 25 percent away.
        $this->assertSame(['75', '95'], array_map(static fn (?string $one): string => (string) (int) $one, [$kinds[$quay]['fit']['coverage'], $kinds[$quay]['fit']['value']]));
    }

    #[Test]
    public function the_directory_is_cut_by_country_and_by_the_size_somebody_chose(): void
    {
        $this->named('Quay Goods');
        $this->named('Dune Care');
        $this->named('Cape Store', ['markets' => ['AE']]);

        $this->say('GET', 'rivals?country=AE')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Cape Store');
        $this->say('GET', 'rivals?per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.per_page', 2);
        $this->say('GET', 'rivals?per_page=5000')->assertStatus(422);
    }

    #[Test]
    public function whoever_sees_a_price_sees_the_item_and_each_side_says_when_it_was_last_seen(): void
    {
        $quay = $this->named('Quay Goods');
        $soap = $this->shows($quay, '2027-04-10', ['name' => 'Rose shampoo 250 ml']);
        $this->shows($quay, '2027-04-10', ['name' => 'Glow box']);
        $sides = fn (): array => array_column(array_slice($this->say('GET', "rivals/{$quay}")->assertOk()->json('data.dimensions'), 0, 2), null, 'value');

        $this->assertSame([2, 0], [$sides()['product']['count'], $sides()['price']['count']]);
        $this->assertNotNull($sides()['price']['why_none']);

        $this->asks($quay, $soap, '2027-06-12', '1.900')->assertCreated();

        $this->assertSame([1, '2027-06-12', null], [$sides()['price']['count'], $sides()['price']['last_seen_on'], $sides()['price']['why_none']]);
        $this->say('GET', "rivals/{$quay}/items/{$soap}")->assertOk()->assertJsonPath('data.first_seen_on', '2027-04-10')->assertJsonPath('data.last_seen_on', '2027-06-12');
    }

    #[Test]
    public function a_reading_is_queued_for_a_followed_page_only(): void
    {
        Queue::fake();
        $quay = $this->named('Quay Goods');
        $this->say('POST', "rivals/{$quay}/reading")->assertStatus(422)->assertJsonPath('details.0.code', 'no_page_to_read');
        $page = $this->say('POST', "rivals/{$quay}/pages", ['address' => 'https://quay.example.test/offers', 'kind' => 'offers'])->assertCreated()->json('data.id');
        $this->say('POST', "rivals/{$quay}/reading")->assertStatus(202);
        Queue::assertPushed(LookAtRivals::class, 1);
        $this->say('DELETE', "rivals/{$quay}/pages/{$page}")->assertNoContent();
        $this->say('GET', "rivals/{$quay}/pages")->assertJsonPath('data.0.is_followed', false);
    }

    #[Test]
    public function the_shared_pages_are_told_what_is_known_and_what_is_not(): void
    {
        $told = app(RivalsTold::class);
        $days = DateRange::of(CarbonImmutable::parse('2027-06-01'), CarbonImmutable::parse('2027-06-15'));
        $in = fn (\Closure $ask): mixed => $this->readingAs($this->insider, fn (): mixed => $this->unattended($this->ours, $ask));
        $who = $this->unattended($this->ours, fn () => app(CompanyKnowledge::class)->of($this->ours));
        $this->assertSame('unknown', $in(fn () => $told->cards(new TowerAsk($who, $this->insider, $days)))[0]->state);
        $this->assertNull($in(fn () => $told->part(new BriefAsk($who, $days))));

        [$quay, $item] = $this->seenTwice();
        $part = $in(fn () => $told->part(new BriefAsk($who, $days)));
        $this->assertSame(['high', '2027-06-14'], [$part->facts[0]->severity, $part->facts[0]->on]);
        $this->assertSame(['rivals.match'], array_map(static fn ($one): string => $one->kind, $in(fn () => $told->waiting($this->ours, $this->insider, new PutOff))));
        $this->assertSame([['competitor', $quay], ['item', $item]], [
            ...array_map(static fn ($one): array => [$one->kind, $one->id], $in(fn () => $told->find($this->ours, $this->insider, 'Quay', 5))),
            ...array_map(static fn ($one): array => [$one->kind, $one->id], $in(fn () => $told->find($this->ours, $this->insider, 'rose', 5))),
        ]);
        $this->say('GET', "rivals/{$quay}/items?beside_ours=0")->assertOk()->assertJsonCount(0, 'data');
        $this->say('GET', "rivals/{$quay}/items?beside_ours=1&offers=0")->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('1', $in(fn () => $told->row($this->ours, $this->insider))->facts[0]->value);
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyParty::query()->count()));
    }

    #[Test]
    public function that_nothing_changed_is_told_only_of_days_in_which_every_page_was_read(): void
    {
        $told = app(RivalsTold::class);
        $who = $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'gtin' => '6291041500213']]);
        $in = fn (\Closure $ask): mixed => $this->readingAs($this->insider, fn (): mixed => $this->unattended($this->ours, $ask));
        $days = DateRange::of(CarbonImmutable::parse('2027-05-17'), CarbonImmutable::parse('2027-06-15'));
        $card = fn () => $in(fn () => $told->cards(new TowerAsk($who, $this->insider, $days)))[0];
        $fact = fn () => $in(fn () => $told->row($this->ours, $this->insider))->facts[1];
        $quay = $this->named('Quay Goods');
        $page = fn (string $path, array $with) => $this->unattended($this->ours, fn () => StrategyRivalPage::query()->forceCreate([
            'legal_entity_id' => $this->ours->id, 'strategy_party_id' => $quay, 'address' => 'https://quay.example.test/'.$path, 'address_digest' => hash('sha256', $path), 'kind' => 'catalogue', 'found_by' => 'person', 'needs' => [], 'created_at' => '2027-01-01 08:00:00', ...$with,
        ]));

        $old = $page('a', ['state' => 'blocked', 'read_at' => '2027-04-16 08:00:00']);
        $this->assertSame(['unknown', 'strategy_rivals.tower.not_read_in_these_days', null, '2027-04-16', '0'], [$card()->state, $card()->said->key, $card()->count, $card()->asOf, $card()->coverage]);
        $this->assertSame([null, 'strategy_rivals.tower.not_read_in_these_days'], [$fact()->value, $fact()->whyNone->key]);

        $page('b', ['state' => 'read', 'read_at' => '2027-06-14 08:00:00']);
        $this->assertSame(['unknown', 'strategy_rivals.tower.not_all_read', '50'], [$card()->state, $card()->said->key, $card()->coverage]);

        $this->unattended($this->ours, static fn () => $old->update(['state' => 'unchanged', 'read_at' => '2027-06-14 09:00:00']));
        $this->assertSame(['good', 0, '100', '0'], [$card()->state, $card()->count, $card()->coverage, $fact()->value]);

        // What a person wrote down weighs whether a page was read or not.
        $this->unattended($this->ours, static fn () => StrategyRivalPage::query()->update(['read_at' => null, 'state' => null]));
        $item = $this->shows($quay, '2027-06-01', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-06-01', '2.000');
        $this->asks($quay, $item, '2027-06-14', '1.500');
        $this->assertSame(['watch', 1, '1'], [$card()->state, $card()->count, $fact()->value]);
    }

    #[Test]
    public function what_stands_beside_theirs_is_named_to_whoever_may_read_of_our_offer_today(): void
    {
        $offer = ['name' => 'Rose shampoo 250 ml', 'gtin' => '6291041500213', 'price' => ['amount' => '2.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra']];
        $this->weSell($this->ours, ['offer.shampoo' => $offer]);
        [$quay, $item] = $this->seenTwice();
        $change = $this->say('GET', 'rival-changes?dimension=price')->json('data.0.id');
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.shampoo', 'item' => $item, 'verdict' => 'exact'])->assertOk();
        $this->say('GET', "rival-changes/{$change}/effect")->assertJsonPath('data.offer.name', 'Rose shampoo 250 ml');
        $answer = $this->say('POST', 'rival-responses', ['change' => $change, 'chosen' => 'do_nothing', 'because' => 'Small', 'review_on' => '2027-07-15'])->assertCreated()->json('data.id');

        // The same offer rests on something from now on that the reader may not see.
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [
            Section::OFFERS => [new Statement('offer.shampoo', ['name' => 'Rose shampoo 250 ml, clinic line'] + $offer, Standing::OWNER_STATED, needs: [P::LEGAL_VIEW])],
        ], $this->owner));

        $told = $this->say('GET', "rival-changes/{$change}/effect")->assertOk()->assertJsonPath('meta.withheld', true)->assertJsonPath('data.why_none.key', 'strategy_rivals.effect.beside_one_not_shown')->assertJsonPath('data.position', null);
        $this->assertStringNotContainsString('0.800', $told->getContent());
        $this->say('GET', 'rival-matches')->assertOk()->assertJsonCount(0, 'data');
        $this->say('GET', "rivals/{$quay}/items/{$item}")->assertOk()->assertJsonCount(0, 'data.matches');
        $this->say('GET', "rival-responses/{$answer}")->assertOk()->assertJsonPath('data.effect_is_withheld', true)->assertJsonMissingPath('data.effect');
        $waits = fn (User $reader): array => $this->readingAs($reader, fn () => $this->unattended($this->ours, fn (): array => array_map(static fn ($one): string => $one->kind, app(RivalsTold::class)->waiting($this->ours, $reader, new PutOff))));
        $this->assertSame([], $waits($this->insider));

        // Whoever may read it sees the name of today, and that the match was decided about something else.
        $this->assertSame(['rivals.match'], $waits($this->owner));
        $this->actingAs($this->owner)->getJson('/api/v1/strategy/companies/'.$this->ours->id.'/rival-matches')->assertOk()
            ->assertJsonPath('data.0.offer_name', 'Rose shampoo 250 ml, clinic line')->assertJsonPath('data.0.look_again.key', 'strategy_rivals.match.look_again');
        $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours), now()->addMinute()->toDateTimeImmutable()));
        $this->assertSame([P::LEGAL_VIEW], $this->unattended($this->ours, static fn () => StrategyItemMatch::query()->whateverItNeeds()->sole()->needs));
    }

    /** @return array{int, int} */
    private function seenTwice(?LegalEntity $company = null): array
    {
        $quay = $this->named('Quay Goods', company: $company);
        $item = $this->shows($quay, '2027-06-01', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']], $company);
        $this->asks($quay, $item, '2027-06-01', '2.000', company: $company);
        $this->asks($quay, $item, '2027-06-14', '1.500', company: $company);

        return [$quay, $item];
    }
}
