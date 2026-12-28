<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Enterprise\Views\Kept\WhatMoved;
use App\Domain\Fabric\Identity\IdentityChanged;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use App\Models\FabricTie;
use App\Models\LegalEntity;
use App\Providers\Enterprise\Ties\CasesHold;
use App\Providers\Enterprise\Ties\CasesMoved;
use App\Providers\Enterprise\Ties\TiesOfAnOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** What other pieces ask of the ties: what must not be cleared away, what hangs on an order, and whether an answer is still the newest. */
final class WhatRestsOnATieTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise();
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026', 'expected_on' => '2026-05-18']);
        $this->paidOut($this->at['gateway'], 'po-2', '100', '2026-05-14', [], ['reference' => 'PAY2027', 'expected_on' => '2026-05-18']);
        $this->moved($this->at['bank'], 'm-1', '290', '2026-05-18', 'PAY2026');
        $this->moved($this->at['bank'], 'm-2', '100', '2026-05-18', 'PAY2027');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
    }

    #[Test]
    public function a_payout_with_an_open_case_and_one_a_person_tied_are_kept_and_one_that_is_done_may_go(): void
    {
        $facts = DB::table('fabric_payouts')->orderBy('key')->get()->map(static fn (object $one): array => ['id' => (int) $one->id, 'source' => (int) $one->connect_source_id, 'key' => $one->key, 'day' => $one->on_day])->all();
        $this->assertSame([$facts[0]['id']], app(CasesHold::class)->among((int) $this->ours->id, 'payouts', $facts));
        $this->assertSame([], app(CasesHold::class)->among((int) $this->theirs->id, 'payouts', $facts));
        $this->assertSame([], app(CasesHold::class)->among((int) $this->ours->id, 'products', $facts));

        FabricTie::query()->withoutLegalEntityScope()->where('from_key', 'po-2')->update(['decided_by' => $this->insider->id, 'decided_at' => now(), 'why' => 'Seen on the slip.', 'how' => 'person']);
        $this->assertSame(array_column($facts, 'id'), app(CasesHold::class)->among((int) $this->ours->id, 'payouts', $facts));
    }

    #[Test]
    public function an_answer_that_rests_on_the_cases_is_old_once_one_of_them_moves_and_that_of_another_company_is_not(): void
    {
        $mark = static fn (LegalEntity $of): string => WhatMoved::said(app(CasesMoved::class)->mark([(int) $of->id], []));
        [$before, $other] = [$mark($this->ours), $mark($this->theirs)];
        $this->assertSame($before, $mark($this->ours));
        $this->moved($this->at['bank'], 'm-1', '289', '2026-05-18', 'PAY2026', ['seen_at' => '2026-05-20T08:00:00Z']);
        $this->travel(5)->minutes();
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame('289.000000', FabricCase::query()->withoutLegalEntityScope()->where('about_key', 'po-1')->value('observed'));
        $this->assertNotSame($before, $mark($this->ours));
        $this->assertSame($other, $mark($this->theirs));
    }

    #[Test]
    public function who_says_that_two_orders_are_one_is_told_what_hangs_on_them_and_their_days_are_looked_at_again(): void
    {
        $this->ordered($this->at['store'], '1001', '30', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '20', '2026-05-10', ['order_number' => '1001']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->look($this->ours, 'order');
        $thing = (int) $this->thingOf($this->ours, 'order', $this->at['store'], '1001');
        $link = (int) DB::table('fabric_entity_links')->where(['fabric_entity_id' => $thing, 'state' => 'linked'])->whereNull('valid_to')->value('id');

        $hangs = app(TiesOfAnOrder::class)->among((int) $this->ours->id, 'order', [$thing], []);
        $this->assertSame([['what' => 'page', 'key' => 'ties', 'count' => 1], ['what' => 'case', 'key' => 'cases', 'count' => 1]], $hangs);
        $this->assertSame($hangs, app(TiesOfAnOrder::class)->among((int) $this->ours->id, 'order', [], [$link]));
        $this->assertSame([], app(TiesOfAnOrder::class)->among((int) $this->ours->id, 'product', [$thing], []));
        $this->assertSame([], app(TiesOfAnOrder::class)->among((int) $this->theirs->id, 'order', [$thing], []));

        Queue::fake();
        IdentityChanged::dispatch((int) $this->ours->id, 'order', [$thing]);
        IdentityChanged::dispatch((int) $this->ours->id, 'product', [$thing]);
        Queue::assertPushed(TieWhatFollows::class, 1);
        Queue::assertPushed(TieWhatFollows::class, static fn (TieWhatFollows $job): bool => $job->things === [$thing]);
    }
}
