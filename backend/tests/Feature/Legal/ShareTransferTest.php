<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Jobs\ReevaluateAfterChange;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Part of a company passes from one holder to another in the register, on one day, exactly, and
 * nobody is told that this is what passed it in law.
 */
final class ShareTransferTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_part_passes_on_one_day_and_the_class_still_comes_to_what_it_came_to(): void
    {
        $giver = $this->holding('Holder One', '60.1');
        $taker = $this->holding('Holder Two', '39.9');

        $answer = $this->move(['from' => $giver->id, 'percentage' => '15.35', 'to' => ['holding_id' => $taker->id]])
            ->assertCreated()->json('data');

        $this->assertSame(['60.1', '44.75', '55.25'], array_map(
            static fn (string $which): string => $answer[$which]['value']['percentage'], ['gave', 'kept', 'received'],
        ));

        // The day before still reads as it did, and the day itself reads as it is now.
        $this->assertSame(['Holder One' => '60.1', 'Holder Two' => '39.9'], $this->register('2024-05-31'));
        $this->assertSame(['Holder One' => '44.75', 'Holder Two' => '55.25'], $this->register('2024-06-01'));

        // Both earlier rows are there, closed on one day, each naming what followed it.
        $this->assertSame(['2024-05-31', $answer['kept']['id']], [$giver->refresh()->effective_to->toDateString(), $giver->superseded_by_id]);
        $this->assertSame(['2024-05-31', $answer['received']['id']], [$taker->refresh()->effective_to->toDateString(), $taker->superseded_by_id]);
        $this->assertNull($giver->withdrawn_at);
    }

    #[Test]
    public function the_answer_says_whether_anything_has_passed_in_law(): void
    {
        $giver = $this->holding('Holder One', '100');
        $act = $this->decision();

        $answer = $this->move(['from' => $giver->id, 'percentage' => '10', 'to' => ['name' => 'Holder Three']], $act->id)->assertCreated()->json('data');
        $this->assertSame($act->id, $answer['decision']['id']);
        $this->assertSame(trans('legal_governance.transfer.internal', [], 'en'), $answer['effect']['text']);
        $this->assertStringContainsString('لا تنتقل الملكية قانونا', $answer['effect']['text_ar']);

        $this->proofOf($act, '2024-06-20');
        $left = (int) $answer['kept']['id'];
        $answer = $this->move(['from' => $left, 'percentage' => '10', 'to' => ['name' => 'Holder Three'], 'effective_on' => '2024-07-01'], $act->id)
            ->assertCreated()->json('data');
        $this->assertSame(trans('legal_governance.transfer.registered', [], 'en'), $answer['effect']['text']);
        // The same person bought twice and holds once.
        $this->assertSame(['Holder One' => '80', 'Holder Three' => '20'], $this->register('2024-07-01'));
    }

    #[Test]
    public function everything_somebody_held_passes_and_they_leave_the_register(): void
    {
        $giver = $this->holding('Holder One', '33.333333');
        $this->holding('Holder Two', '66.666667');

        $answer = $this->move([
            'from' => $giver->id, 'percentage' => '33.333333',
            'to' => ['name' => 'Holder Three', 'country' => 'AE', 'is_entity' => true, 'identifier' => 'EX-3'],
        ])->assertCreated()->json('data');

        $this->assertNull($answer['kept']);
        $this->assertSame(['name' => 'Holder Three', 'percentage' => '33.333333', 'country' => 'AE', 'is_entity' => true, 'identifier' => 'EX-3'], [
            'name' => $answer['received']['value']['name'], 'percentage' => $answer['received']['value']['percentage'],
            'country' => $answer['received']['value']['country'], 'is_entity' => $answer['received']['value']['is_entity'],
            'identifier' => $answer['received']['value']['identifier'],
        ]);
        $this->assertSame(['Holder Three' => '33.333333', 'Holder Two' => '66.666667'], $this->register('2024-06-01'));
        $this->assertSame($answer['received']['id'], $giver->refresh()->superseded_by_id);

        $complete = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'ownership', 'as_of=2024-06-01'))->json('data');
        $this->assertSame(['complete', '100'], [$complete['state'], $complete['classes'][0]['total']]);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function refusals(): iterable
    {
        $to = ['name' => 'Holder Three'];

        yield 'more than they hold' => [['percentage' => '60.000001', 'to' => $to], ['more_than_they_hold:percentage']];
        yield 'nothing at all' => [['percentage' => '0', 'to' => $to], ['out_of_range:percentage']];
        yield 'less than nothing' => [['percentage' => '-5', 'to' => $to], ['out_of_range:percentage']];
        yield 'no amount' => [['percentage' => null, 'to' => $to], ['missing:percentage']];
        yield 'nobody to receive it' => [['percentage' => '5', 'to' => []], ['missing:to']];
        yield 'back to themselves' => [['percentage' => '5', 'to' => ['name' => 'holder one ']], ['the_same_holder:to']];
        yield 'a second word on the amount' => [['percentage' => '5', 'to' => $to + ['percentage' => '50']], ['unexpected:to.percentage']];
        yield 'on the day it began' => [
            ['percentage' => '5', 'to' => $to, 'effective_on' => '2024-01-01'], ['dated_on_or_before_what_it_replaces:effective_on'],
        ];
        yield 'with no paper' => [['percentage' => '5', 'to' => $to, 'evidence_document_id' => null], ['missing:evidence_document_id']];
        yield 'with no decision' => [['percentage' => '5', 'to' => $to, 'caused_by_act_id' => null], ['missing:caused_by_act_id']];
        yield 'by a holding of nobody here' => [['percentage' => '5', 'to' => ['holding_id' => 999_999]], ['unknown:to.holding_id']];
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('refusals')]
    public function what_cannot_have_happened_is_refused_by_name_and_moves_nothing(array $asked, array $problems): void
    {
        $giver = $this->holding('Holder One', '60');
        $before = LegalEntityFact::query()->withoutLegalEntityScope()->orderBy('id')->get()->toArray();

        $refusal = $this->move($asked + ['from' => $giver->id])->assertUnprocessable();

        $this->assertSame($problems, $refusal->json('problems'));
        $this->assertSame($problems, array_column($refusal->json('details'), 'code'), 'a reason with no sentence');
        $this->assertSame($before, LegalEntityFact::query()->withoutLegalEntityScope()->orderBy('id')->get()->toArray());
    }

    #[Test]
    public function a_holding_or_a_decision_of_another_company_is_not_there(): void
    {
        $elsewhere = $this->entityOf($this->other, ['name' => 'Somebody Else']);
        $theirs = $this->factOn($elsewhere, LegalFactKey::SHAREHOLDER, ['name' => 'Holder One', 'percentage' => '60']);
        $mine = $this->holding('Holder One', '60');
        $preference = $this->holding('Holder Two', '10', ['share_class' => 'Preference']);
        $to = ['name' => 'Holder Three'];

        $this->assertSame(['unknown:from'], $this->move(['from' => $theirs->id, 'percentage' => '5', 'to' => $to])->json('problems'));
        $this->assertSame(['unknown:to.holding_id'], $this->move(['from' => $mine->id, 'percentage' => '5', 'to' => ['holding_id' => $theirs->id]])->json('problems'));
        $this->assertSame(['another_class:to'], $this->move(['from' => $mine->id, 'percentage' => '5', 'to' => ['holding_id' => $preference->id]])->json('problems'));
        $this->assertSame(['unknown:evidence_document_id'], $this->move([
            'from' => $mine->id, 'percentage' => '5', 'to' => $to, 'evidence_document_id' => $this->paperOf($elsewhere)->id,
        ])->json('problems'));

        $theirDecision = $this->recordedAct($elsewhere, GovernanceActKind::SHARE_TRANSFER, ['shares_transferred' => 5]);
        $notAbout = $this->recordedAct($this->entity, GovernanceActKind::RESOLUTION_OTHER, ['business' => 'Example business']);
        $this->assertSame(['unknown:caused_by_act_id'], $this->move(['from' => $mine->id, 'percentage' => '5', 'to' => $to], $theirDecision->id)->json('problems'));
        $this->assertSame(['that_decision_cannot_cause_this:caused_by_act_id'], $this->move(['from' => $mine->id, 'percentage' => '5', 'to' => $to], $notAbout->id)->json('problems'));

        $this->assertSame(['Holder One' => '60', 'Holder Two' => '10'], $this->register('2024-06-01'));
        $this->assertSame('60', $theirs->refresh()->value['percentage']);
    }

    /** One who may not read who the owners are could learn it from what is refused. */
    #[Test]
    public function only_somebody_who_may_read_the_owners_may_move_a_holding(): void
    {
        $giver = $this->holding('Holder One', '60');
        $asked = ['from' => $giver->id, 'percentage' => '61', 'to' => ['name' => 'Holder Three']];

        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], $this->company);
        $refused = $this->move($asked)->assertForbidden();
        $this->assertStringNotContainsString('more_than_they_hold', (string) $refused->getContent());

        $this->clerk = $this->clerkOf($this->other);
        $this->move($asked)->assertNotFound();
        $this->assertSame(['Holder One' => '60'], $this->register('2024-06-01'));
    }

    #[Test]
    public function it_is_one_event_for_the_record_and_nothing_for_the_erp(): void
    {
        Queue::fake();
        $giver = $this->holding('Holder One', '60');
        $taker = $this->holding('Holder Two', '40');
        $mirrored = DB::table('information_schema.columns')->where('table_schema', 'public')->where('column_name', 'odoo_id')->pluck('table_name')->all();
        $this->assertNotEmpty($mirrored);

        $written = [];
        DB::listen(static function (QueryExecuted $query) use (&$written): void {
            if (preg_match('/^\s*(?:insert into|update|delete from)\s+"?([a-z_]+)/i', $query->sql, $table) === 1) {
                $written[] = $table[1];
            }
        });

        $this->move(['from' => $giver->id, 'percentage' => '15', 'to' => ['holding_id' => $taker->id]])->assertCreated();

        $this->assertContains('legal_entity_facts', $written);
        $this->assertSame([], array_values(array_intersect($written, $mirrored)));
        Queue::assertPushed(ReevaluateAfterChange::class, 1);

        // Who did it and by which decision, and neither the names nor how much.
        $line = AuditLog::query()->where('action', 'legal.ownership.transferred')->sole();
        $this->assertSame($this->clerk->id, $line->user_id);
        $kept = (string) json_encode([$line->changes, $line->context]);
        $this->assertStringNotContainsString('Holder', $kept);
        $this->assertStringNotContainsString('15', $kept);

        $changes = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'changes'))->json('data');
        $this->assertCount(1, $changes);
        $this->assertSame(['ownership', 'replaced'], [$changes[0]['subject'], $changes[0]['action']]);
    }

    /** One row can have followed two. Taking it back brings both back, or neither. */
    #[Test]
    public function taking_a_transfer_back_brings_back_every_holding_it_closed(): void
    {
        $giver = $this->holding('Holder One', '60');
        $taker = $this->holding('Holder Two', '40');
        $received = (int) $this->move(['from' => $giver->id, 'percentage' => '60', 'to' => ['holding_id' => $taker->id]])->assertCreated()->json('data.received.id');
        $this->assertSame(['Holder Two' => '100'], $this->register('2024-06-01'));

        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts/'.$received.'/withdraw'), ['reason' => 'It was never signed'])->assertOk();

        $this->assertSame(['Holder One' => '60', 'Holder Two' => '40'], $this->register('2024-06-01'));
        $this->assertSame([null, null], [$giver->refresh()->superseded_by_id, $taker->refresh()->effective_to]);

        // Where somebody else has filled the place since, the earlier holding no longer fits.
        $part = $this->move(['from' => $giver->id, 'percentage' => '20', 'to' => ['holding_id' => $taker->id]])->assertCreated()->json('data');
        $withdraw = fn (int $row): TestResponse => $this->actingAs($this->clerk)
            ->postJson($this->entityUrl($this->entity, 'facts/'.$row.'/withdraw'), ['reason' => 'It was never signed']);
        $withdraw((int) $part['received']['id'])->assertOk();
        $this->holding('Holder Three', '20', [], '2024-08-01');

        $this->assertSame(['over_one_hundred:fact'], $withdraw((int) $part['kept']['id'])->assertUnprocessable()->json('problems'));
        $this->assertSame((int) $part['kept']['id'], $giver->refresh()->superseded_by_id);
        $this->assertSame(['Holder One' => '40', 'Holder Three' => '20', 'Holder Two' => '40'], $this->register('2024-08-01'));
    }

    /** @param  array<string, mixed>  $more */
    private function holding(string $name, string $percentage, array $more = [], string $from = '2024-01-01'): LegalEntityFact
    {
        return $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => $name, 'percentage' => $percentage] + $more, $from);
    }

    private function decision()
    {
        return $this->recordedAct($this->entity, GovernanceActKind::SHARE_TRANSFER, ['shares_transferred' => 15]);
    }

    /** @param  array<string, mixed>  $asked */
    private function move(array $asked, ?int $by = null): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'ownership/transfers'), $asked + [
            'effective_on' => '2024-06-01',
            'caused_by_act_id' => $by ?? $this->decision()->id,
            'evidence_document_id' => $this->paperOf($this->entity)->id,
        ]);
    }

    /** @return array<string, string> who held how much that day, by name */
    private function register(string $on): array
    {
        $this->actingIn($this->clerkOf($this->company));
        $held = [];

        foreach (OwnershipRegister::on((int) $this->entity->id, $on)['classes'] as $class) {
            foreach ($class['holders'] as $row) {
                $held[$row->value['name']] = $row->value['percentage'];
            }
        }

        ksort($held);

        return $held;
    }
}
