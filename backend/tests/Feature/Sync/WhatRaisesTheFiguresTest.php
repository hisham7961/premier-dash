<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Odoo\ConnectionRetention;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Sync\MirrorRepair;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Jobs\ApplyExpenseKinds;
use App\Jobs\RunPostSyncPasses;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Providers\Intelligence\FiguresRestOn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * Kept answers carry a number for each account. Whoever writes what a figure is read from raises it, and a
 * reading that brought nothing leaves it: a number that is not raised is a wrong figure until its time runs out.
 */
final class WhatRaisesTheFiguresTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->account, $this->company] = $this->seedCompanies();
    }

    #[Test]
    public function reading_the_same_records_again_leaves_what_was_kept(): void
    {
        $this->read('partners', $this->partners(3));
        $before = $this->version();
        DB::table('partners')->update(['synced_at' => '2026-01-01 00:00:00']);

        $this->read('partners', $this->partners(3));

        self::assertSame($before, $this->version());
        self::assertSame(0, DB::table('partners')->where('synced_at', '<', '2026-02-01')->count(), 'each row knows that it was read again');
    }

    #[Test]
    public function a_whole_cycle_that_brought_nothing_leaves_what_was_kept(): void
    {
        $this->read('partners', $this->partners(2));
        (new RunPostSyncPasses((int) $this->account->id))->handle();
        $before = $this->version();

        $this->read('partners', $this->partners(2), 'incremental');
        (new RunPostSyncPasses((int) $this->account->id))->handle();

        self::assertSame($before, $this->version());
    }

    #[Test]
    public function one_record_that_really_changed_raises_its_account_and_no_other(): void
    {
        $other = $this->anotherAccount();
        $this->read('partners', $this->partners(3));
        [$mine, $theirs] = [$this->version(), KpiCacheVersion::of([(int) $other->id])];

        $rows = $this->partners(3);
        $rows[1]['name'] = $rows[1]['display_name'] = 'Another name';
        $this->read('partners', $rows);

        self::assertNotSame($mine, $this->version());
        self::assertSame($theirs, KpiCacheVersion::of([(int) $other->id]), 'what one account reads leaves the answers about another alone');
        self::assertSame(1, DB::table('partners')->where('name', 'Another name')->count());
    }

    #[Test]
    public function a_new_record_raises_it(): void
    {
        $this->read('partners', $this->partners(2));
        $before = $this->version();

        $this->read('partners', $this->partners(3));

        self::assertNotSame($before, $this->version());
    }

    #[Test]
    public function a_record_that_is_gone_raises_it_and_so_does_one_that_came_back(): void
    {
        $this->read('partners', $this->partners(3));
        $all = $this->version();

        $this->read('partners', $this->partners(2), 'reconcile');
        $gone = $this->version();
        self::assertNotSame($all, $gone);

        $this->read('partners', $this->partners(2), 'reconcile');
        self::assertSame($gone, $this->version(), 'nobody left or came back');

        $this->read('partners', $this->partners(3), 'reconcile');
        self::assertNotSame($gone, $this->version());
        self::assertSame(0, DB::table('partners')->whereNotNull('removed_at')->count());
    }

    /** Before it, a figure of these records is unknown. After it, it is nought. */
    #[Test]
    public function the_first_reading_raises_it_although_there_was_nothing_to_read(): void
    {
        $before = $this->version();
        $this->read('partners', []);
        $first = $this->version();
        $this->read('partners', []);

        self::assertNotSame($before, $first);
        self::assertSame($first, $this->version());
    }

    #[Test]
    public function a_pass_over_the_mirror_raises_it_where_it_changed_a_row_and_leaves_it_where_it_did_not(): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 900, 'company_id' => $this->company->id, 'name' => 'SO/SYN/1',
            'partner_odoo_id' => 10, 'partner_name' => 'Synthetic customer', 'date_order' => '2026-06-02 09:00:00', 'state' => 'sale',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '5', 'amount_tax' => '0', 'amount_total' => '5', 'synced_at' => now(),
        ]);
        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 901, 'sales_order_id' => $order->id, 'order_odoo_id' => 900, 'company_id' => $this->company->id,
            'name' => 'Synthetic goods', 'product_uom_qty' => '1', 'price_unit' => '5', 'discount' => '0', 'price_subtotal' => '5', 'price_total' => '5', 'price_tax' => '0',
            'currency_code' => 'KWD', 'sequence' => 1, 'is_downpayment' => false, 'order_date' => '2026-05-31 09:00:00', 'synced_at' => now(),
        ]);
        $before = $this->version();

        (new PostSyncPasses($this->account))->runAll();
        $after = $this->version();
        (new PostSyncPasses($this->account))->runAll();

        self::assertNotSame($before, $after, 'the line follows the day of its order');
        self::assertSame($after, $this->version());
    }

    #[Test]
    public function records_put_back_by_a_repair_raise_it(): void
    {
        $this->read('partners', $this->partners(3));
        $this->read('partners', $this->partners(2), 'reconcile');
        $before = $this->version();
        $at = (string) DB::table('partners')->whereNotNull('removed_at')->value('removed_at');

        MirrorRepair::undo($this->account, 'partners', $at);
        self::assertSame($before, $this->version(), 'only asked, nothing put back');

        MirrorRepair::undo($this->account, 'partners', $at, apply: true);
        self::assertNotSame($before, $this->version());
    }

    #[Test]
    public function an_account_that_is_emptied_never_comes_back_to_a_number_it_had(): void
    {
        $this->read('partners', $this->partners(1));
        $before = $this->version();

        ConnectionRetention::purge($this->account);

        self::assertGreaterThan((int) explode('-', $before)[1], (int) explode('-', KpiCacheVersion::of([(int) $this->account->id]))[1]);
    }

    #[Test]
    public function an_expense_kind_that_was_applied_raises_the_answers_of_everybody(): void
    {
        $before = $this->version();

        ApplyExpenseKinds::dispatchSync((int) $this->company->id, 1);

        self::assertNotSame($before, $this->version());
    }

    #[Test]
    public function everything_set_by_hand_that_a_figure_rests_on_raises_the_answers_of_every_account(): void
    {
        foreach (FiguresRestOn::SET_BY_HAND as $model) {
            foreach (['created', 'updated', 'deleted'] as $event) {
                self::assertTrue(Event::hasListeners("eloquent.{$event}: {$model}"), "{$model} is {$event} and no answer hears of it");
            }
        }

        $before = $this->version();
        $brand = ProductBrand::query()->create(['name' => 'Synthetic brand', 'slug' => 'synthetic-brand', 'is_active' => true]);
        $created = $this->version();
        $brand->save();
        self::assertNotSame($before, $created);
        self::assertSame($created, $this->version(), 'saved as it was');

        $brand->delete();
        self::assertNotSame($created, $this->version());
    }

    /** Whoever asks which accounts changed since their last turn is told when, not only that. */
    #[Test]
    public function an_account_says_when_its_records_last_changed(): void
    {
        $other = $this->anotherAccount();
        $this->travelTo('2026-06-10 10:00:00');
        $this->read('partners', $this->partners(1));
        $this->travelTo('2026-06-10 11:00:00');
        $this->read('partners', $this->partners(1));

        $at = KpiCacheVersion::changedAt([(int) $this->account->id, (int) $other->id]);

        self::assertSame([(int) $this->account->id], array_keys($at), 'nothing of the other ever arrived');
        self::assertTrue(CarbonImmutable::parse('2026-06-10 10:00:00')->equalTo($at[(int) $this->account->id]->startOfSecond()));
    }

    private function version(): string
    {
        return KpiCacheVersion::ofCompanies([(int) $this->company->id]) === KpiCacheVersion::of([(int) $this->account->id])
            ? KpiCacheVersion::of([(int) $this->account->id])
            : self::fail('a company answers for another account');
    }

    /** @param  list<array<string, mixed>>  $partners */
    private function read(string $step, array $partners, string $mode = 'initial'): void
    {
        $provider = new TableOdooProvider(['res.partner' => $partners]);
        $this->app->instance(OdooProvider::class, $provider);

        self::assertSame('succeeded', (new SyncRunner($this->account->refresh(), $provider))->run($step, $mode)->status);
    }

    /** @return list<array<string, mixed>> */
    private function partners(int $howMany): array
    {
        return $howMany === 0 ? [] : array_map(static fn (int $id): array => [
            'id' => $id, 'name' => 'Partner '.$id, 'display_name' => 'Partner '.$id, 'company_id' => false, 'commercial_partner_id' => [$id, 'Partner '.$id],
            'is_company' => true, 'customer_rank' => 1, 'supplier_rank' => 0, 'active' => true, 'write_date' => '2026-06-01 08:00:00',
        ], range(10, 9 + $howMany));
    }

    private function anotherAccount(): OdooConnection
    {
        return OdooConnection::query()->create([
            'name' => 'Second synthetic account', 'base_url' => 'https://second.invalid', 'database_name' => 'second', 'provider' => 'mock', 'is_active' => true,
        ]);
    }
}
