<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Who stood at a meeting and for how much of the company, exactly, and never that it was enough
 * where no approved rule says what enough is.
 *
 * The rules here are invented and approved by the ordinary road.
 */
final class MeetingTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->placeOnTheMap('AE')->id]);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function everybody_in_the_room_is_still_not_a_quorum_where_no_rule_says_how_many_it_takes(): void
    {
        $one = $this->holding('Holder One', '60');
        $two = $this->holding('Holder Two', '40');

        $meeting = $this->meeting(['attendance' => [['holding_id' => $one->id], ['holding_id' => $two->id, 'represented_by' => 'Proxy One']]]);

        $this->assertSame(['recorded', '100'], [$meeting['represented']['state'], $meeting['represented']['percentage']]);
        $this->assertSame(['unknown', null, null], [$meeting['quorum']['state'], $meeting['quorum']['needed'], $meeting['quorum']['rule_version_id']]);
        $this->assertSame(trans('legal_governance.unanswered.no_rule', [], 'en'), $meeting['quorum']['because']['text']);
        $this->assertSame(trans('legal_governance.unanswered.no_notice_rule', [], 'en'), $meeting['notice']['because']['text']);
        $this->assertSame(['Holder Two', 'Proxy One', '40'], [
            $meeting['attendance'][1]['holding']['value']['name'], $meeting['attendance'][1]['represented_by'], $meeting['attendance'][1]['percentage'],
        ]);
    }

    /** Fifty point five is fifty point five, and a hair less is less. */
    #[Test]
    public function the_share_in_the_room_is_compared_exactly_with_what_the_approved_rule_asks(): void
    {
        $rule = $this->quorumRule('50.5');
        $one = $this->holding('Holder One', '33.333333');
        $two = $this->holding('Holder Two', '17.166667');
        $three = $this->holding('Holder Three', '17.166666');
        $met = $this->meeting(['attendance' => [['holding_id' => $one->id], ['holding_id' => $two->id]]]);
        $short = $this->meeting(['attendance' => [['holding_id' => $one->id], ['holding_id' => $three->id]]]);

        $this->assertSame(['50.5', 'met', '50.5', $rule->id], [
            $met['represented']['percentage'], $met['quorum']['state'], $met['quorum']['needed'], $met['quorum']['rule_version_id'],
        ]);
        $this->assertSame(['50.499999', 'not_met'], [$short['represented']['percentage'], $short['quorum']['state']]);

        // Before the rule was law it decided nothing.
        $this->assertSame('unknown', $this->meeting(['attendance' => [['holding_id' => $one->id], ['holding_id' => $two->id]]], '2025-12-31')['quorum']['state']);
    }

    #[Test]
    public function a_rule_for_another_kind_of_meeting_says_nothing_about_this_one(): void
    {
        $holder = $this->holding('Holder One', '80');
        $attendance = ['attendance' => [['holding_id' => $holder->id]]];
        $this->quorumRule('75', ['body' => 'shareholders_extraordinary'], publish: false);
        $this->quorumRule('50', ['body' => 'shareholders_ordinary'], 'fixture.ordinary');

        $this->assertSame(['met', '50'], array_slice(array_values(array_intersect_key($this->meeting($attendance)['quorum'], ['state' => 1, 'needed' => 1])), 0, 2));
        $this->assertSame('75', $this->meeting($attendance, body: 'shareholders_extraordinary')['quorum']['needed']);
        $this->assertSame('unknown', $this->meeting($attendance, body: 'board')['quorum']['state']);
    }

    #[Test]
    public function two_rules_that_both_apply_decide_nothing_between_them(): void
    {
        $holder = $this->holding('Holder One', '80');
        $this->quorumRule('50', publish: false);
        $this->quorumRule('75', [], 'fixture.other');

        $quorum = $this->meeting(['attendance' => [['holding_id' => $holder->id]]])['quorum'];

        $this->assertSame('unknown', $quorum['state']);
        $this->assertSame(trans('legal_governance.unanswered.rules_conflict', [], 'ar'), $quorum['because']['text_ar']);
    }

    /** A minute is frozen and a register is corrected: what stood there is what the register has now. */
    #[Test]
    public function a_holding_corrected_since_counts_for_what_it_was_and_not_for_the_mistake(): void
    {
        $this->quorumRule('50');
        $wrong = $this->holding('Holder One', '55');
        $act = $this->act(['attendance' => [['holding_id' => $wrong->id]]]);
        $this->assertSame('met', $this->read($act)->json('data.meeting.quorum.state'));

        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::SHAREHOLDER, 'value' => ['name' => 'Holder One', 'percentage' => '45'], 'effective_from' => '2024-01-01',
            'supersedes' => $wrong->id, 'correction' => true, 'reason' => 'Two figures were swapped',
        ])->assertCreated();

        $meeting = $this->read($act)->json('data.meeting');
        $this->assertSame(['45', 'not_met'], [$meeting['represented']['percentage'], $meeting['quorum']['state']]);
    }

    #[Test]
    public function what_cannot_be_added_up_is_unknown_and_says_why(): void
    {
        $this->quorumRule('50');
        $why = static fn (array $meeting): string => $meeting['represented']['because']['text'];
        $said = static fn (string $key): string => trans('legal_governance.unanswered.'.$key, [], 'en');

        $this->assertSame($said('no_owners_recorded'), $why($this->meeting(['attendance' => [['name' => 'Guest One']]])));

        $one = $this->holding('Holder One', '60');
        $this->assertSame($said('nobody_recorded'), $why($this->meeting([])));

        // A guest is in the room and stands for nothing.
        $this->assertSame('60', $this->meeting(['attendance' => [['holding_id' => $one->id], ['name' => 'Guest One']]])['represented']['percentage']);

        // Sold before the day of the meeting.
        $gone = $this->holding('Holder Two', '20', ['effective_to' => '2026-01-31']);
        $this->assertSame($said('not_held_that_day'), $why($this->meeting(['attendance' => [['holding_id' => $gone->id]]])));

        $this->holding('Holder Three', '10', [], ['share_class' => 'Preference']);
        $answer = $this->meeting(['attendance' => [['holding_id' => $one->id]]]);
        $this->assertSame([$said('several_classes'), 'unknown'], [$why($answer), $answer['quorum']['state']]);
        $this->assertSame('50', $answer['quorum']['needed'], 'the rule is there, and what is missing is the share');
    }

    #[Test]
    public function notice_is_counted_in_days_against_the_same_rule(): void
    {
        $this->quorumRule('50', ['notice_days' => 21]);

        $this->assertSame([21, 'met'], $this->notice('2026-02-08'));
        $this->assertSame([20, 'not_met'], $this->notice('2026-02-09'));
        $this->assertSame([null, 'unknown'], $this->notice(null));
    }

    #[Test]
    public function a_reader_who_may_not_read_names_gets_the_date_and_none_of_the_meeting(): void
    {
        $holder = $this->holding('Holder One', '60');
        $act = $this->act(['attendance' => [['holding_id' => $holder->id, 'represented_by' => 'Proxy One']], 'agenda' => ['Accounts of the year']]);
        $this->clerk = $this->readerOf($this->company);

        $answer = $this->read($act)->assertOk();

        $this->assertSame([true, null, [], null], [
            $answer->json('data.masked'), $answer->json('data.meeting'), $answer->json('data.details'), $answer->json('data.documents'),
        ]);

        foreach (['Holder One', 'Proxy One', 'Accounts of the year', '"percentage"'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) json_encode($answer->json('data')));
        }
    }

    /** @param  array<string, mixed>  $more */
    private function quorumRule(string $share, array $more = [], string $key = 'fixture.quorum', bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->placeOnTheMap('AE'), RuleOutcome::MEETING_QUORUM, ['share' => $share, 'unit' => 'percent'] + $more,
            key: $key, topic: 'company_formation', publish: $publish,
        );
    }

    /**
     * @param  array<string, mixed>  $more
     * @param  array<string, mixed>  $value
     */
    private function holding(string $name, string $percentage, array $more = [], array $value = []): LegalEntityFact
    {
        return $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => $name, 'percentage' => $percentage] + $value, '2024-01-01', $more);
    }

    /** @param  array<string, mixed>  $said */
    private function act(array $said, string $on = '2026-03-01', string $body = 'shareholders_ordinary'): int
    {
        return (int) $this->recordedAct($this->entity, GovernanceActKind::SHAREHOLDER_MEETING, ['business' => 'Example business'] + $said, [
            'decided_by_body' => $body, 'decided_on' => $on,
        ])->id;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    private function meeting(array $said, string $on = '2026-03-01', string $body = 'shareholders_ordinary'): array
    {
        return $this->read($this->act($said, $on, $body))->assertOk()->json('data.meeting');
    }

    /** @return array{0: ?int, 1: string} */
    private function notice(?string $given): array
    {
        $meeting = $this->meeting($given === null ? [] : ['notice_on' => $given]);

        return [$meeting['notice_days'], $meeting['notice']['state']];
    }

    private function read(int $act): TestResponse
    {
        app(LegalEntityContext::class)->resolve(null);

        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'governance-acts/'.$act));
    }
}
