<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Jobs\ReevaluateAfterChange;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalEntitySuccession;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceOutcome;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What a decision to expand led to, and one company following another. Both are links: they say
 * something about two records and change neither.
 */
final class ExpansionAndSuccessionTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private LegalEntity $second;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->second = $this->entityOf(null, ['name' => 'Example Components']);
        $this->clerk = $this->clerkOf($this->company, $this->second);
        $this->placeOnTheMap('AE');
    }

    #[Test]
    public function a_decision_to_expand_leads_to_the_one_thing_it_chose(): void
    {
        $saudi = $this->placeOnTheMap('SA', 'SA');
        $branch = $this->placeIn($this->entity, ['name' => 'Example Riyadh branch', 'jurisdiction_id' => $saudi->id]);
        $here = $this->placeIn($this->entity, ['name' => 'Example Deira shop', 'country_code' => 'AE']);
        $theirs = $this->placeIn($this->second, ['name' => 'Another company\'s shop', 'jurisdiction_id' => $saudi->id]);
        $act = $this->decidedToExpand('SA', 'establishment');

        $this->link($act, 'planned_entity', $this->second->id)->assertUnprocessable()->assertJsonPath('problems', ['not_what_was_decided:vehicle']);
        $this->link($act, 'subsidiary', 1)->assertUnprocessable()->assertJsonPath('problems', ['unknown:vehicle']);
        $this->link($act, 'establishment', $theirs->id)->assertUnprocessable()->assertJsonPath('problems', ['unknown:id']);
        $this->link($act, 'establishment', $here->id)->assertUnprocessable()->assertJsonPath('problems', ['not_in_that_country:id']);

        $before = $this->rowsOf($this->entity);
        $said = $this->link($act, 'establishment', $branch->id)->assertCreated()->json('data');

        $this->assertSame(['type' => 'establishment', 'id' => (int) $branch->id, 'name' => 'Example Riyadh branch', 'name_ar' => null, 'withheld' => false], $said);
        $this->assertSame($before, $this->rowsOf($this->entity), 'the company that decided is not changed by it');
        $page = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'governance-acts/'.$act->id))->json('data');
        $this->assertSame($said, $page['outcome']);
        $this->assertSame(
            ['target_jurisdiction', 'SA', ['name' => $saudi->name, 'name_ar' => $saudi->name_ar]],
            [$page['details'][0]['key'], $page['details'][0]['value'], $page['details'][0]['named']],
            'the place is given with its name, so that no page prints a code',
        );

        $this->link($act, 'establishment', $branch->id)->assertUnprocessable()->assertJsonPath('problems', ['this_decision_already_led_to_something:vehicle']);
        $this->assertSame(1, AuditLog::query()->where('action', 'legal.governance.outcome_linked')->count());
    }

    #[Test]
    public function only_a_decision_on_record_that_is_about_expanding_leads_to_anything(): void
    {
        $branch = $this->placeIn($this->entity, ['country_code' => 'AE']);
        $draft = LegalGovernanceAct::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => GovernanceActKind::EXPANSION_DECISION, 'title' => 'A draft',
            'particulars' => ['target_jurisdiction' => 'AE'], 'decided_by_body' => 'board', 'decision_mode' => 'meeting',
            'decided_on_is_unknown' => true, 'record_state' => LegalGovernanceAct::DRAFTED, 'content_digest' => str_repeat('0', 64), 'recorded_at' => now(),
        ]);
        $other = $this->recordedAct($this->entity, GovernanceActKind::ESTABLISHMENT_CHANGE, ['change' => 'Opened a shop']);

        $this->link($draft, 'establishment', $branch->id)->assertUnprocessable()->assertJsonPath('problems', ['act_is_not_recorded:vehicle']);
        $this->link($other, 'establishment', $branch->id)->assertUnprocessable()->assertJsonPath('problems', ['that_decision_cannot_cause_this:vehicle']);
        $this->assertSame(0, LegalGovernanceOutcome::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_new_company_comes_of_a_decision_only_for_somebody_who_holds_both(): void
    {
        $planned = $this->entityOf(null, ['name' => 'Example Newco', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'country_code' => 'SA']);
        $old = $this->entityOf(null, ['name' => 'Example Oldco', 'country_code' => 'SA', 'formation_date' => '2019-01-01']);
        $this->let($this->clerk, $old);
        $act = $this->decidedToExpand('SA', 'planned_entity');

        // One this person does not hold is not there.
        $this->link($act, 'planned_entity', $planned->id)->assertUnprocessable()->assertJsonPath('problems', ['unknown:id']);
        $this->let($this->clerk, $planned);
        $this->link($act, 'planned_entity', $old->id)->assertUnprocessable()->assertJsonPath('problems', ['it_was_there_before_the_decision:id']);
        $this->link($act, 'planned_entity', $this->entity->id)->assertUnprocessable()->assertJsonPath('problems', ['unknown:id']);
        $this->link($act, 'planned_entity', $planned->id)->assertCreated()->assertJsonPath('data.name', 'Example Newco');

        // Its own line of life says where it came from.
        $origin = $this->timeline($planned, $this->clerk)['events'][0];
        $this->assertSame(['came_of_a_decision', '2024-02-01', (int) $this->entity->id], [$origin['event'], $origin['on'], $origin['entity_id']]);

        // Somebody who holds one of the two is told something is there, and not what.
        $reader = $this->readerOf($this->company);
        $this->assertSame(
            ['type' => 'planned_entity', 'id' => null, 'name' => null, 'name_ar' => null, 'withheld' => true],
            $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'governance-acts/'.$act->id))->assertOk()->json('data.outcome'),
        );
        $theirs = $this->readerOf($planned);
        $this->assertNotContains('came_of_a_decision', array_column($this->timeline($planned, $theirs)['events'], 'event'));
    }

    #[Test]
    public function opening_a_branch_abroad_asks_once_what_the_company_owes_there(): void
    {
        $saudi = $this->placeOnTheMap('SA', 'SA');
        $act = $this->decidedToExpand('SA', 'establishment');
        Queue::fake();

        $branch = $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'establishments'), [
            'kind' => 'branch', 'name' => 'Example Riyadh branch', 'jurisdiction_id' => $saudi->id,
            'effective_on' => '2024-03-01', 'opened_on' => '2024-03-01', 'caused_by_act_id' => $act->id,
        ])->assertCreated()->json('data.id');
        $this->link($act, 'establishment', $branch)->assertCreated();

        Queue::assertPushed(ReevaluateAfterChange::class, 1);

        // A branch is a place of its company. It is no company of its own anywhere this counts them.
        $this->assertSame(['SA'], LegalEntityEstablishment::query()->withoutGlobalScopes()->whereKey($branch)->pluck('country_code')->all());
        $tower = $this->actingAs($this->clerk)->getJson('/api/v1/legal/control-tower?entities=all')->assertOk();
        $this->assertSame(2, $tower->json('data.figures.legal_entities_live.value'));
        $this->assertSame(2, LegalEntity::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function one_company_following_another_moves_no_row_of_either(): void
    {
        $act = $this->decidedToMerge('merger_by_absorption');
        $this->rowsToKeep($this->second);
        $before = [$this->rowsOf($this->entity), $this->rowsOf($this->second)];
        $figures = $this->actingAs($this->clerk)->getJson('/api/v1/legal/control-tower?entities=all')->json('data.figures');

        $said = $this->succeed($this->entity, [
            'predecessor_id' => $this->second->id, 'structure' => 'merger_by_absorption', 'effective_on' => '2024-06-01', 'caused_by_act_id' => $act->id,
        ])->assertCreated()->json('data');

        $this->assertSame(['predecessor', 'Example Components', '2024-06-01', 'merger_by_absorption'], [
            $said['side'], $said['company']['name'], $said['effective_on'], $said['structure']['key'],
        ]);
        $this->assertStringContainsString('nothing has passed in law', $said['effect']['text']);
        $this->assertSame($before, [$this->rowsOf($this->entity), $this->rowsOf($this->second)]);
        // Counted as often as before: linking two companies adds neither to the other.
        $this->assertEquals($figures, $this->actingAs($this->clerk)->getJson('/api/v1/legal/control-tower?entities=all')->json('data.figures'));

        $there = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->second, 'successions'))->assertOk()->json('data.0');
        $this->assertSame(['successor', 'Example Trading'], [$there['side'], $there['company']['name']]);
        $this->assertContains('went_to_another', array_column($this->timeline($this->second, $this->clerk)['events'], 'event'));
        $this->assertContains('took_over_another', array_column($this->timeline($this->entity, $this->clerk)['events'], 'event'));

        // A company absorbed once is not there to be absorbed again, and nobody follows themselves.
        $third = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Third']));
        $again = $this->recordedAct($third, GovernanceActKind::REORGANISATION, ['what_changed' => 'A merger', 'structure' => 'merger_by_absorption']);
        $this->succeed($third, ['predecessor_id' => $this->second->id, 'structure' => 'merger_by_absorption', 'effective_on' => '2024-07-01', 'caused_by_act_id' => $again->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['it_was_already_absorbed:successor_id']);
        $back = $this->recordedAct($this->second, GovernanceActKind::REORGANISATION, ['what_changed' => 'A sale', 'structure' => 'asset_purchase']);
        $this->succeed($this->second, ['predecessor_id' => $this->entity->id, 'structure' => 'asset_purchase', 'effective_on' => '2024-07-01', 'caused_by_act_id' => $back->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['they_would_follow_each_other:successor_id']);
    }

    #[Test]
    public function it_takes_both_companies_a_decision_and_a_day_that_has_come(): void
    {
        $act = $this->decidedToMerge('asset_purchase');
        $whole = ['successor_id' => $this->second->id, 'structure' => 'asset_purchase', 'effective_on' => '2024-06-01', 'caused_by_act_id' => $act->id];

        foreach ([
            'needs_a_decision:caused_by_act_id' => ['caused_by_act_id' => null],
            'missing:successor_id' => ['successor_id' => null],
            'the_same_company:successor_id' => ['successor_id' => $this->entity->id],
            'one_or_the_other:successor_id' => ['predecessor_id' => $this->second->id],
            'unknown:structure' => ['structure' => 'a_swap'],
            'not_what_was_decided:structure' => ['structure' => 'share_purchase'],
            'not_yet:effective_on' => ['effective_on' => '2099-01-01'],
            'before_it_was_decided:effective_on' => ['effective_on' => '2024-01-31'],
            'unknown:caused_by_act_id' => ['caused_by_act_id' => 999999],
        ] as $problem => $different) {
            $this->succeed($this->entity, $different + $whole)->assertUnprocessable()->assertJsonPath('problems', [$problem]);
        }

        // Somebody who holds one of the two can neither say it nor read who the other one is.
        $one = $this->clerkOf($this->company);
        $this->actingAs($one)->postJson($this->entityUrl($this->entity, 'successions'), $whole)
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:successor_id']);
        $row = $this->succeed($this->entity, $whole)->assertCreated()->json('data');
        $seen = $this->actingAs($one)->getJson($this->entityUrl($this->entity, 'successions'))->assertOk();
        $this->assertSame([null, true], [$seen->json('data.0.company'), $seen->json('data.0.withheld')]);
        $this->assertStringNotContainsString('Example Components', $seen->getContent());
        $this->assertStringNotContainsString('Example Components', $this->actingAs($one)->getJson($this->entityUrl($this->entity, 'timeline'))->getContent());
        $this->actingAs($one)->postJson($this->entityUrl($this->entity, 'successions/'.$row['id'].'/withdraw'), ['reason' => 'Wrong company'])
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:successor_id']);

        // The company that went knows it, and the one that never had a grant to either knows nothing.
        $this->actingAs($this->readerOf($this->other))->getJson($this->entityUrl($this->entity, 'successions'))->assertNotFound();
    }

    #[Test]
    public function what_was_paid_is_read_from_the_decision_and_withheld_with_it(): void
    {
        $act = $this->decidedToMerge('share_purchase', [
            'consideration_amount' => '125000.50', 'consideration_currency' => 'AED', 'consideration_on' => '2024-06-15', 'conditions' => ['Clearance by the example authority'],
        ]);
        $this->succeed($this->entity, ['predecessor_id' => $this->second->id, 'structure' => 'share_purchase', 'effective_on' => '2024-06-15', 'caused_by_act_id' => $act->id])->assertCreated();

        $read = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'successions'))->json('data.0');
        $this->assertSame(['amount' => '125000.50', 'currency' => 'AED', 'on' => '2024-06-15'], $read['consideration']);
        $this->assertSame(['Clearance by the example authority'], $read['conditions']);

        $masked = $this->actingAs($this->readerOf($this->company, $this->second))->getJson($this->entityUrl($this->entity, 'successions'))->assertOk();
        $this->assertSame([true, null, []], [$masked->json('data.0.masked'), $masked->json('data.0.consideration'), $masked->json('data.0.conditions')]);
        $this->assertStringNotContainsString('125000', $masked->getContent());
        $this->assertStringNotContainsString('Clearance', $masked->getContent());
        $this->assertSame(array_keys($read), array_keys($masked->json('data.0')));
        $this->assertStringNotContainsString('125000', (string) AuditLog::query()->get()->toJson());
    }

    #[Test]
    public function a_link_that_was_a_mistake_is_taken_back_and_kept(): void
    {
        $act = $this->decidedToMerge('merger_by_absorption');
        $body = ['predecessor_id' => $this->second->id, 'structure' => 'merger_by_absorption', 'effective_on' => '2024-06-01', 'caused_by_act_id' => $act->id];
        $id = $this->succeed($this->entity, $body)->json('data.id');
        $this->succeed($this->entity, $body)->assertUnprocessable()->assertJsonPath('problems', ['already_recorded:successor_id']);

        $url = $this->entityUrl($this->second, 'successions/'.$id.'/withdraw');
        $this->actingAs($this->clerk)->postJson($url)->assertUnprocessable()->assertJsonPath('problems', ['missing:reason']);
        $this->actingAs($this->clerk)->postJson($url, ['reason' => 'The other company was meant'])->assertOk()->assertJsonPath('data.withdrawal_reason', 'The other company was meant');
        $this->actingAs($this->clerk)->postJson($url, ['reason' => 'Again'])->assertUnprocessable()->assertJsonPath('problems', ['already_withdrawn:reason']);

        $this->assertNotContains('went_to_another', array_column($this->timeline($this->second, $this->clerk)['events'], 'event'));
        $this->succeed($this->entity, $body)->assertCreated();
        $this->assertSame(2, LegalEntitySuccession::query()->withoutGlobalScopes()->count());
        $this->actingAs($this->readerOf($this->company, $this->second))->postJson($this->entityUrl($this->entity, 'successions'), $body)->assertForbidden();
    }

    #[Test]
    public function the_database_holds_one_outcome_each_and_a_decision_of_one_of_the_two(): void
    {
        $act = $this->decidedToExpand('AE', 'establishment');
        $third = $this->entityOf(null, ['name' => 'Example Third']);
        $theirs = $this->recordedAct($third, GovernanceActKind::REORGANISATION, ['what_changed' => 'Something of theirs']);
        $place = $this->placeIn($this->entity, ['country_code' => 'AE']);

        $refused = [
            'two things' => fn () => DB::table('legal_governance_outcomes')->insert(['legal_entity_id' => $this->entity->id, 'legal_governance_act_id' => $act->id, 'planned_entity_id' => $this->second->id, 'legal_entity_establishment_id' => $place->id]),
            'nothing' => fn () => DB::table('legal_governance_outcomes')->insert(['legal_entity_id' => $this->entity->id, 'legal_governance_act_id' => $act->id]),
            'a decision of neither' => fn () => DB::table('legal_entity_successions')->insert(['legal_entity_id' => $this->entity->id, 'successor_id' => $this->second->id, 'structure' => 'asset_purchase', 'effective_on' => '2024-01-01', 'legal_governance_act_id' => $theirs->id, 'act_entity_id' => $third->id]),
            'itself' => fn () => DB::table('legal_entity_successions')->insert(['legal_entity_id' => $this->entity->id, 'successor_id' => $this->entity->id, 'structure' => 'asset_purchase', 'effective_on' => '2024-01-01', 'legal_governance_act_id' => $act->id, 'act_entity_id' => $this->entity->id]),
        ];

        foreach ($refused as $what => $write) {
            try {
                DB::transaction($write);
                $this->fail($what.' was written');
            } catch (QueryException $refusal) {
                $this->assertStringContainsString('violates check constraint', $refusal->getMessage(), $what);
            }
        }
    }

    #[Test]
    public function a_companys_life_is_told_in_order_and_what_has_no_day_is_set_apart(): void
    {
        $dubai = $this->placeOnTheMap('AE-DU', 'AE', 'emirate');
        $this->entity->forceFill(['formation_date' => '2020-01-15'])->save();
        $renaming = $this->recordedAct($this->entity, GovernanceActKind::RESOLUTION_OTHER, ['business' => 'Rent a shop'], ['decided_on' => '2024-02-01']);
        $registered = $this->recordedAct($this->entity, GovernanceActKind::CAPITAL_CHANGE, ['direction' => 'increase', 'new_amount' => '100000', 'currency' => 'AED'], ['decided_on' => '2024-03-01']);
        $this->proofOf($registered, '2024-03-20');
        $undated = $this->recordedAct($this->entity, GovernanceActKind::RESOLUTION_OTHER, ['business' => 'Nobody wrote down when'], ['decided_on' => null, 'decided_on_is_unknown' => true]);
        $shop = $this->placeIn($this->entity, ['name' => 'Example Deira shop', 'opened_on' => '2024-02-01', 'closed_on' => '2024-12-31']);
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $dubai->id, 'kind' => 'commercial_registration', 'number' => 'EX-CR-1', 'status' => 'active', 'effective_from' => '2020-02-01',
        ]);
        LegalEntityChange::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'subject' => LegalEntityChange::IDENTITY, 'subject_id' => $this->entity->id, 'action' => LegalEntityChange::CHANGED,
            'effective_on' => '2024-05-01', 'provenance' => 'asserted', 'before' => ['functional_currency' => 'AED'], 'after' => ['functional_currency' => 'USD'], 'recorded_at' => now(),
        ]);

        $told = $this->timeline($this->entity, $this->clerk);

        $this->assertSame([
            ['2024-12-31', 'place_closed'], ['2024-05-01', 'particulars_changed'], ['2024-03-20', 'registered_in_law'], ['2024-03-01', 'decided'],
            ['2024-02-01', 'place_opened'], ['2024-02-01', 'decided'], ['2020-02-01', 'registration_began'], ['2020-01-15', 'formed'],
        ], array_map(static fn (array $event): array => [$event['on'], $event['event']], $told['events']));
        $this->assertSame([['decided', (int) $undated->id]], array_map(static fn (array $event): array => [$event['event'], $event['about']['id']], $told['undated']));
        $this->assertSame(['name' => 'Currency of its books', 'name_ar' => 'عملة الدفاتر'], array_intersect_key($told['events'][1]['fields'][0], ['name' => 1, 'name_ar' => 1]));
        // The day a decision was registered points at the proof, and says which decision it proves.
        $this->assertSame([(int) $registered->id, 'proof'], [$told['events'][2]['act_id'], $told['events'][2]['about']['type']]);
        $this->assertSame([(int) $shop->id, (int) $renaming->id], [$told['events'][4]['about']['id'], $told['events'][5]['about']['id']]);

        // The title of a protected decision is protected here as it is on the decision itself.
        $masked = $this->timeline($this->entity, $this->readerOf($this->company));
        $this->assertSame([true, null], [$masked['events'][3]['masked'], $masked['events'][3]['title']]);
        $this->assertSame(array_keys($told['events'][3]), array_keys($masked['events'][3]));
        $this->actingAs($this->readerOf($this->other))->getJson($this->entityUrl($this->entity, 'timeline'))->assertNotFound();
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'timeline', '&limit=2'))
            ->assertJsonPath('meta', ['total' => 8, 'shown' => 2, 'taxes_withheld_because' => null])->assertJsonCount(2, 'data.events');
    }

    /** @param  array<string, mixed>  $body */
    private function succeed(LegalEntity $entity, array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($entity, 'successions'), $body);
    }

    private function link(LegalGovernanceAct $act, string $vehicle, int $id): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'governance-acts/'.$act->id.'/outcome'), ['vehicle' => $vehicle, 'id' => $id]);
    }

    /** @return array{events: list<array<string, mixed>>, undated: list<array<string, mixed>>} */
    private function timeline(LegalEntity $entity, User $reader): array
    {
        return $this->actingAs($reader)->getJson($this->entityUrl($entity, 'timeline'))->assertOk()->json('data');
    }

    private function decidedToExpand(string $place, string $vehicle): LegalGovernanceAct
    {
        return $this->recordedAct($this->entity, GovernanceActKind::EXPANSION_DECISION, ['target_jurisdiction' => $place, 'vehicle' => $vehicle]);
    }

    /** @param  array<string, mixed>  $more */
    private function decidedToMerge(string $structure, array $more = []): LegalGovernanceAct
    {
        return $this->recordedAct($this->entity, GovernanceActKind::REORGANISATION, ['what_changed' => 'One company follows another', 'structure' => $structure] + $more);
    }

    /** @param  array<string, mixed>  $attributes */
    private function placeIn(LegalEntity $entity, array $attributes = []): LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->withoutLegalEntityScope()->create($attributes + [
            'legal_entity_id' => $entity->id, 'kind' => 'branch', 'name' => 'Example branch', 'opened_on' => '2024-02-05', 'provenance' => 'asserted',
        ]);
    }

    private function rowsToKeep(LegalEntity $entity): void
    {
        $this->placeIn($entity, ['country_code' => 'AE']);
        $this->factOn($entity, 'licensed_activity', ['code' => 'EX-1', 'label' => 'Example trade']);
        $this->paperOf($entity, 'commercial_licence', 'Example licence');
    }

    /**
     * Every row that belongs to a company, wherever it is kept, except the links themselves.
     *
     * @return array<string, string>
     */
    private function rowsOf(LegalEntity $entity): array
    {
        $rows = ['legal_entities' => json_encode(DB::table('legal_entities')->where('id', $entity->id)->get())];
        $tables = DB::table('information_schema.columns')->where('table_schema', 'public')->where('column_name', 'legal_entity_id')
            // The audit trail says that it was done, and has to.
            ->whereNotIn('table_name', ['legal_governance_outcomes', 'legal_entity_successions', 'audit_logs'])->orderBy('table_name')->pluck('table_name');

        foreach ($tables as $table) {
            $rows[$table] = (string) json_encode(DB::table($table)->where('legal_entity_id', $entity->id)->get()->sortBy(static fn ($row): string => (string) json_encode($row))->values());
        }

        return $rows;
    }
}
