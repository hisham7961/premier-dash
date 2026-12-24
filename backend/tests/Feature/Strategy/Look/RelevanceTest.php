<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Look;

use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategyFind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\TestCase;

/** Whether somebody fits is told by what a company does, and not by the words the two have in common. */
final class RelevanceTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function the_same_words_find_other_peers_for_a_shop_for_a_host_and_for_an_app(): void
    {
        $this->threeSitesOfTheSameName();
        $everywhere = ['https://beauty.example.test/', 'https://hosting.example.test/', 'https://training.example.test/'];
        $this->searchFinds(['' => $everywhere]);
        $kuwait = [self::said('market:1', ['country' => 'KW', 'state' => 'present'])];
        $company = static fn (string $activity, array $offers, string $kind): array => [
            Section::ACTIVITIES => [self::said('activity:1', ['name' => $activity])], Section::BRANDS => [self::said('brand:1', ['name' => 'Bloom', 'role' => 'owner'])],
            Section::OFFERS => array_map(static fn (string $one, int $at): object => self::said('offer:'.$at, ['name' => $one, 'kind' => $kind]), $offers, array_keys($offers)),
            Section::MARKETS => $kuwait, Section::GOALS => [self::said('goal:1', ['name' => 'Growth'], isPublic: false)],
        ];
        $asked = new Aim('competitor', words: ['Bloom'], languages: ['en']);
        $peers = [];

        foreach ([[$this->ours, $company('Cosmetics', ['Lipstick', 'Face cream'], 'product')], [$this->twoBooks, $company('Web hosting', ['Cloud server', 'Domain names'], 'plan')], [$this->ownBooks, $company('Fitness app', ['Workout plan', 'Meal plan'], 'plan')]] as $at => [$one, $profile]) {
            $this->profile($one, $profile);
            $this->look($one, $asked);
            $finds = $this->finds($one);
            $this->assertCount(3, $finds, 'What does not fit is kept as set aside, so that nobody wonders where it went.');
            $peers[$at] = array_keys(array_filter($finds, static fn (StrategyFind $find): bool => $find->strength !== StrategyFind::SET_ASIDE));
        }

        $this->assertSame([['beauty.example.test'], ['hosting.example.test'], ['training.example.test']], $peers);
    }

    #[Test]
    public function a_fit_says_what_speaks_for_it_and_what_against_and_how_much_is_known(): void
    {
        $this->threeSitesOfTheSameName();
        $this->searchFinds(['' => ['https://beauty.example.test/', 'https://hosting.example.test/']]);
        $this->profile($this->ours, self::aShop());
        $this->look($this->ours, new Aim('competitor', words: ['Bloom']));
        ['beauty.example.test' => $shop, 'hosting.example.test' => $host] = $this->finds($this->ours);

        // 3 of 3 for the activity, 80 of 100 at 3 for two offers, 2 for the way of selling, 2 for the role, 2 for the place, 1 for the price: 100 * (3 + 2.4 + 2 + 2 + 2 + 1) / 13.
        $this->assertSame(['strong', '95.38', 'direct'], [$shop->strength, $this->unattended($this->ours, fn () => rtrim((string) $shop->relevance, '0')), $shop->closeness]);
        $this->assertSame('81.25', rtrim((string) $shop->coverage, '0'));
        $this->assertSame(['strategy_look.why.activity', 'strategy_look.why.offer', 'strategy_look.why.place', 'strategy_look.why.price'], array_column($shop->why, 'key'));
        $this->assertNotNull($shop->party);
        $this->assertSame('set_aside', $host->strength);
        $this->assertContains('strategy_look.against.other_activity', array_column($host->against, 'key'));
        $this->assertNull($host->party, 'Somebody who does something else is no candidate in the book.');
    }

    #[Test]
    public function a_name_like_ours_is_no_sign_of_a_competitor(): void
    {
        $this->web(['rosalie.example.test/' => self::shopPage('Rosalie', '<p>Garden furniture for every terrace in Kuwait. Garden furniture that lasts.</p>', ['Garden chair' => '25.000'])]);
        $this->searchFinds(['' => ['https://rosalie.example.test/']]);
        $this->profile($this->ours, self::aShop());
        $this->look($this->ours, new Aim('competitor'));
        $one = $this->finds($this->ours)['rosalie.example.test'];

        $this->assertSame([StrategyFind::SET_ASIDE, null], [$one->strength, $one->party]);
        $this->assertContains('strategy_look.against.only_the_name', array_column($one->against, 'key'));
    }

    #[Test]
    public function with_a_thin_profile_everything_is_a_lead_and_the_missing_facts_are_named(): void
    {
        $this->threeSitesOfTheSameName();
        $this->searchFinds(['' => ['https://beauty.example.test/']]);
        $this->profile($this->ours, [Section::ACTIVITIES => [self::said('activity:1', ['name' => 'Cosmetics'])]]);
        $run = $this->look($this->ours, new Aim('competitor', words: ['Bloom']));
        $one = $this->finds($this->ours)['beauty.example.test'];

        $this->assertTrue($run->is_exploratory);
        $this->assertContains('offers', array_column($run->gaps, 'section'));
        $this->assertSame([StrategyFind::WEAK, true, 'low'], [$one->strength, $one->is_exploratory, $one->confidence['level']]);
    }

    /** Three businesses that go by the same name and do something else each. */
    private function threeSitesOfTheSameName(): void
    {
        $this->web([
            'beauty.example.test/' => self::shopPage('Bloom Cosmetics', '<p>Cosmetics for every day. Lipstick, face cream and more cosmetics. Delivery all over Kuwait. Lipstick in twelve colours, face cream for dry skin.</p>', ['Lipstick' => '5.000', 'Face cream' => '6.500']),
            'hosting.example.test/' => ['body' => '<html lang="en"><head><title>Bloom Web Hosting</title></head><body><h1>Web hosting in Kuwait</h1><p>A cloud server from two dinars per month. Domain names and web hosting. Every cloud server has a free trial. Domain names for a year.</p></body></html>'],
            'training.example.test/' => ['body' => '<html lang="en"><head><title>Bloom Fitness App</title></head><body><h1>The fitness app for Kuwait</h1><p>A workout plan and a meal plan per month. Subscribe to the fitness app. A new workout plan every week, a meal plan every day. Free trial.</p></body></html>'],
        ]);
    }
}
