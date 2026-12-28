<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Access\Permissions as P;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\LooksForAFigure;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** Every address of `ties`: what is read, by whom, and what is answered when it may not be done. */
final class TheCasesAreReadTest extends TestCase
{
    use EnterpriseWorld;
    use LooksForAFigure;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SignsInAfresh;

    private const SEES = [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE, P::FINANCE_VIEW, P::SALES_VIEW];

    /** @var array<string, ConnectSource> */
    private array $at;

    private User $second;

    private string $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise(self::SEES);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->second = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_ADMINISTER, ...self::SEES], [$this->books['ours']->id]);
        $this->company = '/api/v1/enterprise/companies/'.$this->ours->id;
        $this->actingAs($this->insider);
    }

    #[Test]
    public function cases_come_with_the_largest_difference_first_and_their_currencies_are_never_added(): void
    {
        $this->threeCases();
        $told = $this->getJson($this->company.'/cases')->assertOk()->json();
        $this->assertSame(['po-2', 'po-1', 'po-3'], array_column(array_column($told['data'], 'about'), 'key'));
        $this->assertSame([['KWD', 2], ['SAR', 1]], array_map(static fn (array $one): array => [$one['amount']['currency'], $one['count']], $told['meta']['open']));
        $this->assertSame(['value' => '500.00', 'currency' => 'SAR'], array_intersect_key($told['data'][0]['difference'], ['value' => 1, 'currency' => 1]));
        $this->assertSame([11, false], [$told['data'][1]['days'], $told['data'][1]['waits_for_a_second']]);

        foreach (['?kind=fee' => 0, '?currency=KWD' => 2, '?currency=KWD&least=100' => 1, '?state=settled' => 0, '?sort=age&size=1' => 1, '?source='.$this->at['gateway']->id => 3] as $asked => $many) {
            $this->assertCount($many, $this->getJson($this->company.'/cases'.$asked)->assertOk()->json('data'), $asked);
        }

        $this->getJson($this->company.'/cases?kind=other')->assertUnprocessable();
        // Of another company nothing is there, not even that it is.
        $this->getJson('/api/v1/enterprise/companies/'.$this->theirs->id.'/cases')->assertNotFound();
        $case = (int) FabricCase::query()->withoutLegalEntityScope()->firstOrFail()->id;
        $this->actingAs($this->stranger)->getJson('/api/v1/enterprise/companies/'.$this->theirs->id.'/cases/'.$case)->assertNotFound();
    }

    /** What came in short of what was sent is said in pieces: they are no money, and their half stays a half. */
    #[Test]
    public function goods_that_did_not_all_arrive_are_said_in_pieces(): void
    {
        $this->takeIn($this->at['table'], 'supplies', [['key' => 's-1', 'state' => 'received', 'ordered_on' => '2026-04-01', 'received_on' => '2026-05-10', 'seen_at' => '2026-05-10T10:00:00Z',
            'children' => ['supply_lines' => [['key' => '1', 'sku' => self::SAME_ARTICLE, 'quantity' => '12', 'received' => '9.5']]]]]);
        $this->takeIn($this->at['table'], 'freights', [['key' => 'f-1', 'mode' => 'sea', 'state' => 'received', 'booked_on' => '2026-04-05', 'received_on' => '2026-05-10', 'seen_at' => '2026-05-10T10:00:00Z',
            'children' => ['freight_lines' => [['key' => '1', 'supply_key' => 's-1', 'sku' => self::SAME_ARTICLE, 'quantity' => '12']]]]]);
        $this->reconciled($this->ours, '2026-04-01', '2026-05-24');

        $case = $this->caseOf($this->ours, 'stock', 's-1');
        $this->assertNotNull($case);
        $told = $this->actingAs($this->owner)->getJson("{$this->company}/cases/{$case->id}")->assertOk()->json('data');
        $this->assertEquals([12, 9.5], [$told['expected']['value'], $told['observed']['value']]);
        $this->assertArrayNotHasKey('currency', $told['expected']);
    }

    #[Test]
    public function one_case_says_both_sides_what_would_close_it_and_a_person_ties_what_fits(): void
    {
        $this->threeCases();
        $this->moved($this->at['bank'], 'm-1', '290', '2026-05-17', 'NOTHING SAID');
        $case = $this->caseOf($this->ours, 'payout_bank', 'po-1');
        $told = $this->getJson("{$this->company}/cases/{$case->id}")->assertOk()->json('data');
        $this->assertSame(['po-1', 'm-1', 'to', true], [$told['side']['key'], $told['choices'][0]['key'], $told['choices'][0]['end'], $told['may']['decide']]);
        $this->assertSame('A booked bank movement over this amount that carries the reference of the payout.', $told['closes']['text']);
        $this->assertStringNotContainsString('NOTHING SAID', (string) json_encode($told));

        $tie = ['why' => 'The payer wrote so.', 'from' => ['kind' => 'payout', 'origin' => $told['side']['origin'], 'key' => 'po-1'], 'to' => ['kind' => 'movement', 'origin' => $told['choices'][0]['origin'], 'key' => 'm-1']];
        $made = $this->postJson($this->company.'/money/ties', $tie)->assertCreated()->json('data');
        $this->assertSame('proposed', $made['state']['key']);
        $request = $this->getJson("{$this->company}/cases/{$case->id}")->json('data.request');
        $this->assertSame([false, true, null], [$request['may_answer'], $request['is_mine'], $request['digest']]);

        $this->actingAs($this->second);
        $request = $this->getJson("{$this->company}/cases/{$case->id}")->json('data.request');
        $this->callAs($this->second, 'POST', "{$this->company}/cases/requests/{$request['id']}/approve", ['seen_digest' => str_repeat('0', 64)])->assertUnprocessable();
        $this->callAs($this->second, 'POST', "{$this->company}/cases/requests/{$request['id']}/approve", ['seen_digest' => $request['digest']])->assertOk();
        $told = $this->getJson("{$this->company}/cases/{$case->id}")->json('data');
        $this->assertSame(['tied', '4.000', 'open'], [$told['ties'][0]['state']['key'], $told['difference']['value'], $told['state']['key']]);

        $this->postJson("{$this->company}/money/ties/{$made['id']}/confirm", ['why' => 'Again.'])->assertConflict()->assertJsonPath('problems.0', 'decided_since');
        $this->postJson($this->company.'/money/ties', ['to' => ['kind' => 'order', 'origin' => 'source:1', 'key' => '1']] + $tie)->assertUnprocessable();
        $this->postJson("{$this->company}/money/ties/{$made['id']}/undo", ['why' => 'It was not.'])->assertOk();
        $this->assertSame(1, Approval::query()->withoutGlobalScopes()->where('status', 'pending')->count());
    }

    /** Two stores have an order 1001 and the payment names its number alone. No case says so: nothing is late yet. */
    #[Test]
    public function a_question_about_a_payment_stands_on_the_way_of_its_order_until_a_person_answers_it(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-20');
        $this->ordered($this->at['storeTwo'], '1001', '80', '2026-05-20');
        $this->charged($this->at['gateway'], 'p-9', '300', '2026-05-20', ['order_number' => '1001']);
        $this->reconciled($this->ours, '2026-05-20', '2026-05-24');
        $way = fn (): array => $this->getJson("{$this->company}/money/way/order/source:{$this->at['store']->id}/1001")->assertOk()->json('data');
        $paid = static fn (array $told): string => array_column($told['sale']['words'], null, 'key')['paid']['state']['key'];

        $told = $way();
        $this->assertSame([['proposed', '1001', 'p-9']], array_map(static fn (array $one): array => [$one['state']['key'], $one['from']['key'], $one['to']['key']], $told['ties']));
        $this->assertSame([['order'], 'none', true], [array_column(array_column($told['levels'], null, 'key'), 'key'), $paid($told), $told['may']['decide']], 'what is only asked is no part of the way');
        $this->assertSame(0, $this->getJson($this->company.'/cases')->json('meta.total'));

        $this->postJson("{$this->company}/money/ties/{$told['ties'][0]['id']}/confirm", ['why' => 'The amount is that of this order.'])->assertOk();
        $this->assertSame(['proposed', 'none'], [$way()['ties'][0]['state']['key'], $paid($way())], 'over 300 two people decide');
        $this->postJson("{$this->company}/money/ties/{$told['ties'][0]['id']}/confirm", ['why' => 'Again.'])->assertConflict()->assertJsonPath('problems.0', 'waits_for_a_second_person');
        $asked = Approval::query()->withoutGlobalScopes()->where('status', 'pending')->sole();
        $this->callAs($this->second, 'POST', "{$this->company}/cases/requests/{$asked->id}/approve", ['seen_digest' => $asked->payload_digest])->assertOk();
        $told = $way();
        $this->assertSame([['order', 'charge'], 'told', ['tied']], [array_column($told['levels'], 'key'), $paid($told), array_column(array_column($told['ties'], 'state'), 'key')]);
    }

    #[Test]
    public function a_difference_is_accepted_as_it_was_read_and_a_tolerance_by_two(): void
    {
        $this->threeCases();
        $this->postJson($this->company.'/cases/tolerances', ['kind' => 'by_hand', 'amount' => '20', 'currency' => 'KWD', 'percent' => null, 'why' => 'Small ones.'])->assertCreated()->assertJsonPath('data.version', 1);
        $this->postJson($this->company.'/cases/tolerances', ['kind' => 'by_hand', 'amount' => '30', 'currency' => 'KWD', 'why' => 'Others.'])->assertConflict();
        $this->actingAs($this->second);
        $rules = $this->getJson($this->company.'/cases/tolerances')->assertOk()->json('data');
        $this->callAs($this->second, 'POST', "{$this->company}/cases/requests/{$rules['requests'][0]['id']}/approve", ['seen_digest' => $rules['requests'][0]['digest']])->assertOk();
        $this->assertSame('20.000', $this->getJson($this->company.'/cases/tolerances')->json('data.rules.0.now.amount.value'));

        $this->actingAs($this->insider);
        $case = $this->caseOf($this->ours, 'payout_bank', 'po-3');
        $this->postJson("{$this->company}/cases/{$case->id}/accept", ['why' => 'Not worth it.', 'lock_version' => $case->lock_version + 1])->assertConflict();
        $this->postJson("{$this->company}/cases/{$case->id}/accept", ['lock_version' => $case->lock_version])->assertUnprocessable();
        $this->postJson("{$this->company}/cases/{$case->id}/accept", ['why' => 'Not worth it.', 'lock_version' => $case->lock_version])->assertOk()->assertJsonPath('data.state.key', 'accepted')->assertJsonPath('data.accepted.why', 'Not worth it.');
        // A worker does it, by the door of nobody.
        Queue::fake();
        $this->postJson("{$this->company}/cases/look")->assertStatus(202);
        Queue::assertPushed(TieWhatFollows::class, fn (TieWhatFollows $job): bool => $job->company === (int) $this->ours->id);
    }

    #[Test]
    public function from_an_order_to_the_bank_and_back_and_what_may_not_be_seen_says_so(): void
    {
        foreach (['1001' => '300', '1002' => '100'] as $number => $amount) {
            $this->ordered($this->at['store'], (string) $number, $amount, '2026-05-10');
            $this->charged($this->at['gateway'], 'p-'.$number, $amount, '2026-05-10', ['order_number' => (string) $number, 'fee' => '6']);
        }

        $this->paidOut($this->at['gateway'], 'po-1', '388', '2026-05-14', [['charge', 'p-1001', '300', '6'], ['charge', 'p-1002', '100', '6']], ['reference' => 'PAY2026']);
        $this->moved($this->at['bank'], 'm-1', '388', '2026-05-16', 'PAY2026');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');

        $found = $this->getJson($this->company.'/money/find?number=%231001')->assertOk()->json('data');
        $this->assertSame([['order', '1001']], array_map(static fn (array $one): array => [$one['kind']['key'], $one['key']], $found));
        $told = $this->getJson("{$this->company}/money/way/order/{$found[0]['origin']}/1001")->assertOk()->json('data');
        // Its payout brings no other order with it.
        $this->assertSame([['order', 1], ['charge', 1], ['payout', 1], ['movement', 1]], array_map(static fn (array $one): array => [$one['key'], $one['count']], $told['levels']));
        $this->assertSame(['ordered' => '300.000', 'paid' => '300.000', 'paid_out' => '294.000'], array_map(static fn (array $one): string => $one['amounts'][0]['value'], array_filter(array_column($told['sale']['words'], null, 'key'), static fn (array $one): bool => $one['amounts'] !== [])));

        $back = $this->getJson("{$this->company}/money/way/movement/source:{$this->at['bank']->id}/m-1")->assertOk()->json('data');
        $this->assertSame([['order', 2], ['charge', 2], ['payout', 1], ['movement', 1], null], [...array_map(static fn (array $one): array => [$one['key'], $one['count']], $back['levels']), $back['sale']]);
        $this->getJson("{$this->company}/money/way/order/{$found[0]['origin']}/none")->assertNotFound();

        $agreed = $this->getJson($this->company.'/money/agreed')->assertOk()->json('data');
        $this->assertSame(['orders' => [2, 2], 'charges' => [2, 2], 'payouts' => [1, 1]], array_map(static fn (array $one): array => [$one['count'], $one['tied']], array_intersect_key(array_column($agreed, null, null) === [] ? [] : array_combine(array_map(static fn (array $one): string => $one['dataset']['key'], $agreed), $agreed), ['orders' => 1, 'charges' => 1, 'payouts' => 1])));

        // Who reads what shops sold and nothing of the money sees that there is more.
        $clerk = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_VIEW_COMMERCE], [$this->books['ours']->id]);
        $this->actingAs($clerk);
        $told = $this->getJson("{$this->company}/money/way/order/{$found[0]['origin']}/1001")->assertOk()->json('data');
        $this->assertSame([true, null], [$told['levels'][1]['sides'][0]['hidden'], $told['levels'][1]['sides'][0]['amount']]);
        self::assertFigureNowhere('294', $told);
        $this->getJson("{$this->company}/money/way/movement/source:{$this->at['bank']->id}/m-1")->assertForbidden();
        $this->getJson($this->company.'/cases')->assertForbidden();
        $this->getJson($this->company.'/money/agreed')->assertForbidden();
        $this->getJson($this->company.'/cases/tolerances')->assertForbidden();
        $this->postJson($this->company.'/cases/look')->assertForbidden();
    }

    private function threeCases(): void
    {
        foreach (['po-1' => ['294', 'KWD'], 'po-2' => ['500', 'SAR'], 'po-3' => ['12', 'KWD']] as $key => [$amount, $currency]) {
            $this->paidOut($this->at['gateway'], $key, $amount, '2026-05-14', [], ['expected_on' => '2026-05-18', 'currency' => $currency]);
        }

        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(3, DB::table('fabric_cases')->count());
    }
}
