<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Registers\AssetScout;
use App\Domain\Strategy\Profile\Registers\RegisterDesk;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\SaysWhoWeAre;
use Tests\TestCase;

/** The books, a person and a page each say their own, none ends what another says, and nobody learns by asking what they may not see. */
final class WhoseWordItIsTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use SaysWhoWeAre;

    private User $blind;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS, P::STRATEGY_VIEW_FINANCE, P::SALES_VIEW]);
        $this->blind = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_MANAGE_PROFILE], [$this->books['ours']->id]);
    }

    #[Test]
    public function what_a_person_writes_over_a_row_of_the_books_is_their_word(): void
    {
        $this->sell(['Night cream', 'Day cream', 'Soap']);
        $this->askTheBooks();
        [$offers, $brand] = $this->unattended($this->ours, static fn (): array => [StrategyOffer::query()->whateverItNeeds()->pluck('id', 'name')->all(), (int) StrategyBrand::query()->whateverItNeeds()->value('id')]);
        $this->unattended($this->ours, function (): void {
            foreach ([StrategyBrand::class, StrategyOffer::class] as $of) {
                $of::query()->whateverItNeeds()->get()->each(fn ($row) => app(RegisterDesk::class)->decide($row, 'confirm', $this->insider));
            }
        });
        $said = fn (string $section): array => array_column(array_map(static fn ($one): array => [$one->value['name'], $one->standing], $this->working()[$section]), 1, 0);
        self::assertSame(['Dune Rose' => 'verified_internal'], $said('brands'));

        $this->go('PATCH', "offers/{$offers['Night cream']}", ['name' => 'Miracle serum', 'features' => ['cures eczema']])->assertOk()->assertJsonPath('data.origin', 'person')->assertJsonPath('data.is_in_the_books', true);
        $this->go('PATCH', "offers/{$offers['Day cream']}", ['features' => ['for the day']])->assertOk();
        $this->go('PATCH', "offers/{$offers['Soap']}", ['note' => 'Ask Sara', 'is_public' => true])->assertOk()->assertJsonPath('data.origin', 'books');
        $this->go('PATCH', "brands/{$brand}", ['name' => 'Another Brand'])->assertOk();

        self::assertEquals(['Miracle serum' => 'owner_stated', 'Day cream' => 'owner_stated', 'Soap' => 'verified_internal'], $said('offers'));
        self::assertSame(['Another Brand' => 'owner_stated'], $said('brands'));
        self::assertContains('statement', array_column($this->go('GET', "offers/{$offers['Night cream']}")->json('data.evidence.rows'), 'kind'));

        // Read again, the books find it by its number and leave their word where they put it.
        $this->askTheBooks();
        self::assertSame(['Another Brand' => 'owner_stated'], $said('brands'));
    }

    #[Test]
    public function a_word_stands_beside_what_the_books_offered_until_somebody_who_sees_both_decides(): void
    {
        $country = $this->theBooksSay('identity', 'country', 'KW')[0];
        $costs = $this->theBooksSay('operations', 'operation:costs', ['kind' => 'costs', 'figures' => [['metric' => 'cost_of_sales', 'value' => '900000.000', 'currency' => 'KWD']]], needs: [P::STRATEGY_VIEW_FINANCE])[0];

        $this->go('POST', 'facts', ['section' => 'identity', 'key' => 'country', 'value' => 'SA'], $this->blind)->assertCreated();
        $this->go('POST', 'facts', ['section' => 'operations', 'value' => ['kind' => 'costs', 'text' => 'Almost nothing']], $this->blind)->assertCreated();

        self::assertSame([2, 1], [$this->go('GET', 'facts?state=conflicts')->json('meta.conflicts'), $this->go('GET', 'facts?state=conflicts', [], $this->blind)->json('meta.conflicts')]);
        $states = fn (): array => $this->unattended($this->ours, static fn (): array => StrategyProfileFact::query()->whateverItNeeds()->whereKey([$country->id, $costs->id])->orderBy('id')->get()->map(static fn ($one): array => [$one->state, $one->decided_by])->all());
        self::assertSame([['proposed', null], ['proposed', null]], $states());
        self::assertSame(['conflicting', 'conflicting'], [$this->working()['identity'][0]->standing, $this->working()['operations'][0]->standing]);
        self::assertSame('known', $this->theBooksSay('identity', 'country', 'KW')[1]);

        // They decide on the one they see, and what they may not see goes on waiting for somebody else.
        $this->go('POST', 'facts/decisions', ['decisions' => [['id' => $country->id, 'is_so' => true]]], $this->blind)->assertOk();
        self::assertSame(['confirmed', 'proposed'], array_column($states(), 0));
        self::assertSame(['KW', 'verified_internal'], [$this->working()['identity'][0]->value, $this->working()['identity'][0]->standing]);
    }

    #[Test]
    public function whoever_may_not_read_limits_is_told_the_same_whatever_they_say_of_them(): void
    {
        $held = $this->go('POST', 'facts', ['section' => 'limits', 'value' => ['kind' => 'budget', 'amount' => '73500', 'currency' => 'KWD']])->assertCreated()->json('data.id');

        foreach (['70000', '73500'] as $amount) {
            foreach ([[], ['instead_of' => $held]] as $more) {
                $this->go('POST', 'facts', ['section' => 'limits', 'value' => ['kind' => 'budget', 'amount' => $amount, 'currency' => 'KWD'], ...$more], $this->blind)->assertUnprocessable()->assertJsonPath('problems', ['holds_out_of_sight']);
            }
        }

        $table = "Section,Kind,Amount,Currency\nlimits,budget,70000,KWD\nlimits,budget,73500,KWD\nlimits,budget,75000,KWD\nlimits,working_capital,100,KWD\n";
        $told = $this->bring('statements', $table, $this->blind)->assertCreated();
        self::assertSame([['withheld', null], ['withheld', null], ['withheld', null], ['new', null]], array_map(static fn (array $row): array => [$row['state'], $row['known_id']], $told->json('data.rows')));
        self::assertEquals(['new' => 1, 'known' => 0, 'differs' => 0, 'problem' => 0, 'withheld' => 3], $told->json('data.counts'));
        $this->go('POST', 'evidence-imports/'.$told->json('data.id').'/take', [], $this->blind)->assertOk()->assertJsonPath('data.counts', ['new' => 1, 'left' => 3, 'known' => 0]);

        // And a table with limits tells them to nobody but whoever brought it and whoever may read them.
        $mine = $this->bring('statements', "Section,Kind,Amount,Currency\nlimits,capacity,73501,KWD\n")->assertCreated()->assertJsonPath('data.rows.0.said.amount', '73501')->json('data.id');
        self::assertStringNotContainsString('73501', (string) $this->go('GET', "evidence-imports/{$mine}", [], $this->blind)->assertOk()->assertJsonPath('data.rows.0.state', 'withheld')->getContent());
    }

    #[Test]
    public function what_waits_out_of_sight_is_told_as_out_of_sight_and_not_as_what_it_is(): void
    {
        $this->sell(['Night cream', 'Day cream', 'Soap']);
        $this->askTheBooks();
        $this->go('POST', 'offers', ['kind' => 'product', 'name' => 'Night cream'], $this->blind)->assertUnprocessable()->assertJsonPath('problems', ['holds_out_of_sight']);
        $this->go('POST', 'brands', ['name' => 'Dune Rose'], $this->blind)->assertUnprocessable()->assertJsonPath('problems', ['holds_out_of_sight']);
        $rows = $this->bring('offers', "Product,SKU\nNight cream,\nNight cream,C-0\nSomething else,C-0\nHand cream,HC-1\n", $this->blind)->assertCreated()->json('data.rows');
        self::assertSame([['withheld', null], ['withheld', null], ['withheld', null], ['new', null]], array_map(static fn (array $row): array => [$row['state'], $row['known_id']], $rows));
    }

    #[Test]
    public function a_page_of_ours_that_shows_the_price_we_said_agrees_with_it(): void
    {
        $offer = $this->go('POST', 'offers', ['kind' => 'product', 'name' => 'Night cream'])->json('data.id');
        $price = $this->go('POST', "offers/{$offer}/prices", ['price' => '14.000', 'currency' => 'KWD', 'country' => 'KW', 'per' => 'jar'])->assertCreated()->json('data.id');
        $asset = (int) $this->go('POST', 'assets', ['address' => 'https://rosalie.example.test/night-cream', 'kind' => 'product_page', 'strategy_offer_id' => $offer, 'country' => 'KW'])->assertCreated()->json('data.id');
        $this->web(['rosalie.example.test/night-cream' => ['body' => '<title>Night cream</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Night cream","offers":{"@type":"Offer","price":"14.000","priceCurrency":"KWD"}}</script><p>A cream for the night, for dry and tired skin.</p>']]);
        $this->unattended($this->ours, fn (): array => app(AssetScout::class)->look(app(CompanyKnowledge::class)->of($this->ours), StrategyAsset::query()->findOrFail($asset), BoundedAllowance::forPages(10)));

        self::assertSame(0, $this->go('GET', 'facts?state=conflicts')->json('meta.conflicts'));
        $published = $this->working()['offers'][0]->value['published'];
        self::assertSame([1, '14', 'jar', 'owner_stated'], [count($published), $published[0]['price'], $published[0]['per'], $published[0]['standing']]);

        // The page it stands on can be named afterwards, though the price is the same.
        $this->go('POST', "offers/{$offer}/prices", ['price' => '14.000', 'currency' => 'KWD', 'country' => 'KW', 'per' => 'jar', 'address' => 'https://rosalie.example.test/night-cream', 'instead_of' => $price])->assertCreated();
    }

    #[Test]
    public function newer_figures_somebody_turned_down_are_asked_again_after_a_season(): void
    {
        $stock = fn (string $on, string $value): array => $this->theBooksSay('operations', 'operation:stock', ['kind' => 'stock', 'figures' => [['metric' => 'inventory_value', 'value' => $value]], 'as_of' => $on], $on);
        $this->decide($stock('2027-01-04', '1000')[0], true);
        self::assertSame('known', $stock('2027-03-01', '2000')[1]);

        [$offered, $how] = $stock('2027-06-07', '2000');
        self::assertSame('new', $how);
        $this->decide($offered, false);
        self::assertSame(['turned_down', 'turned_down', 'turned_down'], [$stock('2027-06-14', '2000')[1], $stock('2027-06-21', '2001')[1], $stock('2027-12-06', '2000')[1]]);
        self::assertSame('new', $stock('2027-12-06', '3000')[1]);
    }

    #[Test]
    public function an_answer_after_nobody_knows_has_a_place_of_its_own(): void
    {
        $none = $this->go('POST', 'facts', ['section' => 'segments', 'is_unknown' => true])->assertCreated()->json('data');
        $this->go('POST', 'facts', ['section' => 'segments', 'key' => $none['key'], 'instead_of' => $none['id'], 'value' => ['kind' => 'consumer', 'name' => 'Mothers']])->assertCreated();
        self::assertSame(['superseded', ['Mothers']], [$this->go('GET', "facts/{$none['id']}")->json('data.state'), array_column(array_column($this->go('GET', 'facts?state=confirmed')->json('data'), 'value'), 'name')]);
        $this->go('POST', 'facts', ['section' => 'segments', 'value' => ['kind' => 'business', 'name' => 'Pharmacies']])->assertCreated();

        self::assertEqualsCanonicalizing(['Mothers', 'Pharmacies'], array_column(array_column($this->go('GET', 'facts?state=confirmed')->json('data'), 'value'), 'name'));
    }
}
