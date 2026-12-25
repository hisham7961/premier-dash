<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Group;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyCapitalTie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WeighsCapital;
use Tests\TestCase;

/** What companies would use capital for, over its addresses, with orders worked out by hand. */
final class CapitalTest extends TestCase
{
    use RefreshDatabase;
    use WeighsCapital;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-10 09:00:00');
        $this->openTheStrategy(self::MAY);
        $this->actingAs($this->insider);
    }

    #[Test]
    public function an_option_says_what_it_takes_with_a_plan_or_with_an_amount_and_never_both(): void
    {
        $at = $this->optionsOf($this->ours);
        $plan = $this->postJson($at, self::planned())->assertCreated()->assertJsonPath('data.state', 'draft')->assertJsonPath('data.need.value', '1000.000')->assertJsonPath('data.begins_in', '2026-09')
            ->assertJsonPath('data.rests_on.quoted', 1)->assertJsonPath('data.figures.worst', null)->json('data');
        $this->assertSame('estimated', $plan['need']['state']);
        $this->assertSame('600.000', $plan['figures']['base']['net_cash']['value']);

        $this->postJson($at, [...self::planned(), 'amount' => '5'])->assertStatus(422)->assertJsonValidationErrors('plan');
        $this->postJson($at, self::planned(plan: ['months' => 9000]))->assertStatus(422)->assertJsonValidationErrors('plan.months');
        $this->postJson($at, self::stated('500', 'KWD', ['amount_low' => '600']))->assertStatus(422)->assertJsonValidationErrors('amount_low');
        $this->postJson($at, [...self::words(), 'amount' => '500'])->assertStatus(422)->assertJsonValidationErrors(['currency', 'amount_basis', 'amount_source']);
        $this->postJson($at, [...self::words(), 'evidence_ids' => [99999]])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_evidence');

        $stated = $this->postJson($at, self::stated('500', 'KWD', ['amount_high' => '700', 'starts_on' => '2026-10']))->assertCreated()->json('data');
        $this->assertSame(['500.000', '700.000', 'estimated'], [$stated['need']['value'], $stated['need_at_worst']['value'], $stated['need']['state']]);
        $this->assertSame(['500.000', '700.000'], [$stated['stated']['amount'], $stated['stated']['high']]);
        $this->getJson($at)->assertOk()->assertJsonPath('meta.total', 2);

        // An activity of the list has its names, and one somebody wrote stays as it was written.
        $this->postJson($at, [...self::words(), 'activity' => 'retail'])->assertCreated()->assertJsonPath('data.activity_named.name', 'Retail');
        $this->postJson($at, [...self::words(), 'activity' => 'A thing of ours'])->assertCreated()->assertJsonPath('data.activity_named', ['name' => 'A thing of ours', 'name_ar' => null]);
    }

    #[Test]
    public function a_request_sent_twice_writes_one_and_a_step_taken_twice_is_taken_once(): void
    {
        $at = $this->optionsOf($this->ours);
        $key = '0b0e9d3a-7b56-4c0e-9d5f-2f6f0f1f9a11';
        $id = $this->postJson($at, self::stated('500', 'KWD', ['request_key' => $key]))->assertCreated()->json('data.id');
        $this->postJson($at, self::stated('500', 'KWD', ['request_key' => $key]))->assertJsonPath('data.id', $id);
        $this->assertSame(1, StrategyCapitalOption::query()->withoutGlobalScopes()->count());

        $this->postJson("{$at}/{$id}/state", ['to' => 'asked', 'version' => 1])->assertOk()->assertJsonPath('data.version', 2);
        $this->postJson("{$at}/{$id}/state", ['to' => 'asked', 'version' => 1])->assertOk()->assertJsonPath('data.version', 2);
        $this->postJson("{$at}/{$id}/state", ['to' => 'turned_down', 'version' => 1, 'because' => 'Too soon'])->assertStatus(409)->assertJsonPath('problems.0', 'changed_meanwhile');
        $this->postJson("{$at}/{$id}/state", ['to' => 'turned_down', 'version' => 2])->assertStatus(422)->assertJsonPath('problems.0', 'say_why');
        $this->putJson("{$at}/{$id}", self::stated('800', 'KWD', ['version' => 1]))->assertStatus(409);
        $this->putJson("{$at}/{$id}", self::stated('500.00', 'KWD', ['version' => 2]))->assertStatus(422)->assertJsonPath('problems.0', 'nothing_changes');
        $this->putJson("{$at}/{$id}", [...self::words(), 'version' => 2])->assertStatus(422)->assertJsonPath('problems.0', 'say_what_it_takes');
        $this->putJson("{$at}/{$id}", self::stated('800', 'KWD', ['version' => 2]))->assertOk()->assertJsonPath('data.need.value', '800.000');
        $this->postJson("{$at}/{$id}/state", ['to' => 'went_ahead', 'version' => 3, 'because' => 'Signed'])->assertOk();
        $this->putJson("{$at}/{$id}", self::stated('900', 'KWD', ['version' => 4]))->assertStatus(422)->assertJsonPath('problems.0', 'is_over');

        $empty = $this->postJson($at, self::words())->assertCreated()->assertJsonPath('data.need.state', 'unavailable')->json('data.id');
        $this->postJson("{$at}/{$empty}/state", ['to' => 'asked', 'version' => 1])->assertStatus(422)->assertJsonPath('problems.0', 'say_what_it_takes');
    }

    #[Test]
    public function an_option_of_one_company_is_not_found_in_another(): void
    {
        $id = $this->ask($this->ours, self::stated('500', 'KWD'))->id;

        $this->getJson($this->optionsOf($this->ownBooks, "/{$id}"))->assertNotFound();
        $this->postJson($this->optionsOf($this->ownBooks, "/{$id}/state"), ['to' => 'withdrawn', 'version' => 2, 'because' => 'x'])->assertNotFound();
        $this->actingAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->getJson($this->optionsOf($this->ours))->assertForbidden();
    }

    /**
     * In dirhams at 12 to the dinar, 15,000 at hand:
     *
     *   ours, a plan of 1,000 dinars            12,000   leaves 3,000
     *   two books, stated 5,000 dirhams          5,000   too much
     *   own books, stated 2,500 dirhams          2,500   leaves   500
     */
    #[Test]
    public function options_of_several_companies_are_laid_in_one_currency_and_nothing_is_moved(): void
    {
        $this->mirror('ours')->rate('AED', '2026-07-01', '12');
        [$ours, $gulf, $studio] = [$this->ask($this->ours, self::planned()), $this->ask($this->twoBooks, self::stated('5000', 'AED')), $this->ask($this->ownBooks, self::stated('2500', 'AED', ['amount_high' => '3000']))];

        $laid = $this->postJson($this->group('capital/laid'), ['currency' => 'AED', 'available' => '15000'])->assertOk()->json('data');
        $this->assertSame([[$ours->id, 'fits', '12000.00', '3000.00'], [$gulf->id, 'too_much', '5000.00', null], [$studio->id, 'fits', '2500.00', '500.00']], array_map(
            static fn (array $row): array => [$row['option']['id'], $row['state'], $row['need']['value'], $row['left']['value'] ?? null], $laid['rows'],
        ));
        $this->assertSame('14500.00', $laid['taken']['value']);
        // 12,000 of 14,500 is 82.8 in a hundred.
        $this->assertSame([(string) $this->ours->id, '82.8'], [$laid['spread']['company'][0]['key'], $laid['spread']['company'][0]['share']]);
        // The plan did not say how it goes worse, so nothing after it is told for the worse case.
        $this->assertNull($laid['rows'][2]['left_at_worst']);
        // An amount alone is not enough to weigh, and says so.
        $this->assertNull($laid['rows'][1]['score']['value']);
        $this->assertNotNull($laid['rows'][1]['score']['why_none']);
        $this->assertSame(3, StrategyCapitalOption::query()->withoutGlobalScopes()->where('state', 'asked')->count());

        // Without a rate that is not guessed: it is not known what it takes, and no share is told of a sum with a part missing.
        $laid = $this->postJson($this->group('capital/laid'), ['currency' => 'JPY', 'available' => '15000'])->assertOk()->json('data');
        $this->assertSame(['need_not_known'], array_values(array_unique(array_column($laid['rows'], 'state'))));
        $this->assertSame([], $laid['spread']['company']);
    }

    #[Test]
    public function ties_between_companies_hold_the_order_and_count_one_investment_once(): void
    {
        [$ours, $gulf, $studio] = [$this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->twoBooks, self::stated('200', 'KWD')), $this->ask($this->ownBooks, self::stated('300', 'KWD'))];
        $tie = fn (StrategyCapitalOption $one, StrategyCapitalOption $other, string $kind) => $this->postJson($this->group('capital/ties'), ['option_id' => $one->id, 'other_option_id' => $other->id, 'kind' => $kind, 'because' => 'One building', 'language' => 'en']);

        $first = $tie($ours, $gulf, 'depends_on')->assertCreated()->json('data.id');
        $tie($ours, $gulf, 'depends_on')->assertOk()->assertJsonPath('data.id', $first);
        $tie($gulf, $ours, 'depends_on')->assertStatus(422)->assertJsonPath('problems.0', 'depends_the_other_way');
        $tie($gulf, $gulf, 'conflicts')->assertStatus(422);
        $tie($gulf, $studio, 'same_investment')->assertCreated();

        $laid = $this->postJson($this->group('capital/laid'), ['currency' => 'KWD', 'available' => '1000'])->assertOk()->json('data');
        $this->assertSame([[$gulf->id, 'fits'], [$ours->id, 'fits'], [$studio->id, 'counted_with']], array_map(static fn (array $row): array => [$row['option']['id'], $row['state']], $laid['rows']));
        $this->assertSame('300.000', $laid['taken']['value']);

        // The other end is in a company that was not chosen but is theirs, so it is named.
        $laid = $this->postJson($this->group('capital/laid', $this->ours, $this->ownBooks), ['currency' => 'KWD'])->assertOk()->json('data');
        $this->assertSame('waits_for', collect($laid['rows'])->firstWhere('option.id', $ours->id)['state']);
        $this->assertSame([$gulf->id], array_column($laid['outside'], 'id'));

        // Whoever does not know that company learns nothing of it, not even that something is missing.
        $stranger = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::MAY], [$this->books['ours']->id]), $this->ownBooks);
        $body = $this->actingAs($stranger)->postJson($this->group('capital/laid'), ['currency' => 'KWD'])->assertOk();
        $this->assertSame([[], [], ['fits', 'fits']], [$body->json('data.ties'), $body->json('data.outside'), array_column($body->json('data.rows'), 'state')]);
        $this->assertStringNotContainsString('Gulf', $body->getContent());
        $this->postJson($this->group('capital/ties'), ['option_id' => $ours->id, 'other_option_id' => $gulf->id, 'kind' => 'helps', 'because' => 'x', 'language' => 'en'])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_option');
        $this->deleteJson($this->group("capital/ties/{$first}"), ['because' => 'x'])->assertNotFound();

        $this->actingAs($this->insider)->deleteJson($this->group("capital/ties/{$first}"), ['because' => 'Two buildings'])->assertOk();
        $this->deleteJson($this->group("capital/ties/{$first}"), ['because' => 'Two buildings'])->assertOk();
        $this->assertSame(1, StrategyCapitalTie::query()->withoutGlobalScopes()->whereNull('ended_at')->count());
    }

    #[Test]
    public function two_that_look_like_one_investment_are_named_and_not_joined(): void
    {
        $there = ['country' => 'AE', 'activity' => 'Beauty Salon', 'act' => 'start'];
        [$one, $two] = [$this->ask($this->ours, self::stated('100', 'KWD', $there)), $this->ask($this->twoBooks, self::stated('200', 'KWD', ['activity' => 'beauty salon'] + $there))];

        $laid = $this->postJson($this->group('capital/laid'), ['currency' => 'KWD'])->assertOk()->json('data');
        $this->assertSame([['one_investment', [$one->id, $two->id]]], array_map(static fn (array $may): array => [$may['kind'], $may['option_ids']], $laid['may_be']));
        $this->assertSame('300.000', $laid['taken']['value']);
        $this->assertSame([null], array_values(array_unique(array_column($laid['rows'], 'left'))));
    }

    #[Test]
    public function the_law_is_read_for_each_company_and_one_that_fails_stops_no_other(): void
    {
        $there = ['country' => 'BH'];
        [$ours, $gulf, $studio] = [$this->ask($this->ours, self::planned(with: $there)), $this->ask($this->twoBooks, self::planned(with: $there)), $this->ask($this->ownBooks, self::planned(with: $there))];
        $this->app->instance(ReadsTheLaw::class, new class((int) $this->ours->id, (int) $this->twoBooks->id) implements ReadsTheLaw
        {
            public function __construct(private int $blocked, private int $fails) {}

            public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
            {
                return match ((int) $company->id) {
                    $this->blocked => new LegalStanding(LegalStanding::BLOCKED, blockers: [Said::of('strategy_group.capital.states.blocked')]),
                    $this->fails => throw new \RuntimeException('No answer for the company'),
                    default => new LegalStanding(LegalStanding::CLEAR),
                };
            }

            public function between(LegalEntity $one, LegalEntity $other): LegalStanding
            {
                return new LegalStanding(LegalStanding::CLEAR);
            }
        });

        $rows = collect($this->postJson($this->group('capital/laid'), ['currency' => 'KWD'])->assertOk()->json('data.rows'))->keyBy('option.id');
        $this->assertSame(['blocked', 'fits', 'fits'], [$rows[$ours->id]['state'], $rows[$gulf->id]['state'], $rows[$studio->id]['state']]);
        $this->assertSame('did_not_answer', $rows[$gulf->id]['law']['state']);
        $law = collect($rows[$gulf->id]['score']['parts'])->firstWhere('key', 'law');
        $this->assertNull($law['points'] ?? $law['value'] ?? null);
        $this->assertCount(1, $rows[$ours->id]['score']['blockers']);
    }
}
