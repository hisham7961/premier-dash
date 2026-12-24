<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Guard\OtherParts;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Said;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyMarketGap;
use App\Models\StrategyMention;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** What competitors, markets, followed pages and our name elsewhere tell reaches the guardian of the market, one line a matter. */
final class TheMarketIsWatchedTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom();
        $this->mirror('ours');
    }

    #[Test]
    public function prices_a_new_competitor_our_name_and_growth_nobody_uses_are_each_one_line(): void
    {
        $quay = $this->rival('Quay Goods', StrategyParty::CONFIRMED, '2026-06-20 08:00:00');
        $this->priceMoved($quay, 'Rose soap', 'material');
        $this->priceMoved($quay, 'Lily soap', 'notable');
        $this->priceMoved($quay, 'Mint soap', 'minor');
        // The same move, read by whoever follows the page of the same competitor.
        $this->pageMoved($quay, 'https://quay.example.test/soap');
        $this->make(StrategyMention::class, ['address' => 'https://press.example.test/a', 'address_digest' => str_repeat('b', 64), 'host' => 'press.example.test', 'kind' => 'article', 'nature' => 'possible_issue', 'strength' => 'strong', 'signs' => [], 'named' => [], 'concerns' => [], 'found_by' => 'person', 'added_by' => $this->insider->id, 'issue' => 'unknown_seller', 'first_seen_on' => '2026-06-28', 'last_seen_on' => '2026-06-28']);
        $gap = $this->gap(StrategyMarketGap::CONFIRMED, '2026-01-10');
        $this->gap(StrategyMarketGap::SUGGESTED, '2026-06-25');

        $this->look();
        $told = $this->incidents();
        $this->assertEqualsCanonicalizing(["party:{$quay}:price", "party:{$quay}:threat", 'mention:press.example.test:unknown_seller', "gap:{$gap}"], $told->pluck('subject')->all());
        $price = $told->firstWhere('subject', "party:{$quay}:price");
        $this->assertSame(['high', 'Rose soap: dearer'], [$price->severity, $price->titled['en']]);
        $this->assertSame(3, $this->unattended($this->ours, static fn (): int => $price->findings()->count()), 'Two of the competitor and one of the page, and the small one is no news.');

        // A week later nothing is new, and nothing is told twice.
        $this->laterBy(7);
        $this->look();
        $this->assertSame([4, ['open']], [$this->incidents()->count(), $this->incidents()->pluck('state')->unique()->values()->all()]);
        $this->assertSame([1, 1, 1, 1], $this->unattended($this->ours, static fn (): array => StrategyIncident::query()->where('cause', 'told_from_outside')->withCount(['steps' => static fn ($steps) => $steps->where('step', 'opened')])->pluck('steps_count')->all()));
    }

    #[Test]
    public function growth_nobody_uses_stands_until_somebody_takes_it_off_the_list(): void
    {
        $gap = $this->gap(StrategyMarketGap::CONFIRMED, '2026-01-10');
        $this->look();
        $this->laterBy(91);
        $this->look();
        $this->assertSame('open', $this->incidents()->sole()->state);

        $this->unattended($this->ours, fn () => StrategyMarketGap::query()->findOrFail($gap)->update(['state' => StrategyMarketGap::SET_ASIDE, 'decided_because' => 'Not for us', 'decided_by' => $this->insider->id, 'decided_at' => now()]));
        $this->laterBy(7);
        $this->look();
        $this->assertSame('settled', $this->incidents()->sole()->state);
    }

    #[Test]
    public function what_could_not_be_read_is_said_and_ends_nothing(): void
    {
        $quay = $this->rival('Quay Goods', StrategyParty::CONFIRMED, '2025-01-01 08:00:00');
        $this->priceMoved($quay, 'Rose soap', 'material');
        $this->look();
        $this->assertSame('found', $this->checks('market')['told_by_another_part']);

        // The change is out of the days that are looked at, and no page was read since.
        $this->laterBy(91);
        $this->look();
        $check = collect($this->unattended($this->ours, static fn (): array => StrategyGuardRun::query()->where('guardian', 'market')->latest('id')->firstOrFail()->checks))->firstWhere('question', 'told_by_another_part');
        $this->assertSame('unavailable', $check['state']);
        $this->assertStringContainsString('competitors', Said::fromKept($check['why'])->in('en'));
        $this->assertSame('open', $this->incidents()->sole()->state);
    }

    #[Test]
    public function whoever_was_said_to_be_no_competitor_is_not_told_of_and_what_a_line_needs_is_kept(): void
    {
        $this->priceMoved($this->rival('Lantern House', StrategyParty::REJECTED, '2026-06-20 08:00:00'), 'Lamp', 'material');
        $quay = $this->rival('Quay Goods', StrategyParty::SUGGESTED, null);
        $this->priceMoved($quay, 'Rose soap', 'material', [P::SALES_VIEW]);
        $this->look();
        $this->assertSame([["party:{$quay}:price", [P::SALES_VIEW]]], $this->incidents()->map(static fn (StrategyIncident $one): array => [$one->subject, $one->needs])->all());
        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->callAs($reader, 'GET', $this->guardAt('/incidents/'.$this->incidents()->sole()->id))->assertNotFound();
    }

    #[Test]
    public function what_was_planned_or_decided_here_is_no_news_from_outside(): void
    {
        $says = static fn (string $section): SpeaksInABrief => new class($section) implements SpeaksInABrief
        {
            public function __construct(private readonly string $section) {}

            public function part(BriefAsk $ask): ?BriefPart
            {
                return BriefPart::of($this->section, Said::of('strategy_guard.brief'), [new BriefFact(Said::of('strategy_guard.tower.nothing'), 'high', '2026-07-01')]);
            }
        };
        $this->app->bind(OtherParts::class, static fn (): OtherParts => new OtherParts(array_map($says, ['plans', 'board', 'chances', 'group', 'know'])));
        $this->look();
        $this->assertCount(0, $this->incidents());
    }

    /** @return Collection<int, StrategyIncident> */
    private function incidents(): Collection
    {
        return $this->unattended($this->ours, static fn (): Collection => StrategyIncident::query()->where('cause', 'told_from_outside')->orderBy('id')->get());
    }

    /** @param  class-string  $model  @param  array<string, mixed>  $with */
    private function make(string $model, array $with): int
    {
        return $this->unattended($this->ours, fn (): int => (int) $model::query()->create(['legal_entity_id' => $this->ours->id, ...$with])->id);
    }

    private function rival(string $name, string $state, ?string $decided): int
    {
        $domain = mb_strtolower(explode(' ', $name)[0]).'.example.test';
        $sure = Confidence::of(Confidence::MEDIUM, Said::of('strategy_rivals.entered_by_a_person'))->toKept();
        $id = $this->make(StrategyParty::class, ['name' => $name, 'state' => $state, 'found_by' => 'person', 'confidence' => $sure, 'address' => 'https://'.$domain, 'domain' => $domain, 'decided_by' => $decided === null ? null : $this->insider->id, 'decided_at' => $decided]);
        $this->make(StrategyPartyRole::class, ['strategy_party_id' => $id, 'role' => PartyRole::COMPETITOR, 'why' => [Said::of('strategy_rivals.entered_by_a_person')->toKept()]]);

        return $id;
    }

    /** @param  list<string>  $needs */
    private function priceMoved(int $rival, string $item, string $weight, array $needs = []): void
    {
        $shown = $this->make(StrategyRivalItem::class, ['strategy_party_id' => $rival, 'kind' => 'product', 'name' => $item, 'folded' => mb_strtolower($item), 'first_seen_on' => '2026-06-01', 'last_seen_on' => '2026-07-01', 'entered_by' => $this->insider->id]);
        $this->make(StrategyRivalChange::class, ['strategy_party_id' => $rival, 'strategy_rival_item_id' => $shown, 'dimension' => 'price', 'kind' => 'price_up', 'nature' => 'observed_change', 'weight' => $weight, 'because' => [],
            'said' => Said::of('strategy_guard.incident', ['title' => $item.': dearer'])->toKept(), 'seen_on' => '2026-07-01', 'digest' => hash('sha256', $rival.$item), 'needs' => $needs]);
    }

    private function pageMoved(int $rival, string $address): void
    {
        $list = $this->make(StrategyWatchlist::class, ['name' => 'Soap prices', 'created_by' => $this->insider->id, 'owner_id' => $this->insider->id]);
        $item = $this->make(StrategyWatchItem::class, ['strategy_watchlist_id' => $list, 'kind' => 'site', 'way' => 'page', 'name' => 'Soap at Quay', 'address' => $address, 'digest' => str_repeat('c', 64), 'origin' => StrategyWatchItem::SEED, 'state' => StrategyWatchItem::WATCHED, 'every_hours' => 48, 'next_at' => '2026-07-08 00:00:00', 'created_by' => $this->insider->id]);
        $this->make(StrategyWatchChange::class, ['strategy_watch_item_id' => $item, 'kind' => 'price', 'about' => 'Rose soap', 'before' => '1.000', 'now' => '1.500', 'currency' => 'KWD', 'percent' => '50', 'names' => [], 'doubts' => [], 'weight' => 'notable', 'observed_at' => '2026-07-01 08:00:00']);
    }

    private function gap(string $state, string $since): int
    {
        return $this->make(StrategyMarketGap::class, ['kind' => 'service', 'subject' => 'Refills '.$since, 'found_by' => 'person', 'state' => $state, 'confidence' => Confidence::of(Confidence::MEDIUM, Said::of('strategy_rivals.entered_by_a_person'))->toKept(),
            'identity' => hash('sha256', $since), 'first_seen_on' => $since, 'last_seen_on' => $since, 'decided_by' => $state === StrategyMarketGap::CONFIRMED ? $this->insider->id : null, 'decided_at' => $state === StrategyMarketGap::CONFIRMED ? $since.' 08:00:00' : null]);
    }
}
