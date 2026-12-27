<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Technology;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Contracts\AiCost;
use App\Domain\Enterprise\Contracts\Promised;
use App\Domain\Enterprise\Contracts\SaysWhatWasPromised;
use App\Domain\Enterprise\Contracts\TellsWhatAiCost;
use App\Domain\Enterprise\Technology\Views\ServicesView;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TechnologyWorld;
use Tests\TestCase;

/** What services cost, what is used of them and how they held, worked out by hand beside what the pages say. */
final class WhatServicesCostAndHowTheyHoldTest extends TestCase
{
    use AsksForFigures;
    use RefreshDatabase;
    use TechnologyWorld;

    private const array OF_IT = ['currency' => 'USD'];

    private ConnectSource $teller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-20T10:00:00Z');
        $this->openTheEnterprise([self::VIEW, P::TARGETS_VIEW, P::LEGAL_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS]);
        $this->everythingIsReadSince('2026-01-01');
        $this->teller = $this->teller($this->ownBooks);
    }

    /**
     * @param  array<string, mixed>  $as
     * @return array<string, mixed>
     */
    private static function told(string $key, string $day, array $as): array
    {
        return $as + ['key' => $key, 'seen_at' => $day.'T12:00:00Z', 'on_day' => $day, 'project_key' => 'Lantern'];
    }

    /** @param  array<string, mixed>  $as */
    private static function cost(string $key, string $day, string $amount, array $as = []): array
    {
        return self::told($key, $day, $as + ['service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'usage', 'amount' => $amount, 'currency' => 'USD']);
    }

    /** 1,000 at 29 bring 29,000. Each costs 8, and 4,000 come anyway: 17,000 is left of 12,000 of costs, and 191 of them carry what comes anyway. */
    #[Test]
    public function a_thousand_subscriptions_leave_what_a_pencil_says(): void
    {
        $this->thousand($this->ownBooks, $this->teller);
        $told = $this->look('plans', $this->ownBooks, self::OF_IT);

        $this->assertSame(['from' => '29000 USD', 'grows' => '-8000 USD', 'anyway' => '-4000 USD', 'to' => '17000 USD'], self::steps($told, 'one_month'));
        $this->assertSame(['1000', '29000 USD', '8000 USD', '4000 USD', '17000 USD', '21 USD'], current(self::rows($told, 'by_plan', 'subscribers', 'monthly', 'grows', 'anyway', 'leaves', 'left_of_one')));
        $this->assertSame('191', self::tiles($told)['break_even'] ?? json_encode(self::tiles($told)));
    }

    /** 90 less a credit of 20, 30 of the network, and 5 in a currency nobody told a rate of. */
    #[Test]
    public function what_a_cloud_costs_stands_by_service_and_project_with_what_stands_idle_and_which_seats_are_empty(): void
    {
        $this->tells($this->teller, 'cost_lines', [
            self::cost('a', '2026-05-02', '90'), self::cost('b', '2026-05-03', '30', ['service' => 'Invented network', 'category' => 'network', 'project_key' => null, 'tags' => ['team' => 'light']]),
            self::cost('c', '2026-05-04', '-20', ['kind' => 'credit', 'category' => 'credit']), self::cost('d', '2026-05-05', '5', ['currency' => 'XTS', 'service' => 'Invented mail']), self::cost('before', '2026-04-20', '45'),
        ]);
        $this->tells($this->teller, 'usage_days', array_map(static fn (int $n): array => self::told("cpu-{$n}", sprintf('2026-05-%02d', $n), ['measure' => 'cpu', 'value' => '1', 'resource_key' => 'srv-1']), range(1, 20)));
        $this->tells($this->teller, 'resources', [
            self::told('srv-1', '2026-05-19', ['kind' => 'server', 'name' => 'Invented server 1', 'state' => 'on', 'cpu' => '2', 'disk_gb' => 80, 'price_month' => '96', 'currency' => 'USD']), self::told('srv-2', '2026-05-19', ['kind' => 'server', 'name' => 'Invented server 2', 'state' => 'on', 'cpu' => '4', 'price_month' => '50', 'currency' => 'USD']),
            self::told('lic-1', '2026-05-19', ['kind' => 'seat_plan', 'name' => 'Invented drawing tool', 'state' => 'on', 'seats' => 25, 'seats_used' => 9, 'price_month' => '300', 'currency' => 'USD', 'renews_on' => '2026-06-04']),
        ]);

        $told = $this->look('clouds', $this->ownBooks, self::OF_IT);
        $this->assertSame([['Invented hosting', '70 USD'], ['Invented network', '30 USD'], ['Invented mail', '-']], array_values(self::rows($told, 'by_service', 'service_name', 'cost')));
        $this->assertSame([['Invented drawing tool', '192 USD'], ['Invented server 1', '96 USD']], array_values(self::rows($told, 'idle', 'name', 'a_month')));
        $this->assertSame([['team = light', '30 USD']], array_values(self::rows($told, 'labels', 'label', 'cost')));

        $seats = $this->look('licences', $this->ownBooks, self::OF_IT);
        // 16 of 25 seats are empty: 300 × 16 ÷ 25.
        $this->assertSame([['Invented drawing tool', '25', '9', '300 USD', '192 USD', '2026-06-04']], array_values(self::rows($seats, 'licences', 'name', 'seats', 'seats_used', 'a_month', 'for_empty', 'renews')));
    }

    /** 900 of 1,000 calls that are allowed, 45 of them failed. The interface nobody tells a limit of has none. */
    #[Test]
    public function an_interface_is_told_beside_its_limit_and_one_without_a_limit_says_so(): void
    {
        $this->tells($this->teller, 'usage_days', [
            self::told('calls', '2026-05-03', ['measure' => 'calls', 'value' => '900', 'limit' => '1000']), self::told('failed', '2026-05-03', ['measure' => 'failed_calls', 'value' => '45']),
            self::told('mail', '2026-05-03', ['measure' => 'tokens_in', 'value' => '12']), self::told('mail-2', '2026-05-04', ['measure' => 'tokens_in', 'value' => '8']),
        ]);

        $this->projectsOf($this->ownBooks);

        $told = $this->look('interfaces', $this->ownBooks, self::OF_IT);
        $this->assertSame([['Lantern', '900', '5', '90']], array_values(self::rows($told, 'interfaces', 'project', 'calls', 'failed_share', 'of_limit')));
        $this->assertContains(['20', '-'], array_values(self::rows($told, 'measures', 'used', 'of_limit')));
    }

    /** Watched for a fifth of a day and up all of it: up for all that was watched, and never said to have held its promise. */
    #[Test]
    public function a_service_watched_for_a_fifth_of_a_day_kept_no_promise_and_one_down_too_long_broke_it(): void
    {
        $this->tells($this->teller, 'service_checks', [
            self::told('a', '2026-05-04', ['service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 17_280, 'up_seconds' => 17_280, 'down_seconds' => 0]),
            self::told('b', '2026-05-04', ['service_key' => 'shop', 'name' => 'Invented shop', 'watched_seconds' => 86_400, 'up_seconds' => 85_800, 'down_seconds' => 600, 'calls' => 1_000, 'errors' => 25]),
        ]);
        $source = (int) $this->teller->id;
        $this->app->when(ServicesView::class)->needs('$promised')->give(static fn (): array => [new readonly class($source) implements SaysWhatWasPromised
        {
            public function __construct(private int $source) {}

            public function of(int $company): array
            {
                return [new Promised($this->source, 'api', '99.9', 'Invented terms A'), new Promised($this->source, 'shop', '99.9', 'Invented terms B')];
            }
        }]);

        $told = $this->look('services', $this->ownBooks, ['start' => '2026-05-04', 'end' => '2026-05-04']);
        $this->assertSame([['Invented shop', '99.305555', '100', '10', '2.5'], ['Invented api', '100', '20', '0', '-']], array_values(self::rows($told, 'services', 'name', 'uptime', 'watched', 'down', 'errors')));
        // 99.9 % of a day leaves 86 seconds.
        $promises = array_column(self::rows($told, 'promises', 'where', 'allowed', 'kept_state'), null, 0);
        $this->assertSame(['Invented terms A', '1', 'Not known'], $promises['Invented terms A'] ?? $promises);
        $this->assertSame(['Invented terms B', '1', 'Broken'], $promises['Invented terms B']);
    }

    /** The monitor has told nothing since the third: whatever is said is said to be old, no service is told to be down, and none to be up. */
    #[Test]
    public function a_monitor_that_fell_silent_is_told_to_be_silent_and_reports_no_outage(): void
    {
        $this->tells($this->teller, 'service_checks', [self::told('a', '2026-05-03', ['service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 86_400, 'up_seconds' => 86_400, 'down_seconds' => 0])]);
        $told = $this->look('services', $this->ownBooks, ['start' => '2026-05-10', 'end' => '2026-05-15']);

        $this->assertSame([['Invented api', '-', '0', 'Not watched']], array_values(self::rows($told, 'services', 'name', 'uptime', 'watched', 'service')));
        $this->assertStringNotContainsStringIgnoringCase('down', json_encode($told['blocks']['look_at'] ?? []));
        $this->assertArrayNotHasKey('incidents', $told['blocks']);
        $this->assertSame(['uptime' => '-', 'down' => '-', 'open' => '-'], array_intersect_key(self::tiles($told), ['uptime' => 0, 'down' => 0, 'open' => 0]));
    }

    /** The ledger has 4.00 of the model provider and its bill says 5.00: a fifth is not in the ledger, and nothing of either is added to the other. */
    #[Test]
    public function what_ai_costs_comes_from_the_one_ledger_beside_the_bill_and_only_for_whoever_may_see_the_ledger(): void
    {
        $account = $this->accountOf($this->ownBooks, 'openai', ['name' => 'Invented account of models']);
        $source = $this->giveSource($account, $this->ownBooks, 'system', 'invented-models');
        $this->tells($source, 'cost_lines', [self::cost('m', '2026-04-10', '5', ['project_key' => null, 'service' => 'invented-large-1', 'category' => 'ai'])]);
        $this->app->bind(TellsWhatAiCost::class, static fn (): TellsWhatAiCost => new class implements TellsWhatAiCost
        {
            public function isOpenTo(User $reader): bool
            {
                return $reader->hasPermission(P::WORKFORCE_VIEW_COSTS);
            }

            public function of(LegalEntity $company, DateRange $days): array
            {
                return [new AiCost('2026-04-01', 'openai', 'invented-large-1', 'answers', 10, 100, 200, '4.00', 'USD', 0)];
            }
        });

        $told = $this->look('models', $this->ownBooks, self::OF_IT + ['start' => '2026-04-01', 'end' => '2026-04-30']);
        $this->assertSame([['4 USD', '5 USD', '1 USD']], array_values(self::rows($told, 'against_bills', 'ledger', 'bill', 'difference')));

        // A gateway that counts the same calls by its own prices tells the same money: the bill counts. Its other month has no bill, and there it speaks.
        $gateway = $this->giveSource($this->accountOf($this->ownBooks, 'litellm', ['name' => 'Invented gateway']), $this->ownBooks, 'system', 'invented-gateway');
        $this->tells($gateway, 'cost_lines', [self::cost('m', '2026-04-12', '6', ['project_key' => null, 'service' => 'invented-large-1', 'category' => 'ai', 'is_estimate' => true]), self::cost('n', '2026-05-12', '3', ['project_key' => null, 'service' => 'invented-large-1', 'category' => 'ai', 'is_estimate' => true])]);
        $cost = fn (string $start, string $end): array => array_values(self::rows($this->look('clouds', $this->ownBooks, self::OF_IT + ['start' => $start, 'end' => $end]), 'by_service', 'cost'));
        $this->assertSame([[['5 USD']], [['~3 USD']]], [$cost('2026-04-01', '2026-04-30'), $cost('2026-05-01', '2026-05-15')]);
        $this->assertSame('5', self::plain((string) app(FigureNow::class)->of((int) $this->ownBooks->id, ['service_cost'], '2026-04-01', '2026-04-30', 'USD')['service_cost']->money()?->toDecimalString()), 'the registry counts it once too');

        $closed = $this->look('models', $this->ours, by: $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, self::VIEW], [$this->books['ours']->id]));
        $this->assertSame([['at_a_glance'], []], [array_column($closed['withheld'], 'block'), $closed['blocks']]);
    }

    /** Half past eleven in Kuwait on the last of March is March, and an hour later is April, though both are March elsewhere. The first ended in May. */
    #[Test]
    public function who_began_in_a_month_is_followed_by_the_days_of_the_company(): void
    {
        $this->subscribes($this->teller, 'late', 'one', '20', ['started_at' => '2026-03-31T20:30:00Z', 'state' => 'ended', 'ended_at' => '2026-05-02T09:00:00Z'], '2026-05-02T10:00:00Z');
        $this->subscribes($this->teller, 'early', 'two', '30', ['started_at' => '2026-03-31T21:30:00Z'], '2026-04-01T00:00:00Z');

        $told = $this->look('staying', $this->ownBooks, self::OF_IT)['blocks']['cohorts']['rows'];
        $this->assertSame([['2026-03-01', 1, ['100', '100', '0']], ['2026-04-01', 1, ['100', '100']]], array_map(static fn (array $one): array => [$one['began'], $one['number'], array_map(self::cell(...), array_values(array_filter($one['values'])))], $told));
    }

    /** 40 people now and 80 in the days before are half of them gone, and a grave hole that is open for nine days stands first. */
    #[Test]
    public function use_and_warnings_are_told_by_project_and_only_of_the_company_that_was_asked_for(): void
    {
        foreach ([[$this->teller, 40, 80], [$this->teller($this->theirs, 'theirs'), 999, 999]] as [$source, $now, $before]) {
            $this->tells($source, 'usage_days', [self::told('p', '2026-05-14', ['measure' => 'active_people', 'value' => (string) $now, 'platform' => 'ios']), self::told('q', '2026-04-29', ['measure' => 'active_people', 'value' => (string) $before, 'platform' => 'ios']), self::told('f', '2026-05-14', ['measure' => 'feature:reports', 'value' => '30'])]);
            $this->tells($source, 'incidents', [
                ['key' => 'h', 'seen_at' => '2026-05-14T00:00:00Z', 'project_key' => 'Lantern', 'kind' => 'security', 'severity' => 'critical', 'state' => 'open', 'opened_at' => '2026-05-11T10:00:00Z', 'code' => 'INVENTED-'.$now],
                ['key' => 'l', 'seen_at' => '2026-05-14T00:00:00Z', 'project_key' => 'Lantern', 'kind' => 'security', 'severity' => 'low', 'state' => 'open', 'opened_at' => '2026-05-01T10:00:00Z', 'code' => 'INVENTED-LOW'],
            ]);
        }

        $product = $this->look('product', $this->ownBooks);
        $this->assertSame([['ios', '40']], array_values(self::rows($product, 'apps', 'platform', 'active_people')));
        $this->assertSame([['reports', '30']], array_values(self::rows($product, 'features', 'feature', 'used')));
        $this->assertSame([['40', '80', '-50']], array_values(self::rows($this->look('staying', $this->ownBooks), 'use_moved', 'active_people', 'before', 'moved')));
        $this->assertSame([['INVENTED-40', '9'], ['INVENTED-LOW', '19']], array_values(self::rows($this->look('risks', $this->ownBooks), 'warnings', 'code', 'age')));

        foreach (['product', 'staying', 'risks', 'services', 'clouds', 'work'] as $view) {
            $this->actingAs($this->insider)->getJson("/api/v1/enterprise/views/technology.{$view}?companies={$this->theirs->id}")->assertNotFound();
        }
    }

    private function thousand(LegalEntity $company, ConnectSource $source): void
    {
        $who = $this->customersOf($company, 1_000);
        $this->tells($source, 'plans', [['key' => 'one', 'seen_at' => '2026-03-01T00:00:00Z', 'name' => 'Invented one', 'price' => '29', 'currency' => 'USD', 'every' => 'month', 'every_count' => 1, 'state' => 'on', 'project_key' => 'Lantern']]);

        foreach (array_chunk($who, 250, true) as $some) {
            $this->tells($source, 'subscriptions', array_map(static fn (int $n, string $one): array => ['key' => 's'.$n, 'seen_at' => '2026-03-01T00:00:00Z', 'customer' => $one, 'project_key' => 'Lantern', 'plan_key' => 'one', 'state' => 'active', 'started_at' => '2026-03-01T00:00:00Z', 'price' => '29', 'currency' => 'USD', 'every' => 'month', 'every_count' => 1], array_keys($some), $some));
        }

        $this->tells($source, 'cost_lines', [self::cost('grows', '2026-04-10', '8000'), self::cost('anyway', '2026-04-11', '4000', ['kind' => 'fixed'])]);
        $this->projectsOf($company);
    }
}
