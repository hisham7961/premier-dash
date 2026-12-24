<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Look;

use App\Domain\Notifications\NotificationTypes;
use App\Domain\Research\SearchAnswer;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Watching\ChangeInASentence;
use App\Domain\Strategy\Watching\HowItStands;
use App\Domain\Strategy\Watching\WatchesByItself;
use App\Domain\Strategy\Watching\Watchlists;
use App\Domain\Strategy\Watching\WatchVisits;
use App\Http\Support\LookView;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\TestCase;

/** Something is followed for as long as it can be seen, and what cannot be seen is told as that. */
final class WatchingTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    private const PAGE = 'shop.example.test/lipstick';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->profile($this->ours, self::aShop());
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the threshold is 5 percent */
    public static function prices(): array
    {
        return [
            'just under it' => ['4.752', '-4.96', StrategyWatchChange::MINOR],
            'at it' => ['5.250', '5.00', StrategyWatchChange::NOTABLE],
            'just under three times of it' => ['4.255', '-14.90', StrategyWatchChange::NOTABLE],
            'three times of it' => ['4.250', '-15.00', StrategyWatchChange::MAJOR],
        ];
    }

    #[Test]
    #[DataProvider('prices')]
    public function a_price_that_moved_is_told_with_what_it_was_and_weighed_by_its_share(string $now, string $percent, string $weight): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->assertSame('first', $this->visit($item));
        $this->assertSame([], $this->changesOf($item), 'The first look learns what is there and tells nothing.');

        $this->travel(1)->days();
        $this->pageSays(['Velvet Lipstick' => $now]);
        $this->assertSame('changed', $this->visit($item));
        [$one] = $this->changesOf($item);

        $this->assertSame(['price', '5', rtrim(rtrim($now, '0'), '.'), 'KWD', $percent, $weight], [$one->kind, $one->before, rtrim(rtrim($one->now, '0'), '.'), $one->currency, $one->percent, $one->weight]);
        $this->assertStringContainsString('from 5.000 to '.$now.' KWD', ChangeInASentence::of($one)->jsonSerialize()['text']);
        $item->refresh();
        $this->assertSame([1, 2, 12], [$item->changes, $item->visits, $item->every_hours], 'What moves is looked at twice as often.');
        $this->assertSame('5', self::priceIn($item->before));
        $rests = $this->readingAs($this->owner, fn () => app(EvidenceDesk::class)->of($one, $this->owner))->rows;
        $this->assertCount(1, $rests);
        $this->assertSame((int) $one->research_observation_id, (int) $rests[0]->source['observation_id']);
    }

    /** @return array<string, array{0: list<string>, 1: string}> what the page tells of the price, and why it is not taken */
    public static function pricesNobodyCanSee(): array
    {
        return [
            'the product is there and its price is not' => [[], 'price_not_on_the_page'],
            'the page tells two prices for the same product' => [['5.000', '9.500'], 'price_is_unclear'],
        ];
    }

    /** @param  list<string>  $told */
    #[Test]
    #[DataProvider('pricesNobodyCanSee')]
    public function a_price_that_cannot_be_seen_keeps_the_last_one_with_its_day_and_says_why(array $told, string $why): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $seen = $item->refresh()->seen_at;

        $this->travel(3)->days();
        $things = array_map(static fn (array $more): string => '<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Velvet Lipstick', ...$more]).'</script>',
            $told === [] ? [[]] : array_map(static fn (string $price): array => ['offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'KWD']], $told));
        $this->web([self::PAGE => ['body' => '<html lang="en"><head><title>Lamia Beauty</title>'.implode('', $things).'</head><body><h1>Velvet Lipstick</h1><p>Lipstick</p></body></html>']]);
        $this->visit($item);
        $item->refresh();

        $this->assertSame(['not_shown', $why], [$item->last_state, $item->last_reason]);
        $this->assertSame(HowItStands::CANNOT, $this->unattended($this->ours, fn (): string => HowItStands::of($item, $item->watchlist, CarbonImmutable::now())));
        $this->assertSame('5', rtrim(rtrim(self::priceIn($item->now), '0'), '.'));
        $this->assertEquals($seen, $item->seen_at);
    }

    #[Test]
    public function a_price_in_another_currency_is_told_with_both_and_without_a_share(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $this->travel(1)->days();
        $this->web([self::PAGE => ['body' => str_replace('KWD', 'USD', self::shopPage('Lamia Beauty', '<p>Lipstick</p>', ['Velvet Lipstick' => '16.50'])['body'])]]);
        $this->assertSame('changed', $this->visit($item));
        [$one] = $this->changesOf($item);

        $this->assertSame(['price', null, null, StrategyWatchChange::NOTABLE], [$one->kind, $one->percent, $one->currency, $one->weight]);
        $this->assertMatchesRegularExpression('/5\S* KWD.*16\.5\S* USD/', ChangeInASentence::of($one)->jsonSerialize()['text']);
    }

    #[Test]
    public function what_a_followed_word_named_waits_until_it_was_read_and_is_told_when_it_cannot_be(): void
    {
        $pages = [];

        foreach (range(1, 6) as $at) {
            $pages["news.example.test/{$at}"] = ['body' => "<title>Story {$at}</title><p>Cosmetics</p>"];
        }

        $this->web($pages);
        $this->searchFinds(['cosmetics' => ['https://news.example.test/1']]);
        $item = $this->follow(['kind' => 'word', 'name' => 'Cosmetics', 'words' => 'cosmetics', 'country' => 'KW']);
        $this->visit($item);
        $this->searchFinds(['cosmetics' => [...array_map(static fn (string $one): string => 'https://'.$one, array_keys($pages)), 'https://news.example.test/gone']]);

        foreach (range(1, 6) as $_) {
            $this->travel(3)->days();
            $this->visit($item);
        }

        $told = $this->changesOf($item);
        $names = array_merge(...array_map(static fn (StrategyWatchChange $one): array => $one->research_page_version_id === null ? [] : $one->names, $told));
        sort($names);
        $this->assertSame(['Story 2', 'Story 3', 'Story 4', 'Story 5', 'Story 6'], $names, 'Each of them is told, and once.');
        $unread = array_values(array_filter($told, static fn (StrategyWatchChange $one): bool => $one->research_page_version_id === null));
        $this->assertSame([['new_find', 1]], array_map(static fn (StrategyWatchChange $one): array => [$one->kind, $one->how_many], $unread));
        $this->assertStringContainsString('news.example.test/gone', json_encode([$unread[0]->names, ChangeInASentence::of($unread[0])], JSON_UNESCAPED_SLASHES));
        $this->assertSame([], $item->refresh()->now['waiting'] ?? []);
    }

    #[Test]
    public function a_followed_word_shows_the_addresses_of_its_pages_and_how_many_are_kept_beside_what_the_last_search_found(): void
    {
        $all = array_map(static fn (int $at): string => "https://news.example.test/{$at}", range(1, 35));
        $this->searchFinds(['cosmetics' => $all]);
        $item = $this->follow(['kind' => 'word', 'name' => 'Cosmetics', 'words' => 'cosmetics', 'country' => 'KW']);
        $this->visit($item);
        $this->travel(3)->days();
        $this->searchFinds(['cosmetics' => array_slice($all, 0, 2)]);
        $this->visit($item);

        $now = LookView::value($item->refresh(), $item->now);
        $this->assertSame([2, 35], [$now['found'], $now['known']]);
        $this->assertCount(30, array_unique($now['pages']));
        $this->assertSame([], array_diff($now['pages'], $all));
    }

    #[Test]
    public function a_followed_word_keeps_the_four_hundred_addresses_it_saw_last_whatever_their_keys_are(): void
    {
        $item = $this->follow(['kind' => 'word', 'name' => 'Cosmetics', 'words' => 'cosmetics', 'country' => 'KW']);
        $named = static fn (int $from, int $to): array => array_map(static fn (int $at): string => "https://news.example.test/{$at}", range($from, $to));
        // The site is there and has none of these pages.
        $this->web([]);
        $this->searchFinds(['cosmetics' => $named(1, 400)]);
        $this->visit($item);
        $this->travel(3)->days();
        // Named again, and beside them ten that nobody saw before and that cannot be read.
        $this->searchFinds(['cosmetics' => [...$named(1, 200), ...$named(401, 410)]]);

        foreach (range(1, 15) as $_) {
            $this->visit($item);
            $this->travel(3)->days();
        }

        $kept = array_column($item->refresh()->now['addresses'], 'address');
        $this->assertCount(400, $kept);
        $this->assertSame([], array_diff([...$named(1, 200), ...$named(401, 410)], $kept), 'What was seen last stays.');
        $this->assertSame([], array_diff(LookView::value($item, $item->now)['pages'], [...$named(1, 200), ...$named(401, 410)]), 'And stands first.');
    }

    #[Test]
    public function a_page_that_goes_after_a_day_it_did_not_answer_is_told_as_gone_and_once(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'site', 'name' => 'Their shop', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);

        foreach ([503, 410, 410, 410] as $status) {
            $this->travel(8)->days();
            $this->web([self::PAGE => ['status' => $status, 'body' => 'Nothing here']]);
            $this->visit($item);
        }

        $this->assertSame(['gone'], array_map(static fn (StrategyWatchChange $one): string => $one->kind, $this->changesOf($item)));
    }

    #[Test]
    public function what_a_list_leaves_out_is_left_out_of_its_searches_and_below_that_site_too(): void
    {
        $page = static fn (string $title): array => ['body' => "<title>{$title}</title><p>Cosmetics</p>"];
        $this->web(['news.example.test/one' => $page('One'), 'left.example.test/two' => $page('Two'), 'shop.left.example.test/three' => $page('Three')]);
        $this->searchFinds(['cosmetics' => ['https://news.example.test/one']]);
        $item = $this->follow(['kind' => 'word', 'name' => 'Cosmetics', 'words' => 'cosmetics', 'country' => 'KW'], ['left_out' => ['left.example.test']]);
        $this->visit($item);
        $this->travel(3)->days();
        $this->searchFinds(['cosmetics' => ['https://news.example.test/one', 'https://left.example.test/two', 'https://shop.left.example.test/three']]);
        $this->visit($item);

        $this->assertSame([], $this->changesOf($item));
        $this->assertSame([], array_values(array_filter($this->asked(), static fn (string $one): bool => str_contains($one, 'left.example.test'))));
    }

    #[Test]
    public function a_price_that_is_gone_from_the_page_is_no_price_of_nought(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000', 'Matte Lipstick' => '4.000']);
        $item = $this->follow(['kind' => 'site', 'name' => 'Their shop', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $this->travel(3)->days();
        $this->pageSays(['Velvet Lipstick' => '5.000', 'Satin Lipstick' => '6.000']);
        $this->visit($item);
        $changes = array_column(array_map(static fn (StrategyWatchChange $one): array => [$one->kind, $one->names, $one->now], $this->changesOf($item)), null, 0);

        $this->assertSame([['Satin Lipstick'], ['Matte Lipstick'], null], [$changes['new_item'][1], $changes['item_not_shown'][1], $changes['item_not_shown'][2]]);
        $this->assertCount(2, $changes);
    }

    #[Test]
    public function what_rests_is_looked_at_less_and_less_and_never_less_than_once_a_month(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $hours = [];

        for ($at = 0; $at < 10; $at++) {
            $this->travel(31)->days();
            $this->assertSame('same', $this->visit($item));
            $hours[] = $item->refresh()->every_hours;
        }

        $this->assertSame([36, 54, 81, 121, 181, 271, 406, 609, 720, 720], $hours);
        $this->unattended($this->ours, fn () => app(Watchlists::class)->changeItem($item, ['asked_hours' => 12], $this->owner));
        $this->travel(1)->days();
        $this->visit($item);
        $this->assertSame(12, $item->refresh()->every_hours, 'An hour a person asked for stays.');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function whatSaysNo(): array
    {
        return [
            'a wall' => [['status' => 403, 'body' => 'no'], 'blocked', HowItStands::CANNOT],
            'a site that asks not to be read' => [['robots' => "User-agent: *\nDisallow: /"], 'refused', HowItStands::CANNOT],
            'a page that is not there' => [['status' => 404, 'body' => ''], 'gone', HowItStands::CANNOT],
        ];
    }

    /** @param  array<string, mixed>  $page */
    #[Test]
    #[DataProvider('whatSaysNo')]
    public function what_cannot_be_seen_says_so_and_keeps_what_was_seen_last(array $page, string $state, string $stands): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $seen = $item->refresh()->seen_at;
        $this->travel(9)->days();
        $this->web(isset($page['robots']) ? ['shop.example.test/robots.txt' => ['body' => $page['robots'], 'headers' => ['Content-Type' => 'text/plain']]] : [self::PAGE => $page]);

        $this->assertSame('no_answer', $this->visit($item));
        $item->refresh();
        $this->assertSame([$state, 1, $stands], [$item->last_state, $item->failures, HowItStands::of($item, $item->watchlist()->withoutGlobalScopes()->first(), CarbonImmutable::now())]);
        $this->assertTrue($seen->equalTo($item->seen_at));
        $this->assertSame('5', self::priceIn($item->now));
        $this->assertSame([], $this->changesOf($item), 'One no is no news.');
    }

    #[Test]
    public function a_change_on_a_page_is_told_to_every_piece_with_the_fact_it_was_read_from(): void
    {
        $heard = new \ArrayObject;
        $this->app->instance('look.ear', new readonly class($heard) implements HearsOfAChange
        {
            public function __construct(private \ArrayObject $heard) {}

            public function changed(LegalEntity $company, Change $change): void
            {
                $this->heard->append([(int) $company->id, $change]);
            }
        });
        $this->app->tag('look.ear', HearsOfAChange::class);
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $this->travel(1)->days();
        $this->pageSays(['Velvet Lipstick' => '4.000']);
        $this->visit($item);
        $public = array_values(array_filter($heard->getArrayCopy(), static fn (array $one): bool => $one[1]->kind === Change::PUBLIC));

        $this->assertCount(1, $public);
        $this->assertSame([(int) $this->ours->id, 'research_observations', (int) $this->changesOf($item)[0]->research_observation_id, ['change:price', 'watched:price']], [$public[0][0], $public[0][1]->recordType, $public[0][1]->recordId, $public[0][1]->about]);
    }

    #[Test]
    public function a_followed_word_tells_a_new_page_once_it_was_read(): void
    {
        $this->web(['news.example.test/one' => ['body' => '<title>Old news</title><p>Cosmetics</p>'], 'news.example.test/two' => ['body' => '<title>A new law for cosmetics</title><p>Cosmetics</p>']]);
        $this->searchFinds(['cosmetics' => ['https://news.example.test/one']]);
        $item = $this->follow(['kind' => 'word', 'name' => 'Cosmetics', 'words' => 'cosmetics', 'country' => 'KW']);
        $this->assertSame('first', $this->visit($item));
        $this->assertSame(['cosmetics Kuwait'], $this->searched->getArrayCopy());

        $this->travel(3)->days();
        $this->searchFinds(['cosmetics' => ['https://news.example.test/one', 'https://news.example.test/two', 'https://news.example.test/gone']]);
        $this->visit($item);
        [$one] = $this->changesOf($item);
        $this->assertSame(['new_find', 1, ['A new law for cosmetics']], [$one->kind, $one->how_many, $one->names], 'What could not be read is not told as news.');
    }

    #[Test]
    public function without_a_way_to_search_a_followed_word_cannot_be_followed(): void
    {
        $this->searchFinds(new SearchAnswer(SearchAnswer::NO_PROVIDER, reason: 'no_lists_entered'));
        $item = $this->follow(['kind' => 'word', 'name' => 'Cosmetics']);
        $this->visit($item);
        $item->refresh();
        $this->assertSame([HowItStands::CANNOT, null], [HowItStands::of($item, $item->watchlist()->withoutGlobalScopes()->first(), CarbonImmutable::now()), $item->seen_at]);
    }

    #[Test]
    public function a_worker_may_ask_the_compliance_center_about_a_law_with_nobody_signed_in(): void
    {
        $item = $this->follow(['kind' => 'law', 'name' => 'Rules in Kuwait', 'country' => 'KW']);
        $seen = $this->visit($item);

        $this->assertNotSame(LegalStanding::NOT_PERMITTED, $this->unattended($this->ours, fn (): string => $item->fresh()->now['state']));
        $this->assertSame([], $this->changesOf($item));
    }

    #[Test]
    public function a_law_is_read_from_the_compliance_center_and_told_only_to_whoever_may_read_it_there(): void
    {
        $law = fn (string $state, int $version): mixed => $this->mock(ReadsTheLaw::class)->shouldReceive('standing')
            ->andReturn(new LegalStanding($state, references: [new LegalReference('legal_rule_versions', 7, $version, 'A rule', 'قاعدة', '/legal/rules/versions/7')], asOf: '2027-06-01'));
        $law(LegalStanding::CLEAR, 1);
        $item = $this->follow(['kind' => 'law', 'name' => 'Rules in Kuwait', 'country' => 'KW']);
        $this->visit($item);
        $law(LegalStanding::BLOCKED, 2);
        $this->visit($item);
        [$one] = $this->changesOf($item);

        $this->assertSame(['law', LegalStanding::CLEAR, LegalStanding::BLOCKED, StrategyWatchChange::MAJOR], [$one->kind, $one->before, $one->now, $one->weight]);
        $this->assertStringContainsString('Kuwait', ChangeInASentence::of($one)->in('en'));
        $this->assertFalse($this->readingAs($this->insider, fn () => StrategyWatchItem::query()->whereKey($item->id)->exists()));
        $this->assertTrue($this->readingAs($this->owner, fn () => StrategyWatchItem::query()->whereKey($item->id)->exists()));
    }

    #[Test]
    public function the_turn_takes_what_matters_first_and_leaves_alone_what_rests(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $follow = fn (string $path, array $with = []): StrategyWatchItem => $this->follow(['kind' => 'site', 'name' => $path, 'address' => "https://shop.example.test/{$path}", ...$with]);
        [$low, $high, $rests, $paused] = [$follow('low', ['priority' => 'low']), $follow('high', ['priority' => 'high']), $follow('rests'), $follow('paused')];
        $who = $this->known($this->ours);
        $lists = app(Watchlists::class);
        $this->unattended($this->ours, function () use ($lists, $who, $rests, $paused): void {
            $this->assertSame(['a_day_to_come'], $lists->turnItem($rests, $who, StrategyWatchItem::SNOOZED, now()->subDay()->toDateString(), null, $this->owner));
            $this->assertSame([], $lists->turnItem($rests, $who, StrategyWatchItem::SNOOZED, now()->addDays(3)->toDateString(), null, $this->owner));
            $lists->turnItem($paused, $who, StrategyWatchItem::PAUSED, null, 'They are moving', $this->owner);
        });
        $turn = app(WatchesByItself::class);
        $told = $this->unattended($this->ours, fn () => $turn->take(new Turn($this->ours, 'x', now()->addMinute()->toImmutable())));
        $paths = array_values(array_unique(array_filter(array_map(static fn (string $one): string => substr($one, strrpos($one, '/') + 1), $this->asked()), static fn (string $one): bool => $one !== 'robots.txt')));

        $this->assertSame(['high', 'low'], $paths);
        $this->assertSame(2, $told->counts['no_answer']);
        $this->travel(4)->days();
        $this->assertNotNull($this->unattended($this->ours, fn () => $turn->dueSlot($this->ours, CarbonImmutable::now())));
        $this->unattended($this->ours, fn () => $turn->take(new Turn($this->ours, 'y', now()->addMinute()->toImmutable())));
        $this->assertSame([StrategyWatchItem::WATCHED, null, StrategyWatchItem::PAUSED], [$rests->refresh()->state, $rests->snoozed_until, $paused->refresh()->state]);
    }

    #[Test]
    public function what_rests_until_a_day_is_looked_at_from_the_first_hour_of_that_day_where_the_company_is(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $this->travelTo(CarbonImmutable::parse('2027-06-10 09:00:00', 'UTC'));
        $item = $this->follow(['kind' => 'site', 'name' => 'rests', 'address' => 'https://shop.example.test/rests']);
        $this->unattended($this->ours, fn () => app(Watchlists::class)->turnItem($item, $this->known($this->ours), StrategyWatchItem::SNOOZED, '2027-06-12', null, $this->owner));

        // Half past midnight in Kuwait is still the evening before in UTC.
        $this->travelTo(CarbonImmutable::parse('2027-06-11 21:30:00', 'UTC'));
        $turn = app(WatchesByItself::class);
        $this->assertNotNull($this->unattended($this->ours, fn () => $turn->dueSlot($this->ours, CarbonImmutable::now('Asia/Kuwait'))));
        $this->unattended($this->ours, fn () => $turn->take(new Turn($this->ours, 'x', now()->addMinute()->toImmutable())));
        $this->assertSame(StrategyWatchItem::WATCHED, $item->refresh()->state);
    }

    #[Test]
    public function a_list_reads_no_more_in_a_month_than_it_was_given(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE], ['pages_a_month' => 1]);
        $this->travelTo(CarbonImmutable::parse('2027-06-10 09:00:00', 'UTC'));
        $this->visit($item);
        $this->travel(2)->days();
        $this->assertSame('held', $this->visit($item));
        $item->refresh();
        $this->assertSame(['held', 'list_budget_used_up', '2027-07-01'], [$item->last_state, $item->last_reason, $item->next_at->setTimezone('Asia/Kuwait')->toDateString()]);
        $this->assertSame([1, 1], [$item->cost['pages'], $item->visits]);
    }

    #[Test]
    public function a_change_that_was_seen_is_never_rewritten(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Velvet Lipstick', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $this->travel(1)->days();
        $this->pageSays(['Velvet Lipstick' => '4.000']);
        $this->visit($item);

        $this->expectException(QueryException::class);
        $this->unattended($this->ours, fn () => $this->changesOf($item)[0]->forceFill(['now' => '3.000'])->save());
    }

    #[Test]
    public function a_change_is_told_from_the_weight_on_that_the_list_asks_for_and_once(): void
    {
        $this->pageSays(['Velvet Lipstick' => '5.000', 'Matte Lipstick' => '4.000']);
        $item = $this->follow(['kind' => 'price', 'name' => 'Lamia Beauty', 'address' => 'https://'.self::PAGE]);
        $this->visit($item);
        $tell = fn (): array => array_values(Notification::query()->where('type', NotificationTypes::STRATEGY_WATCH_CHANGE)->where('user_id', $this->owner->id)->orderBy('id')->pluck('body')->all());
        $this->artisan('notifications:evaluate --type='.NotificationTypes::STRATEGY_WATCH_CHANGE)->assertSuccessful();

        $this->travel(1)->days();
        $this->pageSays(['Velvet Lipstick' => '4.700', 'Matte Lipstick' => '4.000']);
        $this->visit($item);
        $this->artisan('notifications:evaluate --type='.NotificationTypes::STRATEGY_WATCH_CHANGE)->assertSuccessful();
        $this->assertSame([], $tell(), 'Six percent is less than this list wants to hear of.');

        $this->travel(1)->days();
        $this->pageSays(['Velvet Lipstick' => '2.350', 'Matte Lipstick' => '2.000']);
        $this->visit($item);
        $this->artisan('notifications:evaluate --type='.NotificationTypes::STRATEGY_WATCH_CHANGE)->assertSuccessful();
        $this->artisan('notifications:evaluate --type='.NotificationTypes::STRATEGY_WATCH_CHANGE)->assertSuccessful();
        $this->assertSame(['Velvet Lipstick went from 4.700 to 2.350 KWD, down 50%. Other changes: 1.'], $tell());
    }

    /** @param  array<string, string>  $prices */
    private function pageSays(array $prices): void
    {
        $this->web([self::PAGE => self::shopPage('Lamia Beauty', '<p>Lipstick</p>', $prices)]);
    }

    /**
     * @param  array<string, mixed>  $what
     * @param  array<string, mixed>  $list
     */
    private function follow(array $what, array $list = []): StrategyWatchItem
    {
        return $this->unattended($this->ours, function () use ($what, $list): StrategyWatchItem {
            $who = $this->known($this->ours);
            $its = StrategyWatchlist::query()->first() ?? app(Watchlists::class)->make($who, ['name' => 'Rivals', ...$list], $this->owner);
            [$item, $problems] = app(Watchlists::class)->follow($its, $who, $what, $this->owner);
            $this->assertSame([], $problems);

            return $item->refresh();
        });
    }

    /** @param  array<string, mixed>  $value */
    private static function priceIn(array $value): string
    {
        return array_column($value['facts'], 'value', 'what')['price'];
    }

    private function visit(StrategyWatchItem $item): string
    {
        return $this->unattended($this->ours, fn () => app(WatchVisits::class)->visit(StrategyWatchItem::query()->whateverItNeeds()->with('watchlist')->findOrFail($item->id), $this->known($this->ours)));
    }

    /** @return list<StrategyWatchChange> */
    private function changesOf(StrategyWatchItem $item): array
    {
        return $this->unattended($this->ours, fn () => StrategyWatchChange::query()->whateverItNeeds()->where('strategy_watch_item_id', $item->id)->orderBy('id')->get()->all());
    }
}
