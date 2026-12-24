<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Look;

use App\Domain\Research\Allowance;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\Exclusions;
use App\Domain\Strategy\Discovery\FindsDesk;
use App\Domain\Strategy\Discovery\LooksByItself;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Discovery\SourcesCompared;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Watching\Watchlists;
use App\Models\StrategyFind;
use App\Models\StrategyParty;
use App\Models\StrategyResearchRun;
use App\Models\StrategyWatchItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\TestCase;

/** A question is asked once, goes on where it was left, stays within what it was given, and never makes up an answer. */
final class ResearchRunsTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    private const SHOP = '<p>Cosmetics for every day in Kuwait. Lipstick and face cream, more cosmetics. Lipstick in twelve colours, face cream for dry skin.</p>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->profile($this->ours, self::aShop());
    }

    #[Test]
    public function the_same_question_on_the_same_day_is_asked_once(): void
    {
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', self::SHOP, ['Lipstick' => '5.000'])]);
        $this->searchFinds(['' => ['https://shop.example.test/']]);
        $one = $this->look($this->ours, new Aim('competitor', words: ['cosmetics']));
        [$asked, $read] = [count($this->searched), count($this->asked())];
        $again = $this->look($this->ours, new Aim('competitor', words: ['Cosmetics']));

        $this->assertTrue($one->is($again));
        $this->assertSame([$asked, $read], [count($this->searched), count($this->asked())]);
        $this->assertSame([StrategyResearchRun::FINISHED, null], [$again->state, $again->reason]);

        $this->travel(1)->days();
        $this->assertFalse($one->is($this->look($this->ours, new Aim('competitor', words: ['cosmetics']))));
        $this->assertCount(1, $this->finds($this->ours), 'Found again, it is the same row.');
    }

    #[Test]
    public function what_is_found_is_a_candidate_with_its_evidence_and_never_more_than_that(): void
    {
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', self::SHOP, ['Lipstick' => '5.000'])]);
        $this->searchFinds(['' => ['https://shop.example.test/']]);
        $this->look($this->ours, new Aim('competitor'));
        $find = $this->finds($this->ours)['shop.example.test'];

        $this->assertSame(['Lamia Beauty', StrategyFind::STRONG, StrategyFind::SUGGESTED, StrategyParty::SUGGESTED], [$find->name, $find->strength, $find->decision(), $find->party->state]);
        $rows = $this->readingAs($this->owner, fn () => app(EvidenceDesk::class)->of($find, $this->owner))->rows;
        $this->assertContains('5.000000', $rows->pluck('value')->map(static fn ($one): string => substr((string) $one, 0, 8))->all());
        $this->assertSame(1, $this->unattended($this->ours, fn () => StrategyWatchItem::query()->where('state', 'suggested')->where('kind', 'competitor')->count()), 'What fits well is suggested for a watchlist.');

        $this->unattended($this->ours, fn () => app(FindsDesk::class)->decide($find, StrategyFind::REJECTED, $this->owner, 'Closed last year'));
        $read = count($this->asked());
        $this->travel(1)->days();
        $this->look($this->ours, new Aim('competitor'));
        $this->assertSame($read, count($this->asked()), 'What a person refused is not read again.');
        $this->assertSame(StrategyFind::REJECTED, $this->finds($this->ours)['shop.example.test']->decision());
    }

    /** Two sites turn out to be of one firm. What is known and followed of the one that went goes on under the one that stayed. */
    #[Test]
    public function what_was_found_and_is_followed_of_somebody_goes_on_under_whoever_they_were_joined_with(): void
    {
        $this->web(['one.test/' => self::shopPage('Lamia Beauty', self::SHOP, ['Velvet Lipstick' => '4.500']), 'two.test/' => self::shopPage('Dalal Cosmetics', self::SHOP, ['Silk Lipstick' => '4.700'])]);
        $this->searchFinds(['' => ['https://one.test/', 'https://two.test/']]);
        $this->look($this->ours, new Aim('competitor', languages: ['en']));
        [$stays, $goes] = [$this->finds($this->ours)['one.test'], $this->finds($this->ours)['two.test']];
        $lists = app(Watchlists::class);
        $list = $this->unattended($this->ours, fn () => $lists->make($this->known($this->ours), ['name' => 'Dalal', 'about' => 'party', 'strategy_party_id' => $goes->strategy_party_id], $this->owner));
        [$item, $problems] = $this->unattended($this->ours, fn (): array => $lists->follow($list, $this->known($this->ours), ['kind' => 'site', 'name' => 'Their shop', 'address' => 'https://two.test/', 'strategy_party_id' => $goes->strategy_party_id], $this->owner));
        $this->assertSame([], $problems);

        $this->unattended($this->ours, fn () => app(PartyBook::class)->merge($stays->party, $goes->party, $this->owner, 'One firm'));

        $this->assertSame(array_fill(0, 3, $stays->strategy_party_id), $this->unattended($this->ours, static fn (): array => [$goes->refresh()->strategy_party_id, $list->refresh()->strategy_party_id, $item->refresh()->strategy_party_id]));
        $this->unattended($this->ours, fn () => app(FindsDesk::class)->decide($goes, StrategyFind::CONFIRMED, $this->owner, null));
        $this->assertSame([StrategyFind::CONFIRMED, StrategyFind::CONFIRMED], array_map(static fn (StrategyFind $one): string => $one->decision(), array_values($this->finds($this->ours))));
    }

    #[Test]
    public function a_run_ends_at_its_own_limits_and_goes_on_where_its_time_was_up(): void
    {
        $sites = ['a.example.test', 'b.example.test', 'c.example.test'];
        $this->web(array_combine(array_map(static fn (string $one): string => $one.'/', $sites), array_map(static fn (string $one): array => self::shopPage('Shop '.$one, self::SHOP, []), $sites)));
        $this->searchFinds(['' => array_map(static fn (string $one): string => "https://{$one}/", $sites)]);
        $aim = new Aim('distributor', words: ['cosmetics'], limits: ['searches' => 1, 'sites' => 2]);
        $who = $this->known($this->ours);
        [$run] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($who, $aim, null));

        $run = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $who, now()));
        $this->assertSame([StrategyResearchRun::RUNNING, 0], [$run->state, count($this->searched)]);
        $run = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $who, now()->addMinutes(2)));
        $this->assertSame([StrategyResearchRun::FINISHED, 1], [$run->state, count($this->searched)]);
        $this->assertSame(['a.example.test', 'b.example.test'], array_keys($this->finds($this->ours)));
    }

    #[Test]
    public function where_the_budget_ends_it_waits_and_says_until_when(): void
    {
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', self::SHOP, [])]);
        $this->searchFinds(new SearchAnswer(SearchAnswer::PAUSED, reason: 'research_is_paused'));
        $run = $this->look($this->ours, new Aim('competitor'));

        $this->assertSame([StrategyResearchRun::PAUSED, 'research_is_paused'], [$run->state, $run->reason]);
        $this->assertNotNull($run->again_at);
        $this->assertSame(0, $run->steps()->withoutGlobalScopes()->where('state', '!=', 'waiting')->count());

        $this->searchFinds(['' => ['https://shop.example.test/']]);
        $this->assertSame(StrategyResearchRun::FINISHED, $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $this->known($this->ours), now()->addMinutes(3)))->state);
    }

    #[Test]
    public function nobody_to_ask_is_told_as_that_and_can_be_asked_again(): void
    {
        $this->web([]);
        $this->searchFinds(new SearchAnswer(SearchAnswer::NO_PROVIDER, reason: 'no_lists_entered'));
        $run = $this->look($this->ours, new Aim('competitor'));
        $this->assertSame([StrategyResearchRun::FAILED, 'nobody_to_search_with'], [$run->state, $run->reason]);

        $this->searchFinds(['' => []]);
        $this->assertTrue($this->unattended($this->ours, fn () => app(ResearchRuns::class)->again($run, $this->owner)));
        $run = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $this->known($this->ours), now()->addMinutes(3)));
        $this->assertSame([StrategyResearchRun::FINISHED, null], [$run->state, $run->reason]);
        $this->assertFalse($this->unattended($this->ours, fn () => app(ResearchRuns::class)->again($run, $this->owner)));
    }

    #[Test]
    public function what_is_left_out_is_neither_read_nor_kept(): void
    {
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', self::SHOP, []), 'other.example.test/' => self::shopPage('Noor Beauty', self::SHOP, [])]);
        $this->searchFinds(['' => ['https://shop.example.test/', 'https://other.example.test/']]);
        $this->unattended($this->ours, function (): void {
            app(Exclusions::class)->add($this->known($this->ours), 'domain', 'https://shop.example.test', 'A sister of ours', $this->owner);
            app(Exclusions::class)->add($this->known($this->ours), 'party', 'NOOR beauty', 'Only sells to hotels', $this->owner);
        });
        $run = $this->look($this->ours, new Aim('competitor'));

        $this->assertSame([], $this->finds($this->ours));
        $this->assertSame([], array_values(array_filter($this->asked(), static fn (string $one): bool => str_contains($one, 'shop.example.test'))));
        $this->assertSame('left_out_party', $this->unattended($this->ours, fn () => $run->steps()->where('kind', 'read')->value('reason')));
    }

    #[Test]
    public function two_sources_that_disagree_both_stand_there_and_a_copy_is_no_second_source(): void
    {
        $text = '<p>'.implode(' ', array_map(static fn (int $at): string => 'word'.$at, range(1, 90))).' cosmetics lipstick cosmetics lipstick</p>';
        $market = static fn (string $title, string $text, string $price): array => self::shopPage($title, $text, ['Velvet Lipstick' => $price]);
        $this->web([
            'one.test/' => $market('Shop A', $text, '5.000'), 'two.test/' => $market('Shop B', $text, '5.000'),
            'three.test/' => $market('Shop C', '<p>Cosmetics and lipstick told in words of its own.</p>', '7.000'),
        ]);
        $compared = $this->unattended($this->ours, function (): array {
            $versions = array_map(fn (string $one): object => $this->readPage("https://{$one}.test/")->version, ['one', 'two', 'three']);

            return app(SourcesCompared::class)->of($versions, 'Velvet Lipstick');
        });
        $price = array_values(array_filter($compared, static fn (array $one): bool => $one['what'] === 'price'))[0];

        $this->assertSame(['disagreed', 2, 1], [$price['state'], $price['sources'], $price['copies']]);
        $this->assertEqualsCanonicalizing(['5', '7'], array_column($price['values'], 'value'));
    }

    #[Test]
    public function a_new_profile_moves_what_nobody_has_decided_about(): void
    {
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', self::SHOP, ['Lipstick' => '5.000'])]);
        $this->searchFinds(['' => ['https://shop.example.test/']]);
        $this->look($this->ours, new Aim('competitor'));
        $asked = count($this->asked());
        $who = $this->profile($this->ours, ['activities' => [self::said('activity:1', ['name' => 'Car rental'])], 'offers' => [self::said('offer:1', ['name' => 'Van', 'kind' => 'service'])]] + self::aShop());

        $this->assertSame(1, $this->unattended($this->ours, fn () => app(FindsDesk::class)->matchAgain($who)));
        $this->assertSame(StrategyFind::SET_ASIDE, $this->finds($this->ours)['shop.example.test']->strength);
        $this->assertSame($asked, count($this->asked()), 'Nobody outside is asked for that.');
    }

    #[Test]
    public function without_being_asked_it_looks_every_third_day_for_another_kind_and_only_with_a_profile(): void
    {
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', self::SHOP, ['Lipstick' => '5.000'])]);
        $this->searchFinds(['' => ['https://shop.example.test/']]);
        $turn = app(LooksByItself::class);
        $due = [];

        for ($day = CarbonImmutable::parse('2027-06-01 04:00:00'); $day->day <= 9; $day = $day->addDay()) {
            $due[] = $this->unattended($this->ours, fn () => $turn->dueSlot($this->ours, $day));
            $this->assertNull($this->unattended($this->twoBooks, fn () => $turn->dueSlot($this->twoBooks, $day)));
        }

        $due = array_values(array_filter($due));
        $this->assertCount(3, $due);

        foreach ($due as $slot) {
            $this->travelTo(CarbonImmutable::parse($slot.' 04:00:00'));
            $this->unattended($this->ours, fn () => $turn->take(new Turn($this->ours, $slot, now()->addMinutes(2)->toImmutable())));
        }

        $runs = $this->unattended($this->ours, fn () => StrategyResearchRun::query()->orderBy('id')->get());
        $this->assertCount(3, array_unique($runs->pluck('kind')->all()));
        $this->assertSame([null], array_values(array_unique($runs->pluck('asked_by')->all())));
    }

    #[Test]
    public function a_market_that_one_source_names_is_a_weak_lead_until_a_second_one_does(): void
    {
        $page = static fn (string $title, string $text): array => ['body' => "<html lang=\"en\"><head><title>{$title}</title><script type=\"application/ld+json\">".json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $title, 'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'QA']]).'</script></head><body><h1>Cosmetics</h1>'.$text.'</body></html>'];
        $this->web(['one.test/' => $page('One', '<p>Cosmetics and lipstick are asked for more than ever, say the shops.</p>'), 'two.test/' => $page('Two', '<p>Demand for cosmetics: a survey of its own among buyers of face cream.</p>')]);
        $this->searchFinds(['' => ['https://one.test/']]);
        $this->look($this->ours, new Aim('market', words: ['cosmetics']));
        $qatar = fn (): StrategyFind => $this->unattended($this->ours, fn () => StrategyFind::query()->where('kind', 'market')->sole());
        $this->assertSame([['QA'], StrategyFind::WEAK], [$qatar()->places, $qatar()->strength]);
        $this->assertContains('strategy_look.against.needs_a_second_source', array_column($qatar()->against, 'key'));

        $this->travel(1)->days();
        $this->searchFinds(['' => ['https://one.test/', 'https://two.test/']]);
        $this->look($this->ours, new Aim('market', words: ['cosmetics']));
        $this->assertNotContains('strategy_look.against.needs_a_second_source', array_column($qatar()->against, 'key'));
        $this->assertNull($qatar()->party, 'A country is nobody in the book of parties.');
    }

    #[Test]
    public function two_hosts_of_one_house_and_two_sites_of_one_company_are_one_source(): void
    {
        $page = static fn (string $by, string $text): array => ['body' => "<html lang=\"en\"><head><title>{$by}</title><script type=\"application/ld+json\">".json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $by, 'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'QA']]).'</script>'
            .'<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Velvet Lipstick', 'offers' => ['@type' => 'Offer', 'price' => '5.000', 'priceCurrency' => 'KWD']])."</script></head><body><h1>Cosmetics</h1>{$text}</body></html>"];
        $this->web([
            'shop.example.test/' => $page('Lamia', '<p>Cosmetics and lipstick for everybody.</p>'), 'blog.example.test/' => $page('Lamia writes', '<p>We write on cosmetics.</p>'),
            'one.test/' => $page('LAMIA', '<p>The same people under another name.</p>'), 'two.test/' => $page('Noor', '<p>Somebody else sells it too.</p>'),
        ]);
        $price = fn (string ...$hosts): array => $this->unattended($this->ours, function () use ($hosts): array {
            $versions = array_map(fn (string $one): object => $this->readPage("https://{$one}/")->version, $hosts);

            return array_values(array_filter(app(SourcesCompared::class)->of($versions, 'Velvet Lipstick'), static fn (array $one): bool => $one['what'] === 'price'))[0];
        });

        $ofOneHouse = $price('shop.example.test', 'blog.example.test');
        $this->assertSame(['single', 1], [$ofOneHouse['state'], $ofOneHouse['sources']]);
        $this->assertSame(1, $price('shop.example.test', 'one.test')['sources']);
        $this->assertSame(['agreed', 2], [$price('shop.example.test', 'two.test')['state'], $price('shop.example.test', 'two.test')['sources']]);

        $this->searchFinds(['' => ['https://shop.example.test/', 'https://blog.example.test/']]);
        $this->look($this->ours, new Aim('market', words: ['cosmetics']));
        $this->assertSame(StrategyFind::WEAK, $this->unattended($this->ours, fn () => StrategyFind::query()->where('kind', 'market')->sole())->strength);
    }

    #[Test]
    public function the_name_of_a_house_is_what_somebody_registered(): void
    {
        $this->assertSame(['brand.com', 'brand.com.kw', 'brand.co.uk', 'one.myshopify.com', 'brand.kw'], array_map(
            static fn (string $one): string => PublicPlace::of($one)->site, ['shop.brand.com', 'www.brand.com.kw', 'a.b.brand.co.uk', 'one.myshopify.com', 'blog.brand.kw'],
        ));
    }

    #[Test]
    public function addresses_beyond_the_number_of_sites_are_not_read_and_the_plan_names_them(): void
    {
        $hosts = ['one.test/', 'two.test/', 'three.test/'];
        $this->web(array_combine($hosts, array_map(static fn (string $one): array => self::shopPage('Shop '.$one, self::SHOP, []), $hosts)));
        $aim = new Aim('competitor', seeds: array_map(static fn (string $one): string => 'https://'.$one, $hosts), limits: ['searches' => 0, 'sites' => 1]);
        [, , $plan] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($this->known($this->ours), $aim, null));
        $this->look($this->ours, $aim);

        $this->assertSame([['https://one.test/'], ['https://two.test/', 'https://three.test/']], [$plan->seeds, $plan->beyond]);
        $this->assertSame(['one.test'], array_keys($this->finds($this->ours)));
    }

    #[Test]
    public function one_worker_at_a_time_takes_what_a_run_may_take_and_nobody_sends_a_second(): void
    {
        $this->web([]);
        $who = $this->known($this->ours);
        [$run] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($who, new Aim('competitor', words: ['cosmetics'], limits: ['searches' => 3]), null));
        $sent = 0;
        $meanwhile = null;
        $this->whenItSearches(function (Allowance $allowance) use (&$sent, &$meanwhile, $run, $who): SearchAnswer {
            if (! $allowance->take(Allowance::SEARCHES, 1)) {
                return new SearchAnswer(SearchAnswer::OVER_BUDGET, reason: $allowance->why());
            }

            $sent++;
            $fresh = StrategyResearchRun::query()->whateverItNeeds()->findOrFail($run->id);
            $meanwhile ??= [app(ResearchRuns::class)->again($fresh, $this->owner), app(ResearchRuns::class)->carryOn($fresh, $who, now()->addMinutes(2))->state, $sent];

            return new SearchAnswer(SearchAnswer::ANSWERED, adapter: 'invented');
        });
        $run = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $who, now()->addMinutes(2)));

        $this->assertSame([false, StrategyResearchRun::RUNNING, 1], $meanwhile);
        $this->assertSame([StrategyResearchRun::FINISHED, 3, 3], [$run->state, $sent, $run->taken['searches']]);
    }

    #[Test]
    public function what_somebody_stops_while_a_step_is_on_its_way_stays_stopped(): void
    {
        $this->web([]);
        $who = $this->known($this->ours);
        [$run] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($who, new Aim('competitor', words: ['cosmetics']), null));
        $this->whenItSearches(function () use ($run): SearchAnswer {
            app(ResearchRuns::class)->stop(StrategyResearchRun::query()->whateverItNeeds()->findOrFail($run->id), $this->owner);

            return new SearchAnswer(SearchAnswer::PAUSED, reason: 'research_is_paused');
        });
        $run = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $who, now()->addMinutes(2)));
        $this->assertSame([StrategyResearchRun::STOPPED, 'stopped_by_a_person', null], [$run->state, $run->reason, $run->again_at]);

        $this->travel(2)->hours();
        $this->assertSame(StrategyResearchRun::STOPPED, $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $who, now()->addMinutes(2)))->state);
    }

    /** @param  \Closure(Allowance): SearchAnswer  $do */
    private function whenItSearches(\Closure $do): void
    {
        $this->app->instance(WebSearch::class, new readonly class($do) implements WebSearch
        {
            public function __construct(private \Closure $do) {}

            public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
            {
                return ($this->do)($allowance);
            }
        });
    }
}
