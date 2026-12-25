<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Guard\WhatTheGuardiansTell;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** What the addresses of the guardians answer, to whom, and what they refuse. */
final class GuardAddressesTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: [...self::READS_ALL, P::STRATEGY_ADMINISTER]);
    }

    #[Test]
    public function before_anything_looked_the_eight_guardians_stand_there_and_say_so(): void
    {
        $all = $this->read('')->assertOk()->assertJsonCount(8, 'data.guardians')->assertJsonPath('data.last_look_at', null)->assertJsonPath('data.sources', [])->json('data.guardians');
        $this->assertSame([null, null, true], [$all[0]['last_run'], $all[0]['looked_at'], $all[0]['is_on']]);
        $this->assertNotNull($all[0]['next_look_at']);
        $this->assertNotSame($all[0]['name']['text'], $all[0]['name']['text_ar']);
        $this->read('/incidents')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function an_incident_is_told_whole_with_how_it_was_found_and_what_can_be_done(): void
    {
        $this->salesThatFall();
        $this->look();

        $this->read('')->assertJsonPath('data.is_working', true)->assertJsonPath('data.withheld', 1);
        $listed = $this->read('/incidents?guardian=revenue')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        $whole = $this->read('/incidents/'.$listed['id'])->assertOk()->json('data');
        $this->assertSame($listed['title'], $whole['title']);
        $this->assertNotSame($whole['title']['text'], $whole['title']['text_ar']);
        $this->assertSame(['revenue_shift', 'slowing_sales'], collect($whole['findings'])->pluck('question')->sort()->values()->all());
        $this->assertNotSame('', $whole['diagnosis']['note']['text']);
        $this->assertSame(0, $whole['diagnosis']['withheld']);
        $this->assertSame('KWD', $whole['diagnosis']['clues'][1]['now']['currency'] ?? 'KWD');
        $offer = collect($whole['remedies'])->firstWhere('way', 'run_an_offer');
        $this->assertTrue($offer['needs_approval']);
        $this->assertSame('selling_price', $offer['assumptions'][0]['lever']);
        $this->assertSame(5, count($offer['simulated']['lines']));

        $run = $this->read('/guardians/revenue')->assertOk()->assertJsonPath('data.settings.sensitivity', 'normal')->assertJsonPath('data.versions', [])->json('data.latest');
        $this->read('/runs/'.$run['id'])->assertOk()->assertJsonPath('data.checks.0.question', $run['checks'][0]['question']);
    }

    /** Four weeks of June and the days of July, as they were sold, and nothing for whoever may not see them. */
    #[Test]
    public function the_figure_behind_an_incident_is_told_month_after_month(): void
    {
        $this->salesThatFall();
        $this->look();
        $found = $this->incident('sales_fall');
        $told = $this->read('/incidents/'.$found->id.'/course')->assertOk()->assertJsonPath('data.metric', 'revenue')->assertJsonPath('data.kind', 'money')->assertJsonPath('data.of_all', false)->json('data.points');
        $this->assertCount(13, $told);
        $this->assertSame([['2026-07-01', '2026-07-04'], false, true], [$told[12]['days'], $told[12]['is_whole'], $told[11]['is_whole']]);
        $this->assertSame('KWD', $told[11]['metric']['currency']);

        $some = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), $this->ours);
        $this->read('/incidents/'.$found->id.'/course', $some)->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->guardAt('/incidents/'.$found->id.'/course', $this->twoBooks))->assertNotFound();
    }

    #[Test]
    public function a_list_is_as_long_as_was_asked_for(): void
    {
        foreach (['/incidents', '/remedies'] as $list) {
            $this->read($list.'?per_page=50')->assertOk()->assertJsonPath('meta.per_page', 50);
            $this->read($list.'?per_page=1000')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        }
    }

    #[Test]
    public function a_remedy_in_the_list_says_who_holds_its_incident(): void
    {
        $this->salesThatFall();
        $this->look();
        $found = $this->incident('sales_fall');
        $this->callAs($this->insider, 'POST', $this->guardAt('/incidents/'.$found->id.'/take'))->assertSuccessful();

        $listed = $this->read('/remedies?state=offered&per_page=50')->assertOk()->json('data');
        $this->assertSame($this->insider->id, collect($listed)->firstWhere('incident.id', $found->id)['incident']['holder']['id']);
    }

    #[Test]
    public function who_can_be_told_is_everybody_who_may_see_the_company_in_the_center(): void
    {
        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), $this->ours);
        $elsewhere = $this->userWith([P::STRATEGY_VIEW], []);
        $told = array_column($this->read('/guardians/revenue/people')->assertOk()->json('data'), 'id');

        $this->assertContains($reader->id, $told);
        $this->assertNotContains($elsewhere->id, $told);
        $this->read('/guardians/revenue/people', $reader)->assertForbidden();
    }

    /** What is missing is counted and not named, and somebody else's is not there at all. */
    #[Test]
    public function what_rests_on_figures_a_reader_may_not_see_is_not_there_for_them(): void
    {
        $this->salesThatFall();
        $this->look();
        $found = $this->incident('sales_fall');
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]), $this->ours);

        $this->read('/incidents', $blind)->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.withheld', 3);
        $this->read('/incidents/'.$found->id, $blind)->assertNotFound();
        $this->send('/incidents/'.$found->id.'/take', [], $blind)->assertNotFound();
        $way = $this->unattended($this->ours, fn () => StrategyRemedy::query()->where('incident_id', $found->id)->firstOrFail());
        $this->read('/remedies/'.$way->id, $blind)->assertNotFound();
        $this->send('/remedies/'.$way->id.'/choose', ['because' => 'I may'], $blind)->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->guardAt('/incidents/'.$found->id, $this->twoBooks))->assertNotFound();

        // Somebody who may see it, and not what a remedy would do to every figure.
        $some = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::SALES_VIEW, P::FINANCE_VIEW], [$this->books['ours']->id]), $this->ours);
        $seen = $this->read('/incidents/'.$found->id, $some)->assertOk()->json('data');
        $this->assertGreaterThan(0, $seen['diagnosis']['withheld']);
        $offer = collect($seen['remedies'])->firstWhere('way', 'run_an_offer');
        $this->assertSame([null, true], [$offer['simulated'], $offer['simulated_withheld']]);
        $this->send('/incidents/'.$found->id.'/take', [], $some)->assertForbidden();
    }

    #[Test]
    public function an_incident_is_taken_given_put_off_silenced_opened_judged_and_closed(): void
    {
        $this->salesThatFall();
        $this->look();
        $at = '/incidents/'.$this->incident('sales_fall')->id;
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), $this->ours);

        $this->send($at.'/take', [])->assertOk()->assertJsonPath('data.holder.id', $this->insider->id)->assertJsonPath('data.state', 'taken');
        $this->assertNotContains($blind->id, array_column($this->read($at.'/people')->assertOk()->json('data'), 'id'));

        foreach ([$blind->id, 987654] as $nobody) {
            $this->send($at.'/take', ['holder_id' => $nobody])->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_it']);
        }

        $this->send($at.'/snooze', ['until' => '2027-07-05'])->assertUnprocessable()->assertJsonPath('problems', ['snooze_out_of_range']);
        $this->send($at.'/snooze', ['until' => '2026-07-20'])->assertOk()->assertJsonPath('data.quiet_until', '2026-07-20');
        $this->send($at.'/mute', [])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->send($at.'/mute', ['note' => 'We know'])->assertOk()->assertJsonPath('data.state', 'muted');
        $this->send($at.'/wake', [])->assertOk()->assertJsonPath('data.state', 'taken');
        $this->send($at.'/judge', ['verdict' => 'true'])->assertUnprocessable()->assertJsonValidationErrors('verdict');
        $this->send($at.'/judge', ['verdict' => 'right'])->assertOk()->assertJsonPath('data.verdict', 'right');
        $closed = $this->send($at.'/close', ['verdict' => 'known', 'note' => 'It is summer'])->assertOk()->assertJsonPath('data.state', 'closed')->json('data.history');
        $this->assertSame(['closed', 'judged', 'woken', 'muted', 'snoozed', 'taken'], array_slice(array_column($closed, 'step'), 0, 6));
        $this->assertSame('It is summer', $closed[0]['note']);
        $this->read('/guardians/revenue')->assertJsonPath('data.learned.judged', 1);
    }

    #[Test]
    public function how_a_guardian_watches_takes_the_permission_a_password_and_a_reason(): void
    {
        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]), $this->ours);
        $path = $this->guardAt('/guardians/revenue');
        $new = ['cadence' => 'weekly', 'weekday' => 1, 'hour' => 9, 'tells_from' => 'critical', 'because' => 'Once a week is enough'];

        $this->callAs($reader, 'PUT', $path, $new)->assertForbidden();
        $this->callAs($this->insider, 'PUT', $path, $new, freshPassword: false)->assertForbidden();
        $this->callAs($this->insider, 'PUT', $path, ['hour' => 25] + $new)->assertUnprocessable()->assertJsonValidationErrors('hour');
        $this->callAs($this->insider, 'PUT', $path, ['told_to' => [987654]] + $new)->assertUnprocessable()->assertJsonPath('problems', ['may_not_be_told']);
        $this->callAs($this->insider, 'PUT', $path, $new)->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.settings.cadence', 'weekly');
        $this->callAs($this->insider, 'PUT', $path, $new)->assertUnprocessable()->assertJsonPath('problems', ['nothing_changes']);
        $this->read('/guardians/revenue')->assertJsonPath('data.versions.0.because', 'Once a week is enough')->assertJsonFragment(['text' => 'How often: every day, now every week']);
        $this->read('/guardians/everything')->assertNotFound();
    }

    #[Test]
    public function what_a_guardian_looks_for_is_asked_for_and_holds_from_the_yes_on(): void
    {
        $path = $this->guardAt('/guardians/revenue/proposals');
        $limits = ['limits' => ['revenue_shift' => ['percent' => '25']], 'because' => 'Ten percent is nothing here'];

        $this->callAs($this->insider, 'POST', $path, $limits, freshPassword: false)->assertForbidden();
        $this->callAs($this->insider, 'POST', $path, ['limits' => ['revenue_shift' => ['percent' => 'much']]] + $limits)->assertUnprocessable()->assertJsonValidationErrors('limits.revenue_shift.percent');
        $this->callAs($this->insider, 'POST', $path, ['limits' => ['revenue_shift' => ['colour' => '5']]] + $limits)->assertUnprocessable()->assertJsonPath('problems', ['no_such_limit']);
        $asked = $this->callAs($this->insider, 'POST', $path, $limits)->assertCreated()->assertJsonPath('data.state', 'proposed')->json('data.approval_id');
        $this->assertSame(1, $this->guardian('revenue')->version);
        $this->assertSame([], $this->answered($asked));
        $this->assertSame([2, ['revenue_shift' => ['percent' => '25']]], [$this->guardian('revenue')->version, $this->guardian('revenue')->limits]);

        // 12.5 percent is no shift any more, and the other question still sees months that slow down.
        $this->salesThatFall();
        $this->look();
        $this->assertSame(['nothing', 'found'], [$this->checks('revenue')['revenue_shift'], $this->checks('revenue')['slowing_sales']]);
    }

    #[Test]
    public function a_look_that_is_asked_for_is_taken_in_the_next_turn(): void
    {
        $this->look();
        $this->assertNull($this->look());
        $this->send('/guardians/cash/look', [])->assertAccepted()->assertJsonPath('data.is_waiting_to_look', true);
        $this->look();
        $this->read('/guardians/cash')->assertJsonPath('data.latest.because', 'asked')->assertJsonPath('data.is_waiting_to_look', false);

        $this->callAs($this->insider, 'PUT', $this->guardAt('/guardians/cash'), ['is_on' => false, 'because' => 'Not now'])->assertOk()->assertJsonPath('data.next_look_at', null);
        $this->send('/guardians/cash/look', [])->assertUnprocessable()->assertJsonPath('problems', ['guardian_is_off']);
    }

    #[Test]
    public function what_the_guardians_found_stands_where_everybody_looks(): void
    {
        $this->salesThatFall();
        $this->look();
        $found = $this->incident('sales_fall');
        $search = $this->callAs($this->insider, 'GET', '/api/v1/strategy/companies/'.$this->ours->id.'/search?q=revenue')->assertOk()->json('data');
        $this->assertStringContainsString('/strategy/incidents/'.$found->id, (string) json_encode($search, JSON_UNESCAPED_SLASHES));

        $days = DateRange::of(CarbonImmutable::today(), CarbonImmutable::today());
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]), $this->ours);
        $tell = fn (User $who): array => $this->readingAs($who, function () use ($who, $days): array {
            $surfaces = app(WhatTheGuardiansTell::class);
            $knows = app(CompanyKnowledge::class)->of($this->ours);

            return [$surfaces->waiting($this->ours, $who, new PutOff), $surfaces->cards(new TowerAsk($knows, $who, $days))[0], $surfaces->part(new BriefAsk($knows, $days, $who)), $surfaces->row($this->ours, $who)->facts[0]];
        });

        [$waits, $card, $brief, $row] = $tell($this->insider);
        $this->assertSame(['guard.incident_nobody_took'], array_values(array_unique(array_column($waits, 'kind'))));
        $this->assertSame([TowerCard::ACT, 2, '2'], [$card->state, $card->count, $row->value]);
        $this->assertCount(2, $brief->facts);

        // Whoever may not see them is not told that all is well.
        [$waits, $card, $brief, $row] = $tell($blind);
        $this->assertSame([[], TowerCard::UNKNOWN, null, null], [$waits, $card->state, $brief, $row->value]);
        $this->assertSame('strategy_guard.tower.withheld', $row->whyNone->key);
    }

    #[Test]
    public function many_that_nobody_took_do_not_push_out_the_one_somebody_has(): void
    {
        $this->salesThatFall();
        $this->look();
        $row = $this->incident('sales_fall')->getAttributes();
        $copy = static fn (int $nth, array $with): bool => DB::table('strategy_incidents')->insert([...array_diff_key($row, ['id' => null]), 'key' => 'copy-'.$nth, ...$with]);
        $this->unattended($this->ours, function () use ($copy): void {
            foreach (range(1, 55) as $nth) {
                $copy($nth, ['severity' => 'critical', 'holder_id' => null]);
            }

            $copy(99, ['severity' => 'low', 'state' => 'taken', 'holder_id' => $this->insider->id]);
        });
        $waits = $this->readingAs($this->insider, fn (): array => app(WhatTheGuardiansTell::class)->waiting($this->ours, $this->insider, new PutOff));
        $own = array_values(array_filter($waits, static fn (Waiting $one): bool => $one->kind === 'guard.incident'));
        $this->assertSame([1, true, false], [count($own), $own[0]->isTheirs, $own[0]->hasMoreBehind]);
        $free = array_values(array_filter($waits, static fn (Waiting $one): bool => $one->kind === 'guard.incident_nobody_took'));
        $this->assertSame([50, true], [count($free), end($free)->hasMoreBehind]);
    }

    /** @return TestResponse<JsonResponse> */
    private function read(string $path, ?User $as = null): TestResponse
    {
        return $this->callAs($as ?? $this->insider, 'GET', $this->guardAt($path));
    }

    /** @param  array<string, mixed>  $with */
    private function send(string $path, array $with, ?User $as = null): TestResponse
    {
        return $this->callAs($as ?? $this->insider, 'POST', $this->guardAt($path), $with);
    }
}
