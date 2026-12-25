<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Presence\PresenceTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Models\ResearchHost;
use App\Models\StrategyPresenceFinding as Finding;
use App\Models\StrategyPresencePlace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** A look that learned nothing changes nothing, holds up nobody else, and is told as that. */
final class WhatWasNotReadTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    private const ROSE = 'rosalie.example.test/products/rose';

    private const FEED = 'www.youtube.com/feeds/videos.xml?channel_id=UCinvented0000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->travelTo('2027-06-14 06:00:00');
    }

    #[Test]
    public function a_site_is_gone_through_every_week_while_somebody_knocks_four_times_a_day(): void
    {
        $this->web($this->shop());
        $this->present($this->ours);
        $zone = $this->unattended($this->ours, fn (): string => app(EntityClock::class)->zoneOf($this->ours)['zone']);
        $walks = [];

        foreach (range(14, 30) as $day) {
            foreach ([0, 3, 6, 12, 18] as $hour) {
                $this->travelTo(CarbonImmutable::parse("2027-06-$day $hour:05:00", $zone)->utc());

                foreach (app(Turns::class)->due($this->ours) as $one) {
                    if (in_array($one['part']->name(), ['strategy.presence.door', 'strategy.presence.read'], true)) {
                        app(Turns::class)->take((int) $this->ours->id, $one['part']->name(), $one['slot']);
                    }
                }

                $at = $this->unattended($this->ours, static fn (): ?CarbonImmutable => StrategyPresencePlace::query()->where('kind', 'site')->first()?->walked_at);
                $at !== null && $walks[$at->setTimezone($zone)->toDateString()] = true;
            }
        }

        $this->assertSame(['2027-06-14', '2027-06-21', '2027-06-28'], array_keys($walks));
    }

    #[Test]
    public function a_site_that_is_down_stays_told_as_down_and_its_old_pages_are_not_those_of_today(): void
    {
        $this->web($this->shop([self::ROSE => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.900')]]));
        $this->present($this->ours);
        $this->lookAround();

        $this->web(['rosalie.example.test/' => ['status' => 503]]);
        $this->travelTo('2027-06-21 00:00:00');
        $this->knock('a');
        $this->assertSame([['open', '2027-06-21']], $this->kept('site_does_not_answer'));

        $this->travelTo('2027-06-21 06:30:00');
        $this->lookAround();
        $this->assertSame([['open', '2027-06-21']], $this->kept('site_does_not_answer'));
        $this->assertSame([['open', '2027-06-14']], $this->kept('price_differs'));
        $this->say('GET')->assertOk()->assertJsonPath('data.open_findings.critical', 1);
        $this->assertSame('strategy_presence.score.a_site_is_down', $this->say('GET', 'score')->json('data.score.blockers.0.key'));

        // Another profile holds the same old pages against itself, and says nothing new of the door.
        $this->unattended($this->ours, fn (): int => app(PresenceAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours), anew: true));
        $this->assertSame([[['open', '2027-06-21']], [['open', '2027-06-14']]], [$this->kept('site_does_not_answer'), $this->kept('price_differs')]);

        // Weeks later what was read once is no part of a score any more, and what was found stays found.
        $this->travelTo('2027-08-20 06:30:00');
        $this->lookAround();
        $basis = $this->say('GET', 'score')->assertOk()->json('data.basis');
        $this->assertSame(array_fill(0, 2, 'strategy_presence.score.unknown.not_walked_lately'), [$basis['sites']['said']['key'], $basis['content']['said']['key']]);
        $this->assertSame([['open', '2027-06-14']], $this->kept('price_differs'));
    }

    #[Test]
    public function what_stood_on_a_page_that_did_not_come_is_still_open_and_is_over_once_the_page_shows_it_no_more(): void
    {
        $this->web($this->shop([self::ROSE => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.900')]]));
        $this->present($this->ours);
        $this->lookAround();

        foreach (['2027-06-22' => 503, '2027-06-30' => 403, '2027-07-30' => 403] as $day => $status) {
            $this->web($this->shop([self::ROSE => ['status' => $status]]));
            $this->travelTo($day.' 06:00:00');
            $this->lookAround();
            $this->assertSame([['open', '2027-06-14']], $this->kept('price_differs'), (string) $day);
        }

        $this->web($this->shop());
        $this->travelTo('2027-08-07 06:00:00');
        $this->lookAround();
        $this->assertSame([['cleared', '2027-06-14']], $this->kept('price_differs'));
    }

    #[Test]
    public function a_walk_that_was_cut_short_answers_no_question_about_the_whole_site(): void
    {
        $home = ['body' => $this->page('Rosalie', ['/products/rose' => 'Rose', '/products/lily' => 'Lily'])];
        $this->web($this->shop(['rosalie.example.test/' => $home]));
        $this->present($this->ours);
        $this->lookAround();
        $before = $this->kept('rule_not_seen');
        $this->assertNotEmpty($before);

        $this->web(['rosalie.example.test/' => $home, self::ROSE => ['status' => 503]]);
        $this->travelTo('2027-06-22 06:00:00');
        $this->lookAround();
        $this->assertSame(array_fill(0, count($before), 'open'), array_column($this->kept('rule_not_seen'), 0));

        // One page is enough to see that a rule is there after all.
        $this->web($this->shop(['rosalie.example.test/' => ['body' => $this->page('Rosalie', ['/products/rose' => 'Rose', '/products/lily' => 'Lily', '/policies/returns' => 'Returns'])], self::ROSE => ['status' => 503]]));
        $this->travelTo('2027-06-30 06:00:00');
        $this->lookAround();
        $this->assertSame(['returns'], $this->unattended($this->ours, static fn (): array => Finding::query()->where('kind', 'rule_not_seen')->where('state', 'cleared')->pluck('subject')->all()));
    }

    #[Test]
    public function a_site_that_rests_or_is_paused_keeps_no_other_site_and_no_channel_waiting(): void
    {
        $this->web([...$this->shop(), 'one.test/' => ['body' => $this->page('One')], self::FEED => ['body' => $this->films(['aa1' => ['How to', '2027-06-10', 40]])]]);
        $this->present($this->ours, [Section::ASSETS => [
            $this->states('assets.one', ['id' => 1, 'kind' => 'website', 'address' => 'https://one.test/', 'name' => 'One']),
            $this->states('assets.shop', ['id' => 2, 'kind' => 'website', 'address' => self::SHOP, 'name' => 'Our shop']),
            $this->states('assets.films', ['id' => 3, 'kind' => 'youtube', 'address' => self::FILMS, 'name' => 'Our films']),
        ]]);
        $this->unattended($this->ours, fn () => app(PresencePlaces::class)->follow(app(CompanyKnowledge::class)->of($this->ours)));
        ResearchHost::query()->updateOrCreate(['host' => 'one.test'], ['rests_until' => '2027-07-14 00:00:00', 'failures' => 9]);

        $told = $this->lookAround();
        $this->assertSame([1, 1, false], [$told['sites'], $told['channels'], $told['is_over']]);
        $this->travelTo('2027-06-14 12:00:00');
        $this->assertSame(['asked' => 1, 'silent' => 0, 'is_over' => false], $this->knock('b'));
        $states = $this->unattended($this->ours, static fn (): array => StrategyPresencePlace::query()->pluck('state', 'host')->all());
        ksort($states);
        $this->assertSame(['one.test' => 'paused', 'rosalie.example.test' => 'unchanged', 'youtube.com' => 'read'], $states);
        $this->assertSame([], array_filter($this->asked(), static fn (string $one): bool => str_contains($one, 'one.test')));
    }

    #[Test]
    public function visits_that_learned_nothing_are_in_no_share_and_are_told_beside_it(): void
    {
        $this->web($this->shop());
        $this->present($this->ours);
        $this->lookAround();
        $this->web(['rosalie.example.test/' => ['status' => 503]]);

        foreach (range(15, 18) as $day) {
            foreach ([0, 6, 12, 18] as $hour) {
                $this->travelTo(sprintf('2027-06-%d %02d:00:00', $day, $hour));
                $this->knock("$day.$hour");
            }
        }

        $seen = $this->say('GET', 'sites/'.$this->placeOf('site')->id)->assertOk()->json('data.availability');
        // One walk and sixteen knocks, each of them there, whether or not somebody was let ask.
        $this->assertSame([17, 1], [$seen['visits'], $seen['answered']]);
        $this->assertGreaterThan(0, $seen['not_known']);
        $this->assertSame(17, $seen['known'] + $seen['not_known']);
        $this->assertSame('strategy_presence.availability.and_some_unknown', $seen['said']['key']);
        $this->say('GET')->assertOk()->assertJsonPath('data.sites.0.answered.known', $seen['known']);
    }

    #[Test]
    public function a_shop_that_shuts_us_out_is_not_known_to_be_open_and_the_tower_calls_nothing_good(): void
    {
        $this->web(['rosalie.example.test/' => ['status' => 403], self::FEED => ['body' => $this->films(['aa1' => ['How to', '2027-06-10', 40]])]]);
        $this->present($this->ours);
        $this->lookAround();
        $ask = new TowerAsk($this->unattended($this->ours, fn () => app(CompanyKnowledge::class)->of($this->ours)), $this->insider, DateRange::of('2027-06-01', '2027-06-30'));
        $card = $this->readingAs($this->insider, static fn () => app(PresenceTold::class)->cards($ask)[0]);
        $this->assertSame(['unknown', 'strategy_presence.tower.shut_to_us', '0'], [$card->state, $card->said->key, $card->coverage]);
        $this->say('GET')->assertOk()->assertJsonPath('data.sites.0.answered.percent', null)->assertJsonPath('data.sites.0.answered.said.key', 'strategy_presence.availability.shut_out');
    }

    #[Test]
    public function what_was_found_on_a_site_is_told_elsewhere_with_the_name_of_the_site(): void
    {
        $this->web($this->shop(['rosalie.example.test/contact' => ['status' => 404]]));
        $this->present($this->ours);
        $this->lookAround();
        Finding::query()->withoutGlobalScopes()->where('state', Finding::OPEN)->update(['severity' => 'high']);
        $told = $this->unattended($this->ours, fn (): array => app(PresenceTold::class)->standing(app(CompanyKnowledge::class)->of($this->ours)));
        $found = array_values(array_filter($told, static fn (BriefFact $one): bool => $one->said->key === 'strategy_presence.waits.finding'));
        $this->assertNotSame([], $found);

        foreach ($found as $one) {
            $this->assertSame('rosalie.example.test', $one->said->with['where']);
            $this->assertStringContainsString('rosalie.example.test', $one->said->in('ar'));
        }
    }

    #[Test]
    public function pages_that_nobody_could_read_are_neither_sound_nor_wrong_and_their_number_is_told(): void
    {
        $this->web($this->shop([self::ROSE => ['status' => 403], 'rosalie.example.test/products/lily' => ['status' => 403], 'rosalie.example.test/contact' => ['status' => 404]]));
        $this->present($this->ours);
        $this->lookAround();
        $basis = $this->say('GET', 'score')->assertOk()->json('data.basis.sites');
        // Eight pages: two shut us out, one is gone, five came.
        $this->assertSame([5, 6], [$basis['some'], $basis['of']]);
        $this->assertMatchesRegularExpression('/^5 of 6 .* 2 more .* 14 June 2027/', $basis['said']['text']);
    }

    #[Test]
    public function an_old_post_from_an_export_says_nothing_of_the_weeks_nobody_saw(): void
    {
        $films = [];

        foreach (range(4, 13) as $day) {
            $films["aa$day"] = ['How to use soap', sprintf('2027-06-%02d', $day), 40];
        }

        $this->web([...$this->shop(), self::FEED => ['body' => $this->films($films)]]);
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->placeOf('youtube')->id;
        $before = $this->say('GET', "channels/$id")->assertOk()->json('data.rhythm');
        $this->assertSame(['2027-06-04', 10, 2, 2], [$before['since'], $before['posts'], $before['weeks'], $before['weeks_with_a_post']]);

        $file = UploadedFile::fake()->createWithContent('top.csv', "date,url,title,views\n2027-03-20,https://www.youtube.com/watch?v=old1,Our best film,90000\n");
        $this->actingAs($this->insider)->post('/api/v1/strategy/companies/'.$this->ours->id."/presence/channels/$id/exports", ['file' => $file, 'kind' => 'figures', 'taken_from' => 'studio'], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame($before, $this->say('GET', "channels/$id")->json('data.rhythm'));
        $this->unattended($this->ours, fn (): int => app(PresenceAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours)));
        $this->assertNotContains('publish_steadily', array_column($this->say('GET', 'advice?area=content')->json('data'), 'kind'));
    }

    /** @return array<string, mixed> */
    private function knock(string $slot): array
    {
        return $this->unattended($this->ours, fn (): array => app(PresenceAtWork::class)->knock(app(CompanyKnowledge::class)->of($this->ours), $slot, now()->addMinutes(5)->toDateTimeImmutable()));
    }

    /** @return list<array{0: string, 1: string}> the state and the last day of each finding of a kind */
    private function kept(string $kind): array
    {
        return $this->unattended($this->ours, static fn (): array => Finding::query()->where('kind', $kind)->orderBy('id')->get()->map(static fn (Finding $one): array => [$one->state, $one->last_seen_on->toDateString()])->all());
    }
}
