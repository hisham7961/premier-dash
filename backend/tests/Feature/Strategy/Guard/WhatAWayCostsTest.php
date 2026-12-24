<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\StrategyRemedy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** What a way costs is somebody's word beside what it would bring, and an order that takes it in says so. */
final class WhatAWayCostsTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: [...self::READS_ALL, P::STRATEGY_APPROVE, P::STRATEGY_ADMINISTER]);
        $this->salesThatFall();
        $this->look();
    }

    #[Test]
    public function what_a_way_costs_is_not_known_until_somebody_writes_it_down_and_is_told_as_their_word(): void
    {
        $this->assertNull($this->seen('call_who_buys_less')['cost']);
        $this->assertNull($this->whole()['remedies_order']);

        $told = $this->write('call_who_buys_less', ['amount' => '12.5', 'from' => 'Invented agency'])->assertOk()->json('data.cost');
        $this->assertSame(['ok', 'once', 'quoted', 'Invented agency', '2026-07-01', null, false], [$told['metric']['state'], $told['every'], $told['basis'], $told['from'], $told['on'], $told['holds_until'], $told['is_old']]);
        $this->assertSame($this->insider->name, $told['by']);
        $this->assertStringContainsString('Written down by '.$this->insider->name, $told['said']['text']);
        $this->assertStringContainsString('Nobody said until when it holds.', $told['said']['text']);
        $this->assertSame('estimated', $told['left']['state']);
        $this->assertStringContainsString('under its assumptions', $told['left']['basis']);
        $this->assertSame(1, AuditLog::query()->where('action', 'strategy.remedy.cost_said')->count());

        $this->callAs($this->insider, 'DELETE', $this->guardAt('/remedies/'.$this->way('call_who_buys_less')->id.'/cost'))->assertOk()->assertJsonPath('data.cost', null);
    }

    #[Test]
    public function the_ways_stand_by_what_is_left_only_where_two_have_a_cost_that_holds_and_a_gain_in_one_currency(): void
    {
        $before = array_column($this->whole()['remedies'], 'way');
        $this->assertSame('call_who_buys_less', $before[0]);

        $this->write('call_who_buys_less', ['amount' => '900000', 'every' => 'month'])->assertOk();
        $one = $this->whole();
        $this->assertSame($before, array_column($one['remedies'], 'way'));
        $this->assertStringContainsString('do not change the order', $one['remedies_order']['text']);

        // In another currency it is beside the point, and nothing is worked out of it.
        $other = $this->write('raise_prices', ['amount' => '1', 'currency' => 'USD'])->assertOk()->json('data.cost');
        $this->assertSame('unavailable', $other['left']['state']);
        $this->assertSame($before, array_column($this->whole()['remedies'], 'way'));

        $this->write('raise_prices', ['amount' => '1'])->assertOk();
        $both = $this->whole();
        $this->assertStringContainsString('The order takes in', $both['remedies_order']['text']);
        $now = array_column($both['remedies'], 'way');
        $this->assertSame(['raise_prices', 'run_an_offer', 'call_who_buys_less', 'do_nothing'], $now);

        // A price that is over is still shown, as an old one, and moves nothing.
        $old = $this->write('raise_prices', ['amount' => '1', 'on' => '2026-06-01', 'holds_until' => '2026-06-30'])->assertOk()->json('data.cost');
        $this->assertTrue($old['is_old']);
        $this->assertStringContainsString('is an old one now', $old['said']['text']);
        $this->assertSame($before, array_column($this->whole()['remedies'], 'way'));
    }

    #[Test]
    public function whoever_may_not_see_what_a_way_would_bring_is_not_told_it_by_the_order(): void
    {
        $this->write('call_who_buys_less', ['amount' => '900000'])->assertOk();
        $this->write('raise_prices', ['amount' => '1'])->assertOk();
        $incident = $this->incident('sales_fall');
        $reader = $this->letInto($this->userWith(array_values(array_unique([P::STRATEGY_VIEW, ...$incident->needs])), [$this->books['ours']->id]), $this->ours);
        $seen = $this->callAs($reader, 'GET', $this->guardAt('/incidents/'.$incident->id))->assertOk()->json('data');

        $this->assertSame('call_who_buys_less', $seen['remedies'][0]['way']);
        $this->assertStringContainsString('you may not see', $seen['remedies_order']['text']);
        $this->assertSame('unavailable', $seen['remedies'][0]['cost']['left']['state']);
        $this->callAs($reader, 'PUT', $this->guardAt('/remedies/'.$seen['remedies'][0]['id'].'/cost'), $this->cost([]))->assertForbidden();
    }

    #[Test]
    public function a_yes_is_to_the_cost_that_was_asked_with_it(): void
    {
        $this->write('run_an_offer', ['amount' => '300'])->assertOk();
        $way = $this->way('run_an_offer');
        $asked = $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/choose"), ['because' => 'July is quiet'])->assertOk()->json('data.approval_id');
        $this->assertStringContainsString('300', implode(' ', Approval::query()->findOrFail($asked)->payload['assumptions']));
        $this->write('run_an_offer', ['amount' => '3000'])->assertUnprocessable()->assertJsonPath('problems', ['cost_was_asked_with_it']);

        $this->answered($asked);
        $this->unattended($this->ours, function (): void {
            $held = $this->way('run_an_offer');
            $held->forceFill(['cost' => ['amount' => '3000'] + $held->cost])->save();
        });
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/start"))->assertUnprocessable();
    }

    #[Test]
    public function a_way_that_goes_on_by_a_yes_keeps_the_cost_the_yes_was_given_to(): void
    {
        $this->write('run_an_offer', ['amount' => '300'])->assertOk();
        $way = $this->way('run_an_offer');
        $asked = $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/choose"), ['because' => 'July is quiet'])->assertOk()->json('data.approval_id');
        $this->answered($asked);
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/start"))->assertOk()->assertJsonPath('data.state', 'underway')->assertJsonPath('data.may_say_cost', false);

        $this->write('run_an_offer', ['amount' => '300000'])->assertUnprocessable()->assertJsonPath('problems', ['cost_was_asked_with_it']);
        $this->callAs($this->insider, 'DELETE', $this->guardAt("/remedies/{$way->id}/cost"))->assertUnprocessable();
        $this->assertSame('300.000', $this->seen('run_an_offer')['cost']['metric']['value']);
    }

    #[Test]
    public function the_trail_says_that_an_amount_became_another_and_names_neither(): void
    {
        foreach (['100', '100', '73519'] as $amount) {
            $this->write('call_who_buys_less', ['amount' => $amount])->assertOk();
        }

        $said = AuditLog::query()->where('action', 'strategy.remedy.cost_said')->orderBy('id')->get();
        $this->assertSame([false, false, true], $said->map(static fn (AuditLog $one): bool => $one->context['amount_is_another'])->all());
        $this->assertStringNotContainsString('73519', (string) json_encode([$said->last()->changes, $said->last()->context]));
    }

    #[Test]
    public function an_old_price_leaves_nothing_to_tell_and_one_without_an_end_is_old_after_a_year(): void
    {
        $before = array_column($this->whole()['remedies'], 'way');
        $this->write('call_who_buys_less', ['amount' => '900000'])->assertOk();
        $today = $this->unattended($this->ours, fn (): CarbonImmutable => app(EntityClock::class)->today($this->ours));

        foreach ([[['on' => $today->subDays(366)->toDateString()], true], [['on' => $today->subDays(365)->toDateString()], false], [['on' => '2026-06-01', 'holds_until' => $today->subDay()->toDateString()], true]] as [$with, $isOld]) {
            $told = $this->write('raise_prices', ['amount' => '1', ...$with])->assertOk()->json('data.cost');
            $this->assertSame([$isOld, $isOld ? 'unavailable' : 'estimated'], [$told['is_old'], $told['left']['state']]);
            $this->assertSame($isOld, str_contains($told['said']['text'], 'old one'));
            $this->assertSame($isOld, array_column($this->whole()['remedies'], 'way') === $before);
        }
    }

    #[Test]
    public function what_cannot_be_a_cost_is_refused_with_its_reason(): void
    {
        $this->write('do_nothing', [])->assertUnprocessable()->assertJsonPath('problems', ['nothing_has_no_cost']);
        $this->write('raise_prices', ['on' => '2026-12-31'])->assertUnprocessable()->assertJsonPath('problems', ['cost_day_to_come']);
        $this->write('raise_prices', ['holds_until' => '2026-01-01'])->assertUnprocessable()->assertJsonValidationErrors('holds_until');
        $this->write('raise_prices', ['from' => ''])->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->write('raise_prices', ['currency' => 'QQQ'])->assertUnprocessable()->assertJsonValidationErrors('currency');
    }

    /** @return array<string, mixed> */
    private function whole(): array
    {
        return $this->callAs($this->insider, 'GET', $this->guardAt('/incidents/'.$this->incident('sales_fall')->id))->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function seen(string $way): array
    {
        return collect($this->whole()['remedies'])->firstWhere('way', $way);
    }

    private function way(string $which): StrategyRemedy
    {
        return $this->unattended($this->ours, fn (): StrategyRemedy => StrategyRemedy::query()->where('incident_id', $this->incident('sales_fall')->id)->where('way', $which)->firstOrFail());
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function cost(array $with): array
    {
        return $with + ['amount' => '100', 'currency' => 'KWD', 'every' => 'once', 'basis' => 'quoted', 'from' => 'Invented offer', 'on' => '2026-07-01'];
    }

    /** @param  array<string, mixed>  $with */
    private function write(string $way, array $with): TestResponse
    {
        return $this->callAs($this->insider, 'PUT', $this->guardAt('/remedies/'.$this->way($way)->id.'/cost'), $this->cost($with));
    }
}
