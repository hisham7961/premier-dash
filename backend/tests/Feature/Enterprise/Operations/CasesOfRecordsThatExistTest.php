<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Operations;

use App\Domain\Enterprise\Operations\LookedAt;
use App\Domain\Enterprise\Operations\Processes;
use App\Models\ConnectSource;
use App\Models\Jurisdiction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorkThatRuns;
use Tests\TestCase;

/**
 * The cases of a process are made of records that are there: an order with its payment and its parcel, a parcel with its
 * tries, a shipment from abroad, a change of code, a month of the books, a request. A step nobody recorded is not one.
 */
final class CasesOfRecordsThatExistTest extends TestCase
{
    use RefreshDatabase;
    use WorkThatRuns;

    private ConnectSource $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-16 09:00:00');
        $this->openTheEnterprise(self::SEES_WORK);
        $this->shop = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks);
    }

    public function test_an_order_is_followed_to_its_money_and_its_door(): void
    {
        ['gateway' => $pay, 'carrier' => $van] = $this->sources($this->ownBooks);
        $this->ordered($this->shop, '1001', '40', '2026-05-04');
        $this->ordered($this->shop, '1002', '25', '2026-05-05');
        $this->ordered($this->shop, '1003', '60', '2026-05-06', ['state' => 'cancelled', 'cancelled_at' => '2026-05-07T08:00:00Z']);
        $this->charged($pay, 'c1', '40', '2026-05-04', ['order_key' => '1001', 'order_number' => '1001']);
        $this->parcel($van, 'p1', '1001', '2026-05-05T08:00:00Z', '2026-05-07T10:00:00Z', [], ['picked_at' => '2026-05-05T12:00:00Z']);
        $this->tied($this->ownBooks, '2026-05-01', '2026-05-15');

        $look = $this->lookedAt($this->ownBooks, 'order_to_cash');

        self::assertSame(LookedAt::READY, $look->state);
        self::assertSame(['ordered' => 1, 'ordered cancelled' => 1, 'ordered paid shipped delivered' => 1], self::ways($look));
        self::assertSame([3, 2, 1, 1], [$look->mined->cases(), $look->mined->cases('ended'), $look->mined->cases('open'), $look->mined->cases('exited')], 'One was cancelled: it came to an end as well, and is told apart.');
    }

    public function test_a_parcel_that_was_tried_twice_was_done_again(): void
    {
        $this->parcel($this->shop, 'p1', null, '2026-05-04T08:00:00Z', '2026-05-05T10:00:00Z');
        $this->parcel($this->shop, 'p2', null, '2026-05-04T08:00:00Z', '2026-05-08T10:00:00Z', [['key' => 'p2-1', 'at' => '2026-05-06T10:00:00Z', 'state' => 'failed']]);

        $look = $this->lookedAt($this->ownBooks, 'fulfilment');

        self::assertSame(['made delivered' => 1, 'made failed_try delivered' => 1], self::ways($look));
        self::assertSame('50.0', (string) $look->mined->doneAgain()->decimal());
        self::assertContains('picked_up', $look->mined->told['unseen'], 'Nobody tells when a parcel is picked up, so no parcel is told to have missed that.');
    }

    public function test_goods_from_abroad_orders_to_suppliers_and_changes_of_code_each_are_a_process(): void
    {
        $this->takeIn($this->shop, 'freights', [['key' => 'f1', 'mode' => 'sea', 'state' => 'received', 'booked_on' => '2026-04-20', 'left_on' => '2026-04-24', 'arrived_on' => '2026-05-06', 'cleared_on' => '2026-05-10', 'received_on' => '2026-05-11']]);
        $this->takeIn($this->shop, 'supplies', [['key' => 's1', 'state' => 'received', 'ordered_on' => '2026-05-01', 'received_on' => '2026-05-09'], ['key' => 's2', 'state' => 'ordered', 'ordered_on' => '2026-05-03'], ['key' => 's3', 'state' => 'asked', 'ordered_on' => '2026-05-03']]);
        $this->takeIn($this->shop, 'work_items', [
            ['key' => 'w1', 'project_key' => 'app', 'kind' => 'change', 'state' => 'merged', 'made_at' => '2026-05-04T08:00:00Z', 'merged_at' => '2026-05-05T08:00:00Z', 'closed_at' => '2026-05-05T08:00:00Z'],
            ['key' => 'w2', 'project_key' => 'app', 'kind' => 'change', 'state' => 'closed', 'made_at' => '2026-05-04T08:00:00Z', 'closed_at' => '2026-05-06T08:00:00Z'],
            ['key' => 'w3', 'project_key' => 'app', 'kind' => 'run', 'state' => 'passed', 'made_at' => '2026-05-04T08:00:00Z'],
        ]);

        self::assertSame(['booked left arrived cleared received' => 1], self::ways($this->lookedAt($this->ownBooks, 'import_to_stock')));
        self::assertSame(['ordered' => 1, 'ordered received' => 1], self::ways($this->lookedAt($this->ownBooks, 'supplier_orders')), 'What was only asked for is no order.');
        self::assertSame(['opened dropped' => 1, 'opened merged' => 1], self::ways($this->lookedAt($this->ownBooks, 'software_delivery')));
        self::assertSame(['supplier_orders', 'import_to_stock', 'software_delivery'], array_keys(app(Processes::class)->of($this->ownBooks)), 'A company has the processes its records show and no others.');
    }

    public function test_a_company_whose_approvals_are_its_only_process(): void
    {
        foreach ([['approved', '2026-05-05 08:00'], ['approved', '2026-05-07 08:00'], ['pending', null]] as [$state, $decided]) {
            DB::table('approvals')->insert(['operation' => 'enterprise.asking.budget', 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ownBooks->id, 'payload' => '{}', 'payload_digest' => str_repeat('a', 64), 'status' => $state, 'requested_by' => $this->owner->id, 'requested_at' => '2026-05-04 08:00', 'decided_by' => $decided === null ? null : $this->insider->id, 'decided_at' => $decided, 'created_at' => now(), 'updated_at' => now()]);
        }

        $look = $this->lookedAt($this->ownBooks, 'approval');

        self::assertSame(['approval'], array_keys(app(Processes::class)->of($this->ownBooks)));
        self::assertSame(['asked' => 1, 'asked approved' => 2], self::ways($look));
        self::assertSame(2 * 86_400, $look->mined->told['time']['median']);
    }

    public function test_a_month_of_the_books_begins_when_it_is_over(): void
    {
        DB::table('legal_closing_periods')->insert(['scope' => 'month', 'period_start' => '2026-04-01', 'period_end' => '2026-04-30', 'label' => 'April 2026', 'opened_at' => '2026-05-04 08:00', 'opened_by' => $this->owner->id, 'legal_entity_id' => $this->ownBooks->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        self::assertSame(['month_over begun' => 1], self::ways($this->lookedAt($this->ownBooks, 'close_of_month')));
    }

    public function test_what_odoo_holds_is_followed_as_well_and_a_purchase_to_its_payment(): void
    {
        $company = $this->books['ours'];
        $of = ['odoo_connection_id' => $company->odoo_connection_id, 'company_id' => $company->id];
        $this->bought($of, 501, '2026-05-02 08:00', '2026-05-03 08:00');
        $this->bought($of, 502, '2026-05-04 08:00', null);

        self::assertSame(['asked' => 1, 'asked approved' => 1], self::ways($this->lookedAt($this->ours, 'procure_to_pay')));
    }

    /** The last evening of the span is the next day by the clock of the database, and is of the span all the same. */
    public function test_a_day_ends_at_midnight_where_the_company_is(): void
    {
        $place = Jurisdiction::query()->create(['code' => 'ZZ', 'country_code' => 'ZZ', 'level' => 'country', 'name' => 'Invented place']);
        $place->forceFill(['timezone' => 'America/Los_Angeles'])->save();
        $this->ours->forceFill(['jurisdiction_id' => $place->id])->save();
        $of = ['odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'company_id' => $this->books['ours']->id];
        $this->bought($of, 501, '2026-05-16 03:00', null);
        $this->bought($of, 502, '2026-05-16 07:30', null);

        $look = $this->lookedAt($this->ours->fresh(), 'procure_to_pay');

        self::assertSame([['asked' => 1], 0], [self::ways($look), $look->mined->cases('untimed')], 'The second was asked for half an hour after midnight.');
    }

    /** The same keys in two companies are two cases, and nobody of the one finds the other's. */
    public function test_two_companies_with_the_same_keys_are_kept_apart(): void
    {
        $theirs = $this->giveSource($this->accountOf($this->theirs), $this->theirs, 'store', 'store-1');
        $this->logged($this->shop, 'repair', ['r1' => [['in', '2026-05-04T08:00'], ['done', '2026-05-05T08:00', ['is_end' => true]]]]);
        $this->logged($theirs, 'repair', ['r1' => [['in', '2026-05-04T08:00'], ['lost', '2026-05-06T08:00', ['is_end' => true]]]]);

        self::assertSame(['in done' => 1], self::ways($this->lookedAt($this->ownBooks, 'told:repair')));
        self::assertSame(['in lost' => 1], self::ways($this->lookedAt($this->theirs, 'told:repair')));
    }
}
