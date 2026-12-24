<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Guard\GuardianDesk;
use App\Domain\Strategy\Guard\IncidentDesk;
use App\Domain\Strategy\Guard\Learning;
use App\Domain\Strategy\Guard\OtherParts;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\Notification;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** What somebody said of an incident holds: the day they named, the verdict they gave, the way they chose. */
final class WhatPeopleSaidStandsTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: [...self::READS_ALL, P::STRATEGY_APPROVE, P::STRATEGY_ADMINISTER]);
    }

    #[Test]
    public function a_remedy_for_one_product_is_measured_on_that_product(): void
    {
        [$oil, $soap] = [$this->mirror('ours')->product('Rose oil'), $this->mirror('ours')->product('Soap')];
        $this->sold('2026-05-20', '400.000', product: $oil);
        $this->sold('2026-05-20', '600.000', product: $soap);
        $this->sold('2026-06-20', '200.000', product: $oil);
        $this->sold('2026-06-20', '1000.000', product: $soap);
        $tie = static fn () => DB::statement('update sales_order_items l set product_id = p.id from products p where p.odoo_id = l.product_odoo_id and p.odoo_connection_id = l.odoo_connection_id');
        $tie();
        $this->look();
        $way = $this->way('call_who_buys_less', 'falls_product');
        $this->act($way, 'choose', ['because' => 'They know why'])->assertOk();
        $this->act($way, 'done', ['on' => '2026-07-05', 'note' => 'All called'])->assertOk();
        $this->sold('2026-07-20', '300.000', product: $oil);
        $this->sold('2026-07-20', '900.000', product: $soap);
        $tie();
        $this->laterBy(31);
        $this->follow();

        // 200 of the oil before and 300 after, whatever the soap did.
        $this->assertSame(['measured', '50.0'], [$this->fresh($way)->state, substr((string) $this->fresh($way)->change['by'], 0, 4)]);
    }

    #[Test]
    public function whoever_put_an_incident_off_is_reminded_on_the_day_they_named(): void
    {
        $this->salesThatFall();
        $this->look();
        $before = $this->told();
        $this->readingAs($this->insider, fn (): array => app(IncidentDesk::class)->snooze($this->incident('sales_fall'), $this->insider, CarbonImmutable::parse('2026-07-07'), null));
        $this->laterBy(1);
        $this->look();
        $this->follow();
        $this->assertSame($before, $this->told(), 'Not before it.');

        // Two days are within the quiet days of the guardian, and they named this one.
        $this->laterBy(1);
        $this->follow();
        $this->look();
        $this->assertSame($before + 1, $this->told());
        $this->assertSame((int) $this->insider->id, (int) Notification::query()->where('type', NotificationTypes::STRATEGY_INCIDENT)->latest('id')->value('user_id'));
        $this->laterBy(1);
        $this->look();
        $this->follow();
        $this->assertSame($before + 1, $this->told(), 'Once.');
    }

    #[Test]
    public function what_its_own_people_cannot_be_told_is_told_to_everybody_who_may_see_it(): void
    {
        $other = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::READS_ALL], [$this->books['ours']->id]), $this->ours);
        $this->salesThatFall();
        $this->unattended($this->ours, function (): void {
            $one = app(GuardianDesk::class)->one(app(CompanyKnowledge::class)->of($this->ours), 'revenue');
            app(GuardianDesk::class)->set($one, ['told_to' => [(int) $this->insider->id]], 'She looks after sales', $this->owner);
        });
        $this->insider->forceFill(['is_active' => false])->save();
        $this->look();

        $this->assertNotNull($this->incident('sales_fall')->told_at);
        $this->assertTrue(Notification::query()->where('user_id', $other->id)->where('deep_link', 'like', '%/incidents/'.$this->incident('sales_fall')->id.'%')->exists());
    }

    #[Test]
    public function an_approved_way_does_not_begin_once_it_was_a_false_alarm(): void
    {
        $this->salesThatFall();
        $this->look();
        $way = $this->way('run_an_offer');
        $this->answered((int) $this->act($way, 'choose', ['because' => 'July is quiet'])->json('data.approval_id'));
        $this->assertSame('approved', $this->fresh($way)->state);
        $becomes = fn (string $state) => $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->update(['state' => $state]));

        $becomes('closed');
        $this->act($way, 'start')->assertStatus(422)->assertJsonPath('problems', ['incident_is_closed']);
        $becomes('open');

        $this->callAs($this->insider, 'POST', $this->guardAt('/incidents/'.$this->incident('sales_fall')->id.'/close'), ['verdict' => 'false_alarm', 'note' => 'It was a holiday'])->assertOk();
        $this->assertSame('offered', $this->fresh($way)->state);
        $this->act($way, 'start')->assertStatus(422);
        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function an_incident_somebody_wakes_is_judged_by_nobody_and_the_last_verdict_still_teaches(): void
    {
        $this->salesThatFall();
        $this->look();
        $at = '/incidents/'.$this->incident('sales_fall')->id;
        $this->callAs($this->insider, 'POST', $this->guardAt($at.'/close'), ['verdict' => 'known', 'note' => 'It is summer'])->assertOk();
        $this->callAs($this->insider, 'POST', $this->guardAt($at.'/wake'))->assertOk()->assertJsonPath('data.verdict', null);

        $woken = $this->incident('sales_fall');
        $this->assertSame([null, null, 'known', (int) $this->insider->id], [$woken->verdict, $woken->verdict_by, $woken->judged_before[0]['verdict'], $woken->judged_before[0]['by']]);
        $score = $this->readingAs($this->insider, fn (): array => app(Learning::class)->scoreOf($this->guardian('revenue')));
        $this->assertSame([1, 1], [$score['judged'], $score['known']]);
    }

    #[Test]
    public function a_day_is_the_day_of_the_company_and_not_of_the_server(): void
    {
        $this->salesThatFall();
        $this->look();
        $way = $this->way('call_who_buys_less');
        // The evening of the 5th in London, where the server stands.
        $this->travelTo(CarbonImmutable::parse('2026-07-06 01:30:00', 'Asia/Kuwait'));
        $this->act($way, 'choose', ['because' => 'They know why', 'due_on' => '2026-07-05'])->assertStatus(422)->assertJsonPath('problems', ['day_has_gone']);
        $this->act($way, 'choose', ['because' => 'They know why', 'due_on' => '2026-07-06'])->assertOk()->assertJsonPath('data.started_on', '2026-07-06');
        $this->act($way, 'done', ['on' => '2026-07-06', 'note' => 'All called'])->assertOk();
    }

    #[Test]
    public function to_leave_it_is_no_answer_while_something_is_under_way(): void
    {
        $this->salesThatFall();
        $this->look();
        $this->act($this->way('call_who_buys_less'), 'choose', ['because' => 'They know why'])->assertOk();
        $this->act($this->way('do_nothing'), 'choose', ['because' => 'It will pass'])->assertStatus(422)->assertJsonPath('problems', ['work_is_underway']);
    }

    #[Test]
    public function what_was_known_is_asked_again_only_where_it_is_worse_than_when_it_was_known(): void
    {
        $this->salesThatFall();
        $this->look();
        $desk = fn (string $verdict) => $this->readingAs($this->insider, fn (): array => app(IncidentDesk::class)->close($this->incident('sales_fall'), $this->insider, $verdict, 'We closed a shop', 7));
        $desk('known');
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->update(['severity' => 'high']));

        // Found again as something smaller: it stays as it was judged.
        $this->laterBy(1);
        $this->look();
        $this->assertSame(['closed', 'high', 'known'], $this->is('sales_fall', 'state', 'severity', 'verdict'));

        // As grave as it was judged is no news either. Graver is, and what was said before still counts.
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->update(['severity' => 'low']));
        $this->laterBy(1);
        $this->look();
        $this->assertSame(['open', null], $this->is('sales_fall', 'state', 'verdict'));
        $score = $this->readingAs($this->insider, fn (): array => app(Learning::class)->scoreOf($this->guardian('revenue')));
        $this->assertSame([1, 1], [$score['judged'], $score['known']]);
    }

    #[Test]
    public function the_same_thing_from_outside_with_another_number_is_the_same_incident(): void
    {
        $this->mirror('ours');

        foreach ([3, 4, 5] as $many) {
            $says = new class($many) implements SpeaksInABrief
            {
                public function __construct(private readonly int $many) {}

                public function part(BriefAsk $ask): ?BriefPart
                {
                    $fact = static fn (int $many, string $who): BriefFact => new BriefFact(Said::of('strategy_guard.tower.open', ['count' => (string) $many, 'worst' => $who]), 'high', '2026-07-01', link: '/strategy/presence');

                    return BriefPart::of('presence', Said::of('strategy_guard.brief'), [$fact($this->many, 'Lantern'), $fact(2, 'Harbour')]);
                }
            };
            $this->app->bind(OtherParts::class, static fn (): OtherParts => new OtherParts([$says]));
            $this->look();
            $this->laterBy(7);
        }

        $all = $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'told_from_outside')->orderBy('id')->get());
        $this->assertSame(['open', 'open'], $all->pluck('state')->all());
        $this->assertStringContainsString('5', $all->firstWhere(static fn (StrategyIncident $one): bool => str_contains($one->titled['en'], 'Lantern'))->titled['en']);
    }

    #[Test]
    public function every_thing_a_part_speaks_of_is_heard_and_known_by_the_name_the_part_gives_it(): void
    {
        $this->mirror('ours');
        $says = new class implements SpeaksInABrief
        {
            public function part(BriefAsk $ask): ?BriefPart
            {
                // One sentence and one page for all of them: only what the part calls them tells them apart.
                $facts = array_map(static fn (int $at): BriefFact => new BriefFact(Said::of('strategy_guard.brief'), 'high', '2026-07-01', link: '/strategy/presence', about: 'invented:'.$at), range(1, 10));

                return BriefPart::of('presence', Said::of('strategy_guard.brief'), array_slice($facts, 0, $ask->most(6)));
            }
        };
        $this->app->bind(OtherParts::class, static fn (): OtherParts => new OtherParts([$says]));
        // Five that are new are opened with one look, and the others with the next.
        $this->look();
        $this->laterBy(7);
        $this->look();
        $told = fn (): array => $this->unattended($this->ours, static fn (): array => StrategyIncident::query()->where('cause', 'told_from_outside')->pluck('state')->all());
        $this->assertSame(array_fill(0, 10, 'open'), $told());

        // Told again, they are the ten that are there, and none is over because it stood beyond the first six.
        $this->laterBy(7);
        $this->look();
        $this->assertSame(array_fill(0, 10, 'open'), $told());
    }

    /** @return list<mixed> */
    private function is(string $cause, string ...$fields): array
    {
        return array_map(fn (string $one): mixed => $this->incident($cause)->{$one}, $fields);
    }

    private function told(): int
    {
        return Notification::query()->where('type', NotificationTypes::STRATEGY_INCIDENT)->where('deep_link', 'like', '%/incidents/'.$this->incident('sales_fall')->id.'%')->count();
    }

    private function way(string $which, string $cause = 'sales_fall'): StrategyRemedy
    {
        $incident = $this->incident($cause);

        return $this->unattended($this->ours, static fn (): StrategyRemedy => StrategyRemedy::query()->where('incident_id', $incident->id)->where('way', $which)->firstOrFail());
    }

    private function fresh(StrategyRemedy $way): StrategyRemedy
    {
        return $this->unattended($this->ours, static fn (): StrategyRemedy => $way->fresh());
    }

    /** @param  array<string, mixed>  $with */
    private function act(StrategyRemedy $way, string $act, array $with = []): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/{$act}"), $with);
    }
}
