<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Models\FabricConflict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** Two that say different things: both stay as they were told, the figures that use them say so, and a person says which is right. */
final class TwoThatContradictTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10'], '2' => ['2026-05-20', '7']]);
        // For the very same moment it says something else.
        $this->sold('store', ['1' => ['2026-05-04', '12']]);
        $this->app->forgetScopedInstances();
    }

    #[Test]
    public function one_source_that_says_two_things_for_one_moment_is_kept_with_both(): void
    {
        $line = $this->got('conflicts')[0];
        $this->assertSame(['itself', 'open', '1', '2026-05-04', true], [$line['kind'], $line['state'], $line['key'], $line['day'], $line['is_material']]);
        $whole = $this->got('conflicts/'.$line['id']);
        $this->assertSame([['total', '12', '10']], array_map(static fn (array $one): array => [$one['field'], $one['counts'], $one['other']], $whole['fields']));
        $this->assertSame(['counts', 'other', 'neither'], array_column($whole['ways'], 'key'));
        $this->assertNotSame([], $whole['touches']);
        $this->assertSame(2, DB::table('fabric_records')->where('dataset', 'orders')->where('key', '1')->count());
    }

    /** It is the amount they do not agree about, not whether there was an order. */
    #[Test]
    public function only_the_figures_that_use_it_are_lowered_and_only_for_its_day(): void
    {
        $sales = $this->figure('store_sales', $this->ours);
        $this->assertSame(['estimated', '19.000'], [$sales->state, $sales->decimal()]);
        $this->assertStringContainsString('One record of these days is contradictory (Invented store-1).', (string) $sales->basisIn('en'));
        $this->assertStringContainsString('سجل واحد في هذه الأيام متضارب', (string) $sales->basisIn('ar'));
        $this->assertStringNotContainsString('contradictory', (string) $this->figure('store_order_count', $this->ours)->basisIn('en'));
        $this->assertStringNotContainsString('contradictory', (string) $this->figure('store_sales', $this->ours, from: '2026-05-05')->basisIn('en'));
    }

    #[Test]
    public function found_right_the_mark_is_lifted_and_nothing_is_overwritten(): void
    {
        $this->decide(FabricConflict::COUNTS)->assertOk()->assertJsonPath('data.state', 'decided');
        $this->app->forgetScopedInstances();
        $this->assertSame('19.000', $this->said('store_sales', $this->ours, from: '2026-05-04'));
        $this->assertSame([['enterprise.conflict.decided', (int) $this->insider->id]], DB::table('audit_logs')->where('action', 'like', 'enterprise.conflict.%')->get(['action', 'user_id'])->map(static fn (object $one): array => [$one->action, (int) $one->user_id])->all());
    }

    #[Test]
    public function found_wrong_the_figure_stays_marked_until_the_source_tells_it_right(): void
    {
        $this->decide(FabricConflict::OTHER)->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertSame('estimated 19.000', $this->said('store_sales', $this->ours));
        $this->sold('store', ['1' => ['2026-05-04', '10', ['seen_at' => '2026-05-21T10:00:00Z']]]);
        $this->lookAround();
        $this->assertSame('17.000', $this->said('store_sales', $this->ours));
        $this->assertSame('overtaken', DB::table('fabric_conflicts')->value('state'));
    }

    #[Test]
    public function an_answer_to_something_that_changed_meanwhile_is_refused(): void
    {
        $lock = $this->got('conflicts/'.$this->id())['lock'];
        $this->travel(2)->seconds();
        $this->sold('store', ['1' => ['2026-05-04', '15']]);
        $this->app->forgetScopedInstances();
        $this->decide(FabricConflict::COUNTS, $lock)->assertConflict()->assertJsonPath('problems.0', 'changed_meanwhile');
        $this->app->forgetScopedInstances();
        $this->decide(FabricConflict::COUNTS)->assertOk();
        $this->app->forgetScopedInstances();
        $this->decide(FabricConflict::OTHER)->assertConflict()->assertJsonPath('problems.0', 'answered_already');
    }

    /** One shop says 10, the other 11, and somebody tied the two. */
    #[Test]
    public function two_shops_that_tell_one_order_otherwise_are_found_and_end_by_agreeing(): void
    {
        $this->sold('store', ['77' => ['2026-05-10', '10']]);
        $this->sold('storeTwo', ['A77' => ['2026-05-10', '11']]);
        $this->tied('77', 'A77');
        $this->lookAround();
        $found = FabricConflict::query()->withoutGlobalScopes()->where('kind', 'two_sources')->sole();
        $this->assertSame([[(int) $this->at['store']->id, '77'], [(int) $this->at['storeTwo']->id, 'A77'], ['total' => ['10', '11']]], [[(int) $found->connect_source_id, $found->key], [(int) $found->other_source_id, $found->other_key], $found->said]);
        $this->lookAround();
        $this->assertSame(1, DB::table('fabric_conflicts')->where('kind', 'two_sources')->count());

        $this->sold('storeTwo', ['A77' => ['2026-05-10', '10', ['seen_at' => '2026-05-11T10:00:00Z']]]);
        $this->lookAround();
        $this->assertSame('agreed', DB::table('fabric_conflicts')->where('kind', 'two_sources')->value('state'));
    }

    /** Up to five in a hundred was agreed to let pass: 10 and 10.4 are one, 10 and 11 are two. */
    #[Test]
    public function a_difference_that_was_agreed_to_let_pass_lowers_nothing(): void
    {
        DB::table('fabric_trust_targets')->insert(['legal_entity_id' => $this->ours->id, 'dataset' => 'orders', 'version' => 1, 'tolerance_percent' => '5', 'state' => 'stands', 'because' => 'Rounding of the second shop', 'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->sold('store', ['5' => ['2026-05-06', '10'], '6' => ['2026-05-06', '10']]);
        $this->sold('store', ['5' => ['2026-05-06', '10.4'], '6' => ['2026-05-06', '11']]);
        $this->assertSame(['5' => false, '6' => true], DB::table('fabric_conflicts')->whereIn('key', ['5', '6'])->orderBy('key')->pluck('is_material', 'key')->all());
    }

    /** Whose mail it is belongs to nobody who settles amounts. */
    #[Test]
    public function what_is_of_a_person_is_said_to_differ_and_not_how(): void
    {
        $this->sold('store', ['8' => ['2026-05-06', '1', ['customer' => 'e'.str_repeat('a', 64)]]]);
        $this->sold('store', ['8' => ['2026-05-06', '1', ['customer' => 'e'.str_repeat('b', 64)]]]);
        $its = DB::table('fabric_conflicts')->where('key', '8')->first();
        $this->assertSame([['customer' => null], false], [json_decode($its->said, true), $its->is_material]);
        $field = $this->got('conflicts/'.$its->id)['fields'][0];
        $this->assertSame([false, null, null], [$field['is_shown'], $field['counts'], $field['other']]);
    }

    #[Test]
    public function the_reader_of_one_company_sees_no_number_of_another(): void
    {
        $id = $this->id();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->stranger)->getJson($this->address('conflicts'))->assertNotFound();
        $theirs = $this->actingAs($this->stranger)->getJson($this->address('conflicts', $this->theirs))->assertOk();
        $this->assertSame([[], 0], [$theirs->json('data'), $theirs->json('meta.total')]);
        $this->getJson($this->address('conflicts/'.$id, $this->theirs))->assertNotFound();
        $this->app->forgetScopedInstances();
        $this->sold($this->sources($this->theirs)['store'], ['1' => ['2026-05-04', '1']]);
        $blocks = array_column($this->getJson('/api/v1/enterprise/views/data.trust?companies[]='.$this->theirs->id)->assertOk()->json('data.blocks'), null, 'key');
        $this->assertSame(0, array_column($blocks['at_a_glance']['tiles'], null, 'key')['conflicts']['value']['value']);
    }

    private function id(): int
    {
        return (int) DB::table('fabric_conflicts')->orderBy('id')->value('id');
    }

    private function decide(string $believed, ?string $lock = null): TestResponse
    {
        $lock ??= $this->got('conflicts/'.$this->id())['lock'];

        return $this->actingAs($this->insider)->postJson($this->address('conflicts/'.$this->id().'/decide'), ['believed' => $believed, 'why' => 'Compared with the papers of the shop.', 'lock' => $lock]);
    }

    private function tied(string $one, string $other): void
    {
        $thing = DB::table('fabric_entities')->insertGetId(['legal_entity_id' => $this->ours->id, 'kind' => 'order', 'created_at' => now(), 'updated_at' => now()]);

        foreach (['store' => $one, 'storeTwo' => $other] as $source => $key) {
            DB::table('fabric_entity_links')->insert(['legal_entity_id' => $this->ours->id, 'kind' => 'order', 'fabric_entity_id' => $thing, 'origin' => $this->of($source), 'connect_source_id' => $this->at[$source]->id, 'key' => $key, 'state' => 'linked',
                'way' => 'person', 'rule' => 'by_hand', 'sureness' => 'certain', 'mark' => str_repeat('0', 32), 'why' => 'Invented', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        }
    }
}
