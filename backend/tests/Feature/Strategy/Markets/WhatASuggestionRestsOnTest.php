<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\MarketsAtWork;
use App\Domain\Strategy\Markets\MarketsTold;
use App\Domain\Strategy\Markets\WithReasons;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\ResearchHost;
use App\Models\ResearchPage;
use App\Models\ResearchPageVersion;
use App\Models\StrategyMarket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** Who is told what a suggestion rests on, and how long it stands when that is gone. */
final class WhatASuggestionRestsOnTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
    }

    #[Test]
    public function a_gap_takes_what_its_facts_take_and_what_is_withheld_is_told_as_withheld(): void
    {
        $this->weAre($this->ours);
        [$kuwait, $oman] = [$this->named('KW'), $this->named('OM')];
        $papers = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::LEGAL_VIEW], [$this->books['ours']->id]));
        $this->withheld($kuwait, ['topic' => 'demand', 'names' => ['Secret serum']]);
        $this->withheld($kuwait, ['measure' => 'competitors_seen', 'value' => '7', 'definition' => 'Sellers of beard oil']);
        $this->known($kuwait, ['topic' => 'demand', 'names' => ['Beard oil'], 'text' => 'Asked for at a fair'])->assertCreated();
        $this->known($oman, ['measure' => 'competitors_seen', 'value' => '3', 'definition' => 'Sellers of beard oil'])->assertCreated();
        $this->think();

        $gaps = $this->say('GET', 'market-gaps')->assertJsonPath('meta.withheld', true)->json('data');
        $this->assertSame(['Beard oil'], array_column($gaps, 'subject'));
        $this->assertSame(['Who offers it there was counted, and the count is only shown to whoever may read it.'], array_column($gaps[0]['offered'], 'text'));
        $this->say('GET', "markets/{$kuwait}/facts")->assertJsonPath('meta.withheld', true);
        $this->say('GET', "markets/{$kuwait}")->assertJsonPath('data.withheld', true);
        $this->say('GET', "markets/{$oman}")->assertJsonPath('data.withheld', false);
        $told = $this->say('GET', 'market-comparison')->json('data.markets');
        $of = collect($told)->keyBy('market.id')->all();
        $this->assertSame('It is on record, and is only shown to whoever may read it.', array_column($of[$kuwait]['score']['parts'], null, 'key')['competition']['missing']['text']);

        // Whoever may read the paper is told of both.
        $this->insider = $papers;
        $this->assertEqualsCanonicalizing(['Beard oil', 'Secret serum'], array_column($this->say('GET', 'market-gaps')->assertJsonPath('meta.withheld', false)->json('data'), 'subject'));

        // Once somebody may say it openly, it is a gap for everybody.
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES], [$this->books['ours']->id]));
        $this->known($kuwait, ['topic' => 'demand', 'names' => ['Secret serum'], 'text' => 'Seen in a shop'])->assertCreated();
        $this->think();
        $gap = collect($this->say('GET', 'market-gaps')->json('data'))->firstWhere('subject', 'Secret serum');
        $this->assertSame(['Asked for in Kuwait. Entries: 1, sources: 1.'], array_column($gap['asked'], 'text'));
    }

    #[Test]
    public function a_count_is_told_with_what_was_counted_and_demand_of_long_ago_with_its_day(): void
    {
        $this->weAre($this->ours);
        $market = $this->named('KW');
        $this->known($market, ['topic' => 'demand', 'names' => ['Hand gel'], 'text' => 'Everybody asks', 'seen_on' => '2020-04-01', 'source_name' => 'A blog'])->assertCreated();
        $this->known($market, ['topic' => 'demand', 'names' => ['Hand gel'], 'text' => 'So do they', 'seen_on' => '2020-04-02', 'source_name' => 'A shop'])->assertCreated();
        $this->known($market, ['measure' => 'competitors_seen', 'value' => '0', 'definition' => 'Makers of rose cream in one street'])->assertCreated();
        $this->think();

        $gap = $this->say('GET', 'market-gaps')->assertJsonCount(1, 'data')->json('data.0');
        $this->assertStringContainsString('Makers of rose cream in one street', $gap['offered'][0]['text']);
        $this->assertStringContainsString('2020', $gap['against'][0]['text']);
        $this->assertSame('low', $gap['confidence']['level']);
    }

    #[Test]
    public function sold_out_elsewhere_is_said_of_pages_of_others_only_and_ends_when_the_thing_is_back(): void
    {
        $this->weAre($this->ours, more: [Section::ASSETS => [self::says('assets.shop', ['kind' => 'website', 'address' => 'https://ours.test'])]]);
        $this->unattended($this->ours, function (): void {
            foreach ([['Ours', 'https://ours.test/', PartyRole::RESELLER], ['Rival', 'https://rival.test/', PartyRole::COMPETITOR], ['Paper', 'https://news.test/', PartyRole::PARTNER]] as [$name, $address, $role]) {
                app(PartyBook::class)->suggest(app(CompanyKnowledge::class)->of($this->ours), new PartyDraft($name, 'a_person', [$role => []], Confidence::of(Confidence::MEDIUM, Said::of('strategy_core.party_may_be.same_name')), address: $address));
            }
        });
        $sees = fn (string $address, string $as, string $on, int $number) => $this->unattended($this->ours, function () use ($address, $as, $on, $number): void {
            app(EvidenceDesk::class)->keep($this->ours, EvidenceDraft::ofObservation(new Observation($version = $this->version($address, $number), $version, 'availability', 'Rose cream', $as, null, null, null, 'Rose cream, '.$as, 'schema', null, null, $on)));
        });
        $gaps = fn (): array => array_map(static fn (array $one): array => [$one['kind']['value'], $one['subject'], $one['state']['value']], $this->say('GET', 'market-gaps')->json('data'));

        $sees('https://ours.test/cream', 'out_of_stock', '2027-06-10', 1);
        $sees('https://news.test/cream', 'out_of_stock', '2027-06-10', 1);
        $sees('https://stranger.test/cream', 'out_of_stock', '2027-06-10', 1);
        $this->think();
        $this->assertSame([], $gaps());

        $sees('https://rival.test/cream', 'out_of_stock', '2027-06-11', 1);
        $this->think();
        $this->assertSame([['sold_out_elsewhere', 'Rose cream', 'suggested']], $gaps());

        $sees('https://rival.test/cream', 'in_stock', '2027-06-14', 2);
        $this->think();
        $this->assertSame([['sold_out_elsewhere', 'Rose cream', 'gone']], $gaps());
        $this->assertSame(['What it was found in no longer shows it.'], array_column($this->say('GET', 'market-gaps')->json('data.0.against'), 'text'));

        // It comes back with its cause.
        $sees('https://rival.test/cream', 'out_of_stock', '2027-06-15', 3);
        $this->think();
        $this->assertSame([['sold_out_elsewhere', 'Rose cream', 'suggested']], $gaps());
    }

    #[Test]
    public function a_market_nobody_decided_on_ends_with_what_spoke_for_it_and_a_followed_one_says_that_it_did(): void
    {
        $gulf = $this->place('XG', 'Gulf region', level: 'economic_bloc');
        $this->place('BH', 'Bahrain', $gulf);
        $this->place('OM', 'Oman', $gulf);
        $this->weAre($this->ours);
        $this->think();
        $of = fn (): array => collect($this->say('GET', 'markets')->json('data'))->mapWithKeys(static fn (array $one): array => [$one['name'] => [$one['state']['value'], array_column($one['because'], 'text')]])->all();
        $this->assertSame(['followed', 'suggested'], [$of()['Bahrain'][0], $of()['Oman'][0]]);

        $this->weAre($this->ours, ['QA' => 'present'], more: [Section::EXCLUSIONS => [self::says('exclusion:om', ['kind' => 'market', 'country' => 'OM'], 'OM')]]);
        $this->think();
        $this->assertSame(['followed', ['The profile of the company named it before, and does not name it now.']], $of()['Bahrain']);
        $this->assertSame(['gone', ['The profile of the company leaves it out.']], $of()['Oman']);
        $waiting = $this->readingAs($this->insider, fn () => app(MarketsTold::class)->waiting($this->ours, $this->insider, new PutOff));
        $this->assertNotContains('markets.suggested', array_map(static fn ($one): string => $one->kind, $waiting));
    }

    #[Test]
    public function a_part_of_a_country_the_company_sells_in_can_be_set_aside_and_the_country_itself_not(): void
    {
        $this->weAre($this->ours);
        $home = $this->named('BH');
        $niche = $this->say('POST', 'markets', ['kind' => 'niche', 'name' => 'Salons', 'about' => 'Salons at home', 'parent_id' => $home])->assertCreated()->json('data.id');
        $this->say('POST', "markets/{$niche}/decision", ['decision' => 'set_aside', 'because' => 'Too small'])->assertOk()->assertJsonPath('data.state.value', 'set_aside');
        $this->say('POST', "markets/{$home}/decision", ['decision' => 'set_aside', 'because' => 'Too small'])->assertUnprocessable()->assertJsonPath('problems', ['is_in_the_profile']);
    }

    #[Test]
    public function naming_a_market_that_a_reader_may_not_see_makes_it_theirs_and_says_nothing_of_the_one_before(): void
    {
        $who = $this->weAre($this->ours);
        $this->unattended($this->ours, static fn (): ?StrategyMarket => app(MarketBook::class)->suggest($who, ['kind' => 'country', 'country' => 'OM'], [WithReasons::kept(Said::of('strategy_markets.because.customers', ['days' => 365]), [P::FINANCE_VIEW])]));
        $this->say('GET', 'markets')->assertJsonCount(0, 'data')->assertJsonPath('meta.withheld', true);
        $card = $this->readingAs($this->insider, fn () => app(MarketsTold::class)->cards(new TowerAsk($who, $this->insider, DateRange::of('2027-06-01', '2027-06-15'))))[0];
        $this->assertSame('Markets are on the list, and are only shown to whoever may read them.', $card->said->in('en'));

        $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'OM'])->assertCreated()->assertJsonPath('data.state.value', 'followed')->assertJsonCount(1, 'data.because');
        $this->say('GET', 'markets')->assertJsonCount(1, 'data')->assertJsonPath('meta.withheld', false);
        $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'OM'])->assertUnprocessable();
    }

    private function think(): void
    {
        $this->unattended($this->ours, fn (): array => app(MarketsAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours)));
    }

    /**
     * A fact that rests on a paper only the legal readers see.
     *
     * @param  array<string, mixed>  $says
     */
    private function withheld(int $market, array $says): void
    {
        $by = $this->insider;
        $this->unattended($this->ours, function () use ($market, $says, $by): void {
            $paper = app(EvidenceDesk::class)->keep($this->ours, new EvidenceDraft(EvidenceKind::DOCUMENT, ['attachment_id' => 1], Standing::OWNER_STATED, Said::of('strategy_markets.in_words', ['words' => 'Board paper']), needs: [P::LEGAL_VIEW]));
            app(MarketFacts::class)->enter(app(CompanyKnowledge::class)->of($this->ours), StrategyMarket::query()->findOrFail($market), [...$says, 'basis' => 'verified', 'evidence_id' => (int) $paper->id, 'seen_on' => '2027-06-10'], User::query()->findOrFail($by->id));
        });
    }

    private function version(string $address, int $number): int
    {
        $host = ResearchHost::query()->firstOrCreate(['host' => parse_url($address, PHP_URL_HOST)]);
        $page = ResearchPage::query()->firstOrCreate(['address_digest' => hash('sha256', $address)], ['research_host_id' => $host->id, 'address' => $address]);

        return (int) ResearchPageVersion::query()->create([
            'research_page_id' => $page->id, 'number' => $number, 'because' => $number === 1 ? 'first' : 'changed', 'kind' => 'html', 'access' => 'plain',
            'wording_digest' => hash('sha256', $address.$number), 'facts_digest' => hash('sha256', 'facts'.$number), 'bytes' => 10, 'extraction' => 1, 'observed_at' => now(),
        ])->id;
    }
}
