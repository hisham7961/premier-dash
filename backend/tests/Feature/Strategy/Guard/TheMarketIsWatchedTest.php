<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Guard\OtherParts;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Said;
use App\Models\Notification;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyMarketGap;
use App\Models\StrategyMention;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\Support\StrategyRecords\Presence;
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
        // The page and the one record on it are told apart, for a client that puts the address together.
        $this->assertEquals(
            ['route' => '/strategy/gaps', 'query' => ['gap' => (string) $gap]],
            $this->callAs($this->owner, 'GET', $this->guardAt('/incidents/'.$this->incidents()->sole()->id))->assertOk()->json('data.findings.0.look_at.where'),
        );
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

    #[Test]
    public function what_somebody_knows_already_says_nothing_of_what_the_same_competitor_does_later(): void
    {
        $quay = $this->rival('Quay Goods', StrategyParty::CONFIRMED, '2025-01-01 08:00:00');
        $this->priceMoved($quay, 'Rose soap', 'material');
        $this->look();
        $this->close($this->incidents()->sole(), 'known');

        // The same move again is not asked again, however long it stands in the days that are looked at.
        $this->laterBy(14);
        $this->look();
        $this->assertSame(['closed', 'known'], [$this->incidents()->sole()->state, $this->incidents()->sole()->verdict]);

        $this->laterBy(28);
        $this->priceMoved($quay, 'Lily soap', 'notable', on: '2026-08-10');
        $this->look();
        $one = $this->incidents()->sole();
        $this->assertSame(['open', null, 'Lily soap: dearer', 'medium', 'known'], [$one->state, $one->verdict, $one->titled['en'], $one->severity, $one->judged_before[0]['verdict']]);
        $this->assertSame(['opened', 'closed', 'reopened', 'more', 'eased'], $this->stepsOf($one));
        $this->assertSame(['Rose soap: dearer', 'Lily soap: dearer'], $this->unattended($this->ours, static fn (): array => $one->findings()->orderBy('id')->get()->pluck('titled.en')->all()));
    }

    #[Test]
    public function each_move_of_an_open_matter_is_told_once_and_stands_in_its_history(): void
    {
        $quay = $this->rival('Quay Goods', StrategyParty::CONFIRMED, '2025-01-01 08:00:00');
        $this->priceMoved($quay, 'Rose soap', 'material');
        $this->look();
        $notices = static fn (): array => Notification::query()->where('type', NotificationTypes::STRATEGY_INCIDENT)->orderBy('id')->pluck('body')->unique()->values()->all();
        $this->assertCount(1, $notices());

        // Within the days in which the same thing would not be told again.
        $this->unattended($this->ours, static fn () => StrategyGuardian::query()->update(['quiet_days' => 30]));
        $this->laterBy(7);
        $this->priceMoved($quay, 'Whole range', 'material', on: '2026-07-08');
        $this->look();
        $this->assertSame(['Whole range: dearer', ['opened', 'more']], [$this->incidents()->sole()->titled['en'], $this->stepsOf($this->incidents()->sole())]);
        $this->assertCount(2, $notices());
        $this->assertStringContainsString('Whole range: dearer', $notices()[1]);

        $this->laterBy(7);
        $this->look();
        $this->assertCount(2, $notices());
        $this->assertSame(['opened', 'more'], $this->stepsOf($this->incidents()->sole()));
    }

    #[Test]
    public function one_move_that_two_parts_read_on_different_days_is_one_move(): void
    {
        $quay = $this->rival('Quay Goods', StrategyParty::CONFIRMED, '2025-01-01 08:00:00');
        $this->priceMoved($quay, 'Rose soap', 'material', is: ['amount' => '1.5', 'currency' => 'KWD']);
        $this->look();
        $this->laterBy(7);
        $this->pageMoved($quay, 'https://quay.example.test/soap', '2026-07-07 08:00:00');
        $this->look();
        $this->assertSame(['opened'], $this->stepsOf($this->incidents()->sole()));

        // Another price on a page of theirs is another move, on whatever day it is read.
        $this->laterBy(7);
        $this->pageMoved($quay, 'https://quay.example.test/lily', '2026-07-08 08:00:00', '0.900');
        $this->look();
        $this->assertSame(['opened', 'more'], $this->stepsOf($this->incidents()->sole()));
    }

    #[Test]
    public function what_was_said_of_one_seller_says_nothing_of_another_on_the_same_marketplace(): void
    {
        $this->seller('one', '2026-07-01');
        $this->look();
        $this->close($this->incidents()->sole(), 'false_alarm');
        $this->laterBy(35);
        $this->look();
        $this->assertSame('closed', $this->incidents()->sole()->state);

        $second = $this->seller('two', '2026-08-08');
        $this->laterBy(7);
        $this->look();
        $one = $this->incidents()->sole();
        $this->assertSame(['open', 'mention:market.example.test:unknown_seller'], [$one->state, $one->subject]);
        $this->assertStringEndsWith('mention='.$second, $one->impact['figures']['link']);
    }

    #[Test]
    public function every_gap_somebody_confirmed_stands_however_many_there_are(): void
    {
        foreach (range(1, 6) as $n) {
            $this->gap(StrategyMarketGap::CONFIRMED, '2026-01-0'.$n);
        }

        $this->look();
        $this->gap(StrategyMarketGap::CONFIRMED, '2026-01-07');
        $this->gap(StrategyMarketGap::CONFIRMED, '2026-01-08');
        $this->laterBy(7);
        $this->look();
        $this->assertSame([8, ['open']], [$this->incidents()->count(), $this->incidents()->pluck('state')->unique()->values()->all()]);
        // It is no new one, and says since when it is known.
        $this->assertContains('A confirmed gap in the market that nobody uses yet, known since 6 January 2026: Refills 2026-01-06', $this->incidents()->pluck('titled.en')->all());
    }

    #[Test]
    public function a_new_name_does_not_vouch_for_the_pages_nobody_read(): void
    {
        $quay = $this->rival('Quay Goods', StrategyParty::CONFIRMED, '2025-01-01 08:00:00');
        $this->priceMoved($quay, 'Rose soap', 'material');
        $this->look();
        $this->laterBy(91);
        $lantern = $this->rival('Lantern House', StrategyParty::CONFIRMED, '2026-10-02 08:00:00');
        $this->look();
        $this->assertSame(["party:{$quay}:price" => 'open', "party:{$lantern}:threat" => 'open'], $this->incidents()->pluck('state', 'subject')->all());
        $check = collect($this->unattended($this->ours, static fn (): array => StrategyGuardRun::query()->where('guardian', 'market')->latest('id')->firstOrFail()->checks))->firstWhere('question', 'told_by_another_part');
        $this->assertStringContainsString('competitors', Said::fromKept($check['why'])->in('en'));
    }

    #[Test]
    public function what_is_open_on_our_own_site_stands_until_it_is_cleared(): void
    {
        $this->unattended($this->ours, function (): void {
            (new Presence)->makeFor($this->ours, $this->insider);
            StrategyPresencePlace::query()->update(['walked_at' => now(), 'is_followed' => true]);
            StrategyPresenceFinding::query()->update(['first_seen_on' => '2026-07-01', 'last_seen_on' => '2026-07-01']);
        });
        $this->look();
        $subject = $this->incidents()->sole()->subject;
        $this->assertStringStartsWith('presence:', $subject);

        // The day it was first seen is long out of the days that are looked at, and the site was gone through.
        $this->laterBy(120);
        $this->unattended($this->ours, static fn () => StrategyPresencePlace::query()->update(['walked_at' => now()]));
        $this->look();
        $this->assertSame('open', $this->incidents()->sole()->state);

        $this->unattended($this->ours, static fn () => StrategyPresenceFinding::query()->update(['state' => StrategyPresenceFinding::CLEARED, 'cleared_on' => now()->toDateString()]));
        $this->laterBy(7);
        $this->look();
        $this->assertSame('settled', $this->incidents()->sole()->state);
    }

    #[Test]
    public function a_competitor_nobody_confirmed_is_told_with_that(): void
    {
        $this->priceMoved($this->rival('Quay Goods', StrategyParty::SUGGESTED, null), 'Rose soap', 'material');
        $this->look();
        $this->assertSame('Rose soap: dearer (whether they compete with us is not decided yet)', $this->incidents()->sole()->titled['en']);
    }

    private function close(StrategyIncident $one, string $verdict): void
    {
        $this->callAs($this->insider, 'POST', $this->guardAt('/incidents/'.$one->id.'/close'), ['verdict' => $verdict, 'note' => 'We know this one', 'quiet_days' => 7])->assertOk();
    }

    /** @return list<string> */
    private function stepsOf(StrategyIncident $one): array
    {
        return $this->unattended($this->ours, static fn (): array => $one->steps()->orderBy('id')->pluck('step')->all());
    }

    private function seller(string $name, string $on): int
    {
        return $this->make(StrategyMention::class, ['address' => 'https://market.example.test/'.$name, 'address_digest' => hash('sha256', $name), 'host' => 'market.example.test', 'kind' => 'shop', 'nature' => 'possible_issue', 'strength' => 'strong', 'signs' => [], 'named' => [], 'concerns' => [], 'found_by' => 'person', 'added_by' => $this->insider->id, 'issue' => 'unknown_seller', 'first_seen_on' => $on, 'last_seen_on' => $on]);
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

    /**
     * @param  list<string>  $needs
     * @param  array<string, string>|null  $is
     */
    private function priceMoved(int $rival, string $item, string $weight, array $needs = [], string $on = '2026-07-01', ?array $is = null): void
    {
        $shown = $this->make(StrategyRivalItem::class, ['strategy_party_id' => $rival, 'kind' => 'product', 'name' => $item, 'folded' => mb_strtolower($item), 'first_seen_on' => '2026-06-01', 'last_seen_on' => '2026-07-01', 'entered_by' => $this->insider->id]);
        $this->make(StrategyRivalChange::class, ['strategy_party_id' => $rival, 'strategy_rival_item_id' => $shown, 'dimension' => 'price', 'kind' => 'price_up', 'nature' => 'observed_change', 'weight' => $weight, 'because' => [],
            'said' => Said::of('strategy_guard.incident', ['title' => $item.': dearer'])->toKept(), 'is' => $is, 'seen_on' => $on, 'digest' => hash('sha256', $rival.$item), 'needs' => $needs]);
    }

    private function pageMoved(int $rival, string $address, string $at = '2026-07-01 08:00:00', string $now = '1.500'): void
    {
        $list = $this->make(StrategyWatchlist::class, ['name' => 'Soap prices', 'created_by' => $this->insider->id, 'owner_id' => $this->insider->id]);
        $item = $this->make(StrategyWatchItem::class, ['strategy_watchlist_id' => $list, 'kind' => 'site', 'way' => 'page', 'name' => 'Soap at Quay', 'address' => $address, 'digest' => hash('sha256', $address), 'origin' => StrategyWatchItem::SEED, 'state' => StrategyWatchItem::WATCHED, 'every_hours' => 48, 'next_at' => '2026-07-08 00:00:00', 'created_by' => $this->insider->id]);
        $this->make(StrategyWatchChange::class, ['strategy_watch_item_id' => $item, 'kind' => 'price', 'about' => 'Rose soap', 'before' => '1.000', 'now' => $now, 'currency' => 'KWD', 'percent' => '50', 'names' => [], 'doubts' => [], 'weight' => 'notable', 'observed_at' => $at]);
    }

    private function gap(string $state, string $since): int
    {
        return $this->make(StrategyMarketGap::class, ['kind' => 'service', 'subject' => 'Refills '.$since, 'found_by' => 'person', 'state' => $state, 'confidence' => Confidence::of(Confidence::MEDIUM, Said::of('strategy_rivals.entered_by_a_person'))->toKept(),
            'identity' => hash('sha256', $since), 'first_seen_on' => $since, 'last_seen_on' => $since, 'decided_by' => $state === StrategyMarketGap::CONFIRMED ? $this->insider->id : null, 'decided_at' => $state === StrategyMarketGap::CONFIRMED ? $since.' 08:00:00' : null]);
    }
}
