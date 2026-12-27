<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Technology;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TechnologyWorld;
use Tests\TestCase;

/** Recurring revenue and projects at a glance, for a company that has no books at all. */
final class WhatAProjectBringsAndCostsTest extends TestCase
{
    use AsksForFigures;
    use RefreshDatabase;
    use TechnologyWorld;

    /** @var array<string, int> */
    private array $project = [];

    private ConnectSource $teller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-20T10:00:00Z');
        $this->openTheEnterprise([self::VIEW]);
        $this->everythingIsReadSince('2026-01-01');
    }

    /** Eight subscriptions of which each has another story in the first half of May. */
    private function stories(): void
    {
        $this->teller = $one = $this->teller($this->ownBooks);
        $a = ['project_key' => 'Lantern'];
        $b = ['project_key' => 'Harbour'];
        $this->subscribes($one, 'stays', 'c-1', '30', $a);
        $this->subscribes($one, 'yearly', 'c-2', '240', $a + ['every' => 'year', 'to_at' => '2026-06-10T00:00:00Z']);
        $this->subscribes($one, 'second', 'c-1', '10', $a);
        // Ten were taken off until the tenth of May.
        $this->subscribes($one, 'coupon', 'c-3', '50', $a + ['reduction' => '10', 'reduction_ends_at' => '2026-05-10T00:00:00Z']);
        $this->subscribes($one, 'leaves', 'c-4', '40', $a);
        $this->subscribes($one, 'leaves', 'c-4', '40', $a + ['state' => 'ended', 'ended_at' => '2026-05-05T00:00:00Z'], '2026-05-05T00:00:00Z');
        $this->subscribes($one, 'late', 'c-5', '20', $a);
        $this->subscribes($one, 'late', 'c-5', '20', $a + ['state' => 'overdue'], '2026-05-06T00:00:00Z');
        $this->subscribes($one, 'tries', 'c-6', '99', $a + ['state' => 'trial', 'started_at' => '2026-05-03T00:00:00Z', 'trial_ends_at' => '2026-05-30T00:00:00Z'], '2026-05-03T00:00:00Z');
        $this->subscribes($one, 'comes', 'c-7', '60', $b + ['started_at' => '2026-05-04T00:00:00Z'], '2026-05-04T00:00:00Z');
        $this->project = $this->projectsOf($this->ownBooks);
    }

    #[Test]
    public function what_is_subscribed_moves_by_each_story_and_the_sum_is_that_of_the_registry(): void
    {
        $this->stories();
        $told = $this->look('recurring', $this->ownBooks);

        // 30 + 20 (240 a year) + 10 + 40 (50 less 10) + 40 + 20 = 160; and after: 30 + 20 + 10 + 50 + 20 + 60 = 190.
        self::assertSame(['from' => '160 USD', 'new' => '60 USD', 'more' => '10 USD', 'less' => '0 USD', 'lost' => '-40 USD', 'to' => '190 USD'], self::steps($told, 'movement'));
        $tiles = self::tiles($told);
        // Of five who subscribed first one left: 20 %. Of 160 the same ones still pay 120: 75 %.
        self::assertSame(['190 USD', '2280 USD', '5', '6', '38 USD', '1', '20', '75'], array_map(static fn (string $one): string => $tiles[$one], ['monthly', 'yearly', 'subscribers', 'subscriptions', 'per_subscriber', 'trials', 'churn', 'kept']));
        self::assertStringContainsString('not income', $this->hintOf($told, 'yearly'));
        self::assertSame('190', self::plain((string) app(FigureNow::class)->of((int) $this->ownBooks->id, ['subscriber_revenue_monthly'], '2026-05-01', '2026-05-15', 'USD')['subscriber_revenue_monthly']->money()?->toDecimalString()));
        self::assertStringContainsString('late or failed', self::sentences($told, 'look_at')[0]);
        // The yearly one falls due on 10 June, for its whole price.
        self::assertSame(['1', '240 USD', '0'], self::rows($told, 'renewals', 'subscriptions', 'due', 'overdue')["within-{$this->ownBooks->id}-30"]);
    }

    #[Test]
    public function a_project_is_told_by_itself_and_one_that_moved_is_neither_new_nor_lost(): void
    {
        $this->stories();
        ['Lantern' => $a, 'Harbour' => $b] = $this->project;
        $rows = self::rows($this->look('recurring', $this->ownBooks), 'by_project', 'monthly', 'subscribers');
        self::assertSame([["project-{$this->ownBooks->id}-{$b}", ['60 USD', '1']], ["project-{$this->ownBooks->id}-{$a}", ['130 USD', '4']]], array_map(null, array_keys($rows), array_values($rows)));

        $this->subscribes($this->teller, 'stays', 'c-1', '30', ['project_key' => 'Harbour'], '2026-05-08T00:00:00Z');
        $from = self::steps($this->look('recurring', $this->ownBooks, ['project' => $a]), 'movement');
        self::assertSame(['-30 USD', '-40 USD', '100 USD'], [$from['moved_out'], $from['lost'], $from['to']]);
        self::assertSame('30 USD', self::steps($this->look('recurring', $this->ownBooks, ['project' => $b]), 'movement')['moved_in']);
        self::assertSame('190 USD', self::tiles($this->look('recurring', $this->ownBooks))['monthly']);
    }

    #[Test]
    public function what_was_billed_collected_and_credited_stands_beside_it_and_never_in_it(): void
    {
        $this->stories();
        $bill = static fn (string $key, string $total, array $as = []): array => $as + ['key' => $key, 'issued_at' => '2026-05-02T00:00:00Z', 'seen_at' => '2026-05-02T00:00:00Z', 'subscription_key' => 'stays', 'number' => $key, 'state' => 'paid', 'total' => $total, 'paid' => $total, 'currency' => 'USD', 'from_day' => '2026-05-01', 'to_day' => '2026-05-31'];
        $this->tells($this->teller, 'bills', [$bill('B-1', '30'), $bill('B-2', '30'), $bill('B-3', '500', ['subscription_key' => null]), $bill('B-4', '40', ['state' => 'open', 'paid' => '0', 'subscription_key' => 'late', 'credit' => '5'])]);
        $told = $this->look('recurring', $this->ownBooks);

        self::assertSame(['600 USD', '560 USD', '40 USD', '500 USD', '5 USD', '-'], array_column(self::rows($told, 'apart', 'amount'), 0));
        self::assertSame('190 USD', self::tiles($told)['monthly']);
        self::assertContains('Bills B-1 and B-2 ask 30.00 USD for the same days of one subscription.', array_map(static fn (string $one): string => str_replace("\u{a0}", ' ', $one), self::sentences($told, 'look_at')));
    }

    #[Test]
    public function a_project_at_a_glance_has_its_cost_its_service_and_no_progress_without_a_plan(): void
    {
        $this->stories();
        $line = static fn (string $key, string $amount, array $as): array => $as + ['key' => $key, 'on_day' => '2026-05-04', 'seen_at' => '2026-05-05T00:00:00Z', 'service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'usage', 'amount' => $amount, 'currency' => 'USD'];
        $watch = static fn (string $key, string $day, int $watched, int $down, array $as): array => $as + ['key' => $key.$day, 'on_day' => $day, 'seen_at' => $day.'T23:00:00Z', 'service_key' => $key, 'name' => $key, 'watched_seconds' => $watched, 'up_seconds' => $watched - $down, 'down_seconds' => $down];
        // A credit larger than the bill of its month stands as it is.
        $this->tells($this->teller, 'cost_lines', [$line('1', '70', ['project_key' => 'Lantern']), $line('2', '-100', ['project_key' => 'Lantern', 'kind' => 'credit']), $line('3', '15', [])]);
        $this->tells($this->teller, 'service_checks', [$watch('Invented api', '2026-05-04', 86_400, 2_820, ['project_key' => 'Lantern'])]);
        $told = $this->look('projects', $this->ownBooks);
        $rows = self::rows($told, 'projects', 'monthly', 'cost', 'service', 'plan', 'merged');

        self::assertSame(['130 USD', '-30 USD', 'Was down', '-', '-'], $rows["project-{$this->ownBooks->id}-{$this->project['Lantern']}"]);
        self::assertSame(['60 USD', '0 USD', 'Not watched', '-', '-'], $rows["project-{$this->ownBooks->id}-{$this->project['Harbour']}"]);
        self::assertSame('-15 USD', self::tiles($told)['cost']);
        self::assertSame(['Invented api was down for 47 minutes.', '15.00 USD of costs at '.$this->ownBooks->name.' name no project.'], array_map(static fn (string $one): string => str_replace("\u{a0}", ' ', $one), self::sentences($told, 'look_at')));
        self::assertSame('no_target_set', collect($told['blocks']['projects']['rows'])->firstWhere('key', "project-{$this->ownBooks->id}-{$this->project['Harbour']}")['cells']['plan']['reason']);
    }

    #[Test]
    public function two_companies_with_the_same_keys_stay_apart_and_who_may_not_read_it_is_told_no(): void
    {
        $this->stories();
        $this->subscribes($this->teller($this->theirs), 'stays', 'c-1', '9999', ['project_key' => 'Lantern']);

        self::assertSame('190 USD', self::tiles($this->look('recurring', $this->ownBooks))['monthly']);
        $this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/technology.recurring?companies='.$this->theirs->id)->assertNotFound();
        $this->actingAs($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW], [$this->books['ours']->id]))->getJson('/api/v1/enterprise/views/technology.recurring?companies='.$this->ours->id)->assertForbidden();
        // Nobody tells of a subscription here: nothing is not nought.
        $none = $this->look('recurring', $this->ours);
        self::assertSame('-', self::tiles($none)['monthly']);
        self::assertSame(['connect', 'file'], array_column($none['blocks']['begin']['leads'], 'key'));
    }

    /** @param  array<string, mixed>  $told */
    private function hintOf(array $told, string $tile): string
    {
        return (string) array_column($told['blocks']['at_a_glance']['tiles'], null, 'key')[$tile]['says']['text'];
    }
}
