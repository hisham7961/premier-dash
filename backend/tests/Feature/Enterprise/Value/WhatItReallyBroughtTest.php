<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Value;

use App\Domain\Access\Permissions as P;
use App\Jobs\Enterprise\LookWhatCameOfIt;
use App\Models\EnterpriseImprovementOverlap;
use App\Models\EnterpriseLeak;
use App\Models\EnterpriseValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ImprovementsOfTheWorld;
use Tests\TestCase;

final class WhatItReallyBroughtTest extends TestCase
{
    use ImprovementsOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLedger();
        $this->at = $this->sources($this->ownBooks);
    }

    /** The same figure over as many days before and after, read by the night once its days are over, and marked when it says something else later. */
    public function test_a_figure_is_read_before_and_after_and_a_restated_one_is_told(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-12', ['fee' => '10']);
        $id = $this->begin('Fees of the gateway', worth: '5', as: ['cause' => 'fee_too_high'])['id'];
        $judged = $this->on($id, 'judged-by', ['metric' => 'payment_fees', 'higher_is_better' => false, 'from' => '2026-05-17', 'to' => '2026-05-21'])->assertOk()->json('data');
        self::assertSame(['measured', '10.000'], [$judged['stage'], $judged['measure']['before']['value']['value']]);
        $this->carriedOut($id, '5');
        $this->on($id, 'measure', ['by' => 'platform'])->assertStatus(422)->assertJsonPath('problems', ['days_are_not_over']);

        $this->travelTo('2026-05-25 09:00:00');
        $this->charged($this->at['gateway'], 'p-2', '100', '2026-05-18', ['fee' => '4']);
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        $told = $this->read($id);
        self::assertSame(['6.000', null], [$told['values'][3]['amount']['value'], $told['values'][3]['by']], 'Nobody wrote it: it was read.');
        self::assertSame('figure', $told['values'][3]['ground']['by']);
        self::assertSame('carried_out', $told['stage'], 'That it was measured does not say that anybody looked at it.');
        $this->verified($id, '6')->assertOk();

        // The provider corrects the fee of that day.
        $this->charged($this->at['gateway'], 'p-2', '100', '2026-05-18', ['fee' => '7', 'seen_at' => '2026-05-24T08:00:00Z']);
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        $told = $this->read($id);
        self::assertSame(['6.000', '3.000'], [$told['values'][3]['amount']['value'], $told['values'][3]['moved']['amount']['value']], 'What was written stays, and what it says now stands beside it.');
        self::assertSame('ground_moved', $told['steps'][0]['what']);
        self::assertStringContainsString('says something else now', json_encode($this->look('value', $this->ownBooks, ['end' => '2026-05-24'])['gaps']));
    }

    public function test_a_figure_a_person_may_not_see_judges_nothing_of_theirs(): void
    {
        $clerk = $this->colleague([P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_IMPROVE]);
        $id = $this->begin('Prices', by: $clerk)['id'];
        $judge = ['metric' => 'gross_profit', 'higher_is_better' => true, 'from' => '2026-05-17', 'to' => '2026-05-21'];
        $this->on($id, 'judged-by', $judge, $clerk)->assertStatus(422)->assertJsonPath('problems', ['figure_is_not_open_to_you']);
        $this->on($id, 'judged-by', ['metric' => 'made_up'] + $judge)->assertStatus(422)->assertJsonPath('problems', ['figure_is_not_known']);

        $this->app->forgetScopedInstances();
        $offered = array_column($this->actingAs($clerk)->getJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/improvements/choices")->assertOk()->json('data.figures'), 'key');
        self::assertNotContains('gross_profit', $offered);
    }

    /** Treasury finds it in the money and assurance finds it here. Seven are missing once, and seven come back once. */
    public function test_the_same_payout_is_won_back_once_whoever_found_it(): void
    {
        $case = $this->shortPayout();
        self::assertSame('7.000000', ltrim($case->difference, '-'));
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        self::assertSame(0, EnterpriseLeak::query()->withoutGlobalScopes()->count(), 'What a case tells of is not told a second time.');

        $made = $this->act('leaks/follow', ['kind' => 'case', 'id' => $case->id, 'area' => 'treasury'])->assertCreated()->json('data');
        $again = $this->act('leaks/follow', ['kind' => 'case', 'id' => $case->id, 'area' => 'excellence'], $this->other)->assertCreated()->json('data');
        self::assertSame([$made['id'], ['treasury', 'excellence']], [$again['id'], $again['areas']]);
        $second = $this->begin('The payout of May', as: ['kind' => 'leak', 'cause' => 'money_missing'])['id'];
        $this->on($second, 'links', ['kind' => 'case', 'id' => $case->id])->assertStatus(409)->assertJsonPath('problems', ['money_is_held_elsewhere']);

        $this->carriedOut($made['id'], '7');
        $this->shortPayout('97', '2026-05-15T10:00:00Z');
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        $told = $this->read($made['id']);
        self::assertSame(['7.000', 'cases'], [$told['values'][3]['amount']['value'], $told['values'][3]['ground']['by']]);
        $this->verified($made['id'], '7')->assertOk();
        self::assertSame('7 KWD', self::tiles($this->look('value', $this->ownBooks), 'words')['verified']);
    }

    /** Two of the same record are asked about, and only a person says how much of the one is in the other. */
    public function test_the_center_asks_about_an_overlap_and_a_person_answers(): void
    {
        $made = array_map(fn (string $about): int => $this->begin($about, worth: '100')['id'], ['Seats of the desk', 'Hours of the desk']);
        $hypothesis = $this->act('operations/hypotheses', ['process' => 'fulfilment', 'thought' => 'Fewer would do', 'test' => 'Try a month']);
        $this->parcel($this->at['gateway'], 'p1', null, '2026-05-04T08:00:00Z', null);
        $hypothesis->status() === 201 || $hypothesis = $this->act('operations/hypotheses', ['process' => 'fulfilment', 'thought' => 'Fewer would do', 'test' => 'Try a month'])->assertCreated();

        foreach ($made as $id) {
            $this->on($id, 'links', ['kind' => 'hypothesis', 'id' => $hypothesis->json('data.id')])->assertOk();
        }

        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        self::assertSame([EnterpriseImprovementOverlap::ASKED], EnterpriseImprovementOverlap::query()->withoutGlobalScopes()->pluck('state')->all());
        self::assertSame('~100 KWD', self::tiles($this->look('value', $this->ownBooks), 'words')['estimated'], 'Until somebody says how much of it is the same, the larger one counts.');
        self::assertStringContainsString('may speak of the same money', implode(' ', self::sentences($this->look('improvements', $this->ownBooks), 'waits')));

        $this->on($made[1], 'overlap', ['with' => $made[0], 'is' => 'shared', 'share' => '50', 'why' => 'The same people'])->assertOk();
        self::assertSame('~150 KWD', self::tiles($this->look('value', $this->ownBooks), 'words')['estimated']);
    }

    /** What the board decided is heard, and it is approved by whoever decided there. */
    public function test_a_yes_of_the_board_approves_it(): void
    {
        $id = $this->begin('Second warehouse', worth: '900')['id'];
        $this->on($id, 'recommend', ['options' => [['name' => 'End it', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('900')])->assertOk();
        $asked = $this->on($id, 'ask', ['where' => 'board'])->assertOk()->assertJsonPath('data.asked.where', 'board')->json('data');
        $decision = array_column($asked['links'], null, 'kind')['decision'];
        self::assertStringContainsString('Second warehouse', $decision['name']['text']);
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        self::assertSame('recommended', $this->read($id)['stage'], 'Nobody decided yet.');

        $this->decidedAtTheBoard($decision['record_id']);
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
        self::assertSame(['approved', '900.000'], [$this->read($id)['stage'], $this->read($id)['values'][1]['amount']['value']]);
        self::assertSame(1, EnterpriseValue::query()->withoutGlobalScopes()->where('kind', 'approved')->count());
    }

    /** As the board leaves it: its version approved by somebody who did not ask for it. How it comes to that is held by the tests of the board. */
    private function decidedAtTheBoard(int $decision): void
    {
        DB::table('strategy_decision_versions')->updateOrInsert(['decision_id' => $decision, 'version' => 1], ['legal_entity_id' => $this->ownBooks->id, 'state' => 'approved', 'question' => 'Shall we?', 'decided_by' => $this->other->id, 'decided_at' => now()]);
        DB::table('strategy_decisions')->where('id', $decision)->update(['state' => 'approved']);
    }
}
