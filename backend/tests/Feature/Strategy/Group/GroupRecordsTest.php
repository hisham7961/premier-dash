<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Group;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\StrategyGroupView;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WeighsCapital;
use Tests\TestCase;

/** What is written about several companies at once: who finds it, how it goes on, and what of it is kept. */
final class GroupRecordsTest extends TestCase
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
    public function a_record_is_there_for_whoever_holds_every_company_of_it_and_for_nobody_else(): void
    {
        $id = $this->write('selection', ['name' => 'Harbour side'])->assertCreated()->json('data.id');
        $this->getJson($this->group('records'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.companies.1.name', 'Gulf Harbour');
        // Seen beside one of its companies alone it would tell that there is another.
        $this->getJson($this->group('records', $this->ours))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->group("records/{$id}", $this->ours))->assertNotFound();

        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::MAY], [$this->books['ours']->id]), $this->ownBooks);
        $this->actingAs($reader)->getJson($this->group('records'))->assertOk()->assertJsonPath('meta.total', 0);

        foreach (['', '/versions'] as $of) {
            $this->getJson($this->group("records/{$id}{$of}"))->assertNotFound();
        }
        $this->putJson($this->group("records/{$id}"), ['name' => 'Mine', 'language' => 'en', 'version' => 1])->assertNotFound();
        $this->postJson($this->group("records/{$id}/state"), ['to' => 'set_aside', 'version' => 1])->assertNotFound();
        $this->postJson($this->group('records/selection'), ['name' => 'x', 'language' => 'en', 'company_ids' => [$this->ours->id, $this->twoBooks->id]])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_company');

        // Off for one of them, and it is gone for those who hold both. On again, and it is as it was.
        $this->actingAs($this->insider);
        $this->turnFor($this->twoBooks, false);
        $this->getJson($this->group("records/{$id}"))->assertNotFound();
        $this->turnFor($this->twoBooks, true);
        $this->getJson($this->group("records/{$id}"))->assertOk();
    }

    #[Test]
    public function the_trail_of_each_company_names_no_other(): void
    {
        $this->write('selection', ['name' => 'Harbour side'])->assertCreated();
        $trail = AuditLog::query()->withoutGlobalScopes()->where('action', 'strategy.group.written')->get();

        $this->assertCount(2, $trail);
        $this->assertStringNotContainsString('Harbour', $trail->toJson());
        $this->assertStringNotContainsString('"companies"', $trail->toJson());
    }

    #[Test]
    public function what_several_companies_have_with_one_another_is_in_the_trail_for_whoever_holds_them_all(): void
    {
        $id = $this->write('collaboration', ['about' => 'supply', 'purpose' => 'Buy together', 'sides' => [['company_id' => $this->ours->id], ['company_id' => $this->twoBooks->id]]])->assertCreated()->json('data.id');
        $this->postJson($this->group("records/{$id}/state"), ['to' => 'under_review', 'version' => 1])->assertOk();
        [$one, $two] = [$this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->twoBooks, self::stated('100', 'KWD'))];
        $tie = $this->postJson($this->group('capital/ties'), ['option_id' => $one->id, 'other_option_id' => $two->id, 'kind' => 'conflicts', 'because' => 'x', 'language' => 'en'])->assertCreated()->json('data.id');
        $this->deleteJson($this->group("capital/ties/{$tie}"), ['because' => 'x'])->assertOk();
        $read = fn (array $books): array => array_count_values(array_column($this->actingAs($this->userWith([P::ADMIN_VIEW, P::ADMIN_VIEW_AUDIT_LOG], $books))->getJson('/api/v1/admin/audit-log?per_page=100')->assertOk()->json('data'), 'action'));
        $shared = ['strategy.group.written', 'strategy.group.under_review', 'strategy.capital_tie.said', 'strategy.capital_tie.taken_back'];

        $alone = $read([$this->books['ours']->id]);
        $this->assertSame([], array_intersect_key($alone, array_flip($shared)));
        // What its own option went through is still there.
        $this->assertSame(1, $alone['strategy.capital_option.asked']);
        $both = $read([$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]);
        $this->assertSame([2, 2, 2, 2], array_map(static fn (string $act): int => $both[$act] ?? 0, $shared));
    }

    #[Test]
    public function what_rests_on_figures_needs_the_right_to_them(): void
    {
        $id = $this->write('comparison', ['currency' => 'KWD'])->assertCreated()->json('data.id');
        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_PREPARE], [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]), $this->ownBooks);

        $this->actingAs($reader)->getJson($this->group('records'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->group("records/{$id}"))->assertNotFound();
        $this->write('comparison', ['currency' => 'KWD'])->assertForbidden();
        $this->write('selection')->assertCreated();
    }

    #[Test]
    public function a_request_sent_twice_writes_one_and_two_changes_at_once_do_not_overwrite(): void
    {
        $key = ['request_key' => '0b0e9d3a-7b56-4c0e-9d5f-2f6f0f1f9a11'];
        $id = $this->write('selection', $key)->assertCreated()->json('data.id');
        $this->write('selection', $key)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, StrategyGroupView::query()->withoutGlobalScopes()->count());

        $change = fn (string $name, int $version) => $this->putJson($this->group("records/{$id}"), ['name' => $name, 'language' => 'en', 'version' => $version]);
        $change('Second', 1)->assertOk()->assertJsonPath('data.version', 2);
        $change('Third', 1)->assertStatus(409)->assertJsonPath('problems.0', 'changed_meanwhile');
        $change('Second', 2)->assertStatus(422)->assertJsonPath('problems.0', 'nothing_changes');
        $this->postJson($this->group("records/{$id}/state"), ['to' => 'agreed', 'version' => 2])->assertStatus(422)->assertJsonPath('problems.0', 'not_from_here');
        $this->assertSame([2, 1], array_column($this->getJson($this->group("records/{$id}/versions"))->assertOk()->json('data'), 'version'));
        $this->expectException(QueryException::class);
        DB::table('strategy_group_view_versions')->update(['name' => 'Otherwise']);
    }

    #[Test]
    public function a_proposal_is_kept_as_it_was_and_says_what_changed_since(): void
    {
        $one = $this->ask($this->ours, self::stated('100', 'KWD'));
        $two = $this->ask($this->twoBooks, self::stated('200', 'KWD'));
        $id = $this->write('comparison', ['currency' => 'KWD', 'available' => '250', 'option_ids' => [$one->id, $two->id]])->assertCreated()->assertJsonPath('data.proposal', null)->json('data.id');
        $body = $this->postJson($this->group("records/{$id}/state"), ['to' => 'proposed', 'version' => 1, 'because' => 'For the meeting'])->assertOk()->json('data');

        $this->assertSame([[$one->id, 'fits', '100.000'], [$two->id, 'too_much', '200.000']], array_map(static fn (array $row): array => [$row['option_id'], $row['state'], $row['need']], $body['proposal']['order']));
        $this->assertSame([], $body['proposal']['since']);
        $this->putJson($this->group("records/{$id}"), ['name' => 'x', 'language' => 'en', 'currency' => 'KWD', 'version' => 2])->assertStatus(422)->assertJsonPath('problems.0', 'holds_as_it_is');

        $this->putJson($this->optionsOf($this->ours, "/{$one->id}"), self::stated('60', 'KWD', ['version' => 2]))->assertOk();
        $body = $this->getJson($this->group("records/{$id}"))->assertOk()->json('data');
        $this->assertSame([['option_id' => $one->id, 'what' => 'changed']], $body['proposal']['since']);
        $this->assertSame('100.000', $body['proposal']['order'][0]['need']);
        $this->assertSame('60.000', $body['worked']['rows'][0]['need']['value']);
        // Nothing was decided or moved by proposing it.
        $this->assertSame(['asked', 'asked'], [$one->refresh()->state, $two->refresh()->state]);
        $this->write('comparison', ['currency' => 'KWD', 'option_ids' => [999999]])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_option');
    }

    /** 1,000 out and 4 x 400 back is 600 more, in each currency for itself. */
    #[Test]
    public function a_scenario_shows_each_company_by_itself_and_what_is_not_in_it(): void
    {
        $one = $this->ask($this->ours, self::planned());
        $bare = $this->ask($this->ours, self::stated('50', 'KWD'));
        $two = $this->ask($this->twoBooks, self::planned('AED'));
        $choice = static fn (int $id, string $case = 'base', int $later = 0): array => ['option_id' => $id, 'case' => $case, 'later_months' => $later];
        $body = $this->write('scenario', ['choices' => [$choice($one->id, later: 3), $choice($bare->id), $choice($two->id, 'worst')]])->assertCreated()->json('data');

        [$ours, $gulf] = $body['companies_then'];
        $this->assertSame(['600.000', 1], [$ours['options'][0]['figures']['net_cash']['value'], $ours['left_out']]);
        $this->assertCount(1, $ours['together']);
        $this->assertNotNull($ours['options'][1]['why_none']);
        // The plan did not say how it goes worse, and the likely case does not stand in for it.
        $this->assertSame([null, 1, []], [$gulf['options'][0]['figures'], $gulf['left_out'], $gulf['together']]);
        $this->write('scenario', ['choices' => [$choice(999999)]])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_option');
    }

    #[Test]
    public function two_companies_do_nothing_together_before_the_law_between_them_was_read(): void
    {
        $with = ['about' => 'supply', 'purpose' => 'Buy together', 'sides' => [['company_id' => $this->ours->id, 'gives' => 'Volume'], ['company_id' => $this->twoBooks->id, 'gets' => 'A better price']],
            'dealings' => [['from' => $this->ours->id, 'to' => $this->twoBooks->id, 'what' => 'Boxes', 'amount' => '100', 'currency' => 'KWD', 'every' => 'month', 'basis' => 'assumed']]];
        $this->write('collaboration', [...$with, 'dealings' => [['from' => $this->ours->id, 'to' => $this->ownBooks->id, 'what' => 'Boxes']]])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_company');
        $this->write('collaboration', [...$with, 'dealings' => [['from' => $this->ours->id, 'to' => $this->ours->id, 'what' => 'Boxes']]])->assertStatus(422)->assertJsonPath('problems.0', 'dealing_with_itself');

        $says = $this->law(LegalStanding::BLOCKED);
        $body = $this->write('collaboration', $with)->assertCreated()->json('data');
        $this->assertSame(['blocked', 1], [$body['between'][0]['standing']['state'], count($body['content']['dealings'])]);
        $step = fn (string $to, int $version, array $more = []) => $this->postJson($this->group("records/{$body['id']}/state"), ['to' => $to, 'version' => $version, ...$more]);
        $step('under_review', 1)->assertOk();
        $step('agreed', 2)->assertStatus(422)->assertJsonPath('problems.0', 'law_stands_in_the_way');
        $says->state = LegalStanding::NOT_PERMITTED;
        $step('agreed', 2, ['despite' => 'We go on'])->assertStatus(422)->assertJsonPath('problems.0', 'law_has_to_be_read');
        $says->state = LegalStanding::NOT_RESEARCHED;
        $step('agreed', 2)->assertStatus(422)->assertJsonPath('problems.0', 'law_is_not_settled');
        $says->state = 'fails';
        $step('agreed', 2)->assertStatus(422)->assertJsonPath('problems.0', 'law_is_not_settled');
        $says->state = LegalStanding::NOT_RESEARCHED;
        $step('agreed', 2, ['despite' => 'The adviser said yes by phone'])->assertOk()->assertJsonPath('data.state', 'agreed')->assertJsonPath('data.may_be_written', false);
        $this->assertStringContainsString('by phone', $this->getJson($this->group("records/{$body['id']}/versions"))->json('data.0.because'));
        // One that was agreed is asked about again when it begins.
        $says->state = LegalStanding::BLOCKED;
        $step('running', 3)->assertStatus(422)->assertJsonPath('problems.0', 'law_stands_in_the_way');
        $says->state = LegalStanding::CLEAR;
        $step('running', 3)->assertOk();
    }

    private function write(string $kind, array $with = [])
    {
        return $this->postJson($this->group('records/'.$kind), ['name' => 'Both', 'language' => 'en', 'company_ids' => [$this->ours->id, $this->twoBooks->id], ...$with]);
    }

    /** What the compliance center says between any two, for as long as the test wants it. */
    private function law(string $state): object
    {
        $law = new class($state) implements ReadsTheLaw
        {
            public function __construct(public string $state) {}

            public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
            {
                return new LegalStanding(LegalStanding::CLEAR);
            }

            public function between(LegalEntity $one, LegalEntity $other): LegalStanding
            {
                return $this->state === 'fails' ? throw new \RuntimeException('No answer') : new LegalStanding($this->state, blockers: $this->state === LegalStanding::BLOCKED ? [Said::of('strategy_group.capital.states.blocked')] : []);
            }
        };
        $this->app->instance(ReadsTheLaw::class, $law);

        return $law;
    }
}
