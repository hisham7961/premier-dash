<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Rivals;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\HearsOfRivals;
use App\Domain\Strategy\Rivals\ReadsRivalsDaily;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Jobs\Strategy\LookAtRivals;
use App\Jobs\Strategy\TakeInAPublicPage;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalSighting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\RivalsWorld;
use Tests\TestCase;

/** What is read from the public pages of a competitor, day after day, over sites that are invented. */
final class ReadingRivalsTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use RivalsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES]);
        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'category' => 'Shampoo', 'gtin' => '6291041500213']]);
    }

    #[Test]
    public function the_pages_of_a_competitor_are_followed_and_a_change_is_seen_on_the_next_day(): void
    {
        $this->travelTo('2027-06-14 06:00:00');
        $this->web([
            'quay.example.test/' => ['body' => '<html><body><h1>Quay Goods</h1><a href="/products/rose">Rose shampoo</a><a href="/careers">Careers</a></body></html>'],
            'quay.example.test/products/rose' => ['body' => $this->product('2.000')],
        ]);
        $quay = $this->named('Quay Goods', ['address' => 'https://quay.example.test/']);
        $this->look();

        [$item] = $this->unattended($this->ours, static fn (): array => StrategyRivalItem::query()->get()->all());
        $this->assertSame(['Rose shampoo 250 ml', 'volume', '6291041500213'], [$item->name, $item->measure_kind, $item->identifiers['gtin']]);
        $this->assertSame(['2.000000', 'KWD', '2027-06-14'], $this->unattended($this->ours, static fn (): array => [($one = StrategyRivalPrice::query()->sole())->amount, $one->currency, $one->seen_on->toDateString()]));
        // What they had on the first day is no news of that day.
        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyRivalChange::query()->count()));
        $this->say('GET', "rivals/{$quay}/evidence?of=item&id={$item->id}")->assertOk()->assertJsonPath('data.rows.0.address', 'https://quay.example.test/products/rose');

        $this->travelTo('2027-06-15 06:00:00');
        $this->web([
            'quay.example.test/' => ['body' => '<html><body><h1>Quay Goods</h1><a href="/products/rose">Rose shampoo</a></body></html>'],
            'quay.example.test/products/rose' => ['body' => $this->product('1.600', 'OutOfStock')],
        ]);
        $this->look();

        $changes = $this->say('GET', 'rival-changes?rival='.$quay)->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['price_down', 'availability'], array_column($changes, 'kind'));
        $this->say('GET', "rivals/{$quay}/items/{$item->id}")->assertOk()->assertJsonCount(2, 'data.history')->assertJsonPath('data.prices.list.amount.amount', '1.600')->assertJsonPath('data.matches.0.verdict.value', 'exact');
    }

    #[Test]
    public function a_page_that_is_gone_is_said_to_be_and_one_that_is_kept_from_us_is_not_taken_for_gone(): void
    {
        $this->travelTo('2027-06-14 06:00:00');
        $this->web(['quay.example.test/products/rose' => ['body' => $this->product('2.000')], 'quay.example.test/products/lily' => ['body' => str_replace(['Rose', '6291041500213'], ['Lily', '4006381333931'], $this->product('3.000'))]]);
        $quay = $this->named('Quay Goods');
        // Somebody wrote it down before its page was followed. It is the same article, and it can be gone as well.
        $this->shows($quay, '2027-06-13', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);

        foreach (['rose', 'lily'] as $one) {
            $this->say('POST', "rivals/{$quay}/pages", ['address' => "https://quay.example.test/products/{$one}", 'kind' => 'product'])->assertCreated();
        }

        $this->look();
        $this->travelTo('2027-06-15 06:00:00');
        $this->web(['quay.example.test/products/rose' => ['status' => 410], 'quay.example.test/products/lily' => ['status' => 403]]);
        $this->look();

        $gone = $this->unattended($this->ours, static fn (): array => StrategyRivalItem::query()->orderBy('name')->get()->mapWithKeys(static fn ($one): array => [$one->name => $one->gone_since?->toDateString()])->all());
        $this->assertSame(['Lily shampoo 250 ml' => null, 'Rose shampoo 250 ml' => '2027-06-15'], $gone);
        $page = $this->say('GET', "rivals/{$quay}/pages?kind=product")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['gone', 'blocked'], array_column(array_column($page, 'state'), 'value'));
        $this->assertNotNull($page[0]['reason']['text']);
    }

    #[Test]
    public function a_price_a_page_gives_for_each_user_is_kept_as_the_price_of_one(): void
    {
        $this->travelTo('2027-06-14 06:00:00');
        $this->web(['quay.example.test/pricing' => ['body' => '<html><body><main><h1>Pricing</h1><p>Every plan can be left at the end of a month, and a team can be made larger or smaller at any time. Help by mail is part of all of them.</p><table><tr><th>Plan</th><th>Price per user / month</th></tr><tr><td>Team</td><td>5.000 KWD</td></tr></table></main></body></html>']]);
        $quay = $this->named('Quay Goods');
        $this->say('POST', "rivals/{$quay}/pages", ['address' => 'https://quay.example.test/pricing', 'kind' => 'plans'])->assertCreated();
        $this->look();

        $plan = $this->say('GET', "rivals/{$quay}/items?kind=plan")->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame(['Team', 'month', 'seats', '1 seats'], [$plan['name'], $plan['period']['value'], $plan['size']['kind'], $plan['size']['said']['text']]);
    }

    #[Test]
    public function a_page_somebody_else_read_goes_into_the_history_of_the_competitor_whose_it_is(): void
    {
        $this->travelTo('2027-06-14 06:00:00');
        $this->web(['quay.example.test/products/rose' => ['body' => $this->product('2.000')], 'dune.example.test/products/rose' => ['body' => $this->product('9.000')]]);
        $this->named('Quay Goods', ['address' => 'https://quay.example.test/']);
        $theirs = $this->readPage('https://quay.example.test/products/rose')->version;
        $others = $this->readPage('https://dune.example.test/products/rose')->version;
        $hears = app(HearsOfRivals::class);

        foreach ([$theirs, $others] as $version) {
            $this->unattended($this->ours, fn () => $hears->changed($this->ours, new Change(Change::PUBLIC, CarbonImmutable::now(), 'research_page_versions', (int) $version?->id)));
        }

        $this->assertSame(['2.000000'], $this->unattended($this->ours, static fn (): array => StrategyRivalPrice::query()->pluck('amount')->all()));
        $this->assertSame(0, $this->unattended($this->twoBooks, static fn (): int => StrategyRivalPrice::query()->count()));
    }

    #[Test]
    public function what_is_heard_only_queues_work_and_what_was_heard_of_something_else_queues_none(): void
    {
        Queue::fake();
        $hears = app(HearsOfRivals::class);
        $hears->changed($this->ours, new Change(Change::PROFILE, CarbonImmutable::now()));
        $hears->changed($this->ours, new Change(Change::PUBLIC, CarbonImmutable::now(), 'research_page_versions', 5));
        $hears->changed($this->ours, new Change(Change::PUBLIC, CarbonImmutable::now(), 'legal_rules', 5));
        $hears->changed($this->ours, new Change(Change::SYNC, CarbonImmutable::now()));

        Queue::assertPushed(LookAtRivals::class, 1);
        Queue::assertPushed(TakeInAPublicPage::class, 1);
    }

    #[Test]
    public function a_turn_is_due_once_a_day_where_somebody_is_followed_and_tells_what_it_did(): void
    {
        $turn = app(ReadsRivalsDaily::class);
        $at = CarbonImmutable::parse('2027-06-14 05:00');
        $this->assertNull($this->unattended($this->ours, fn (): ?string => $turn->dueSlot($this->ours, $at)));

        $this->web(['quay.example.test/' => ['body' => '<html><body><h1>Quay Goods</h1></body></html>']]);
        $this->named('Quay Goods', ['address' => 'https://quay.example.test/']);
        $this->assertSame('2027-06-14', $this->unattended($this->ours, fn (): ?string => $turn->dueSlot($this->ours, $at)));
        $told = $this->unattended($this->ours, fn () => $turn->take(new Turn($this->ours, '2027-06-14', CarbonImmutable::now()->addMinutes(5), 1)));
        $this->assertSame(['done', 1, 1], [$told->state, $told->counts['looked_at'], $told->counts['pages']]);
        $this->assertNull($this->unattended($this->ours, static fn (): ?string => StrategyRivalPage::query()->sole()->reason));
    }

    #[Test]
    public function a_figure_about_their_business_is_only_ever_their_own_claim(): void
    {
        $quay = $this->named('Quay Goods');
        $claim = ['seen_on' => now()->toDateString(), 'kind' => 'claim', 'value' => 'We serve 10,000 customers'];

        $this->say('POST', "rivals/{$quay}/sightings", $claim + ['topic' => 'customers'])->assertStatus(422);
        $this->say('POST', "rivals/{$quay}/sightings", $claim + ['address' => 'https://quay.example.test/about'])->assertStatus(422);
        $this->say('POST', "rivals/{$quay}/sightings", ['kind' => 'announcement'] + $claim + ['topic' => 'revenue'])->assertStatus(422);
        $this->say('POST', "rivals/{$quay}/sightings", $claim + ['topic' => 'customers', 'address' => 'https://quay.example.test/about'])->assertCreated()
            ->assertJsonPath('data.is_a_claim', true)->assertJsonPath('data.claim_note.key', 'strategy_rivals.their_claim')->assertJsonPath('data.dimension', 'claims');

        $this->expectExceptionMessage('claims_are_theirs');
        $this->unattended($this->ours, static fn () => StrategyRivalSighting::query()->sole()->update(['nature' => 'statement']));
    }

    private function look(): void
    {
        $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->read(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));
    }

    private function product(string $price, string $availability = 'InStock'): string
    {
        return '<html><head><title>Rose shampoo 250 ml</title><script type="application/ld+json">'.json_encode([
            '@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Rose shampoo 250 ml', 'gtin13' => '6291041500213', 'brand' => ['@type' => 'Brand', 'name' => 'Rosalie'],
            'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'KWD', 'availability' => 'https://schema.org/'.$availability],
        ]).'</script></head><body><h1>Rose shampoo 250 ml</h1><p>Washes hair.</p></body></html>';
    }
}
