<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptFindings;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\WorkOutQualityFindings;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * What the checks that read whole tables found is worked out once and read by many. Nobody is told of a
 * company they do not hold, nothing old passes for today's, and nothing kept is never taken for health.
 */
final class KeptFindingsTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$this->account, $this->first, $this->second] = $this->seedCompanies();
        $this->travelTo('2026-06-20 08:00:00');
        Queue::fake();
    }

    #[Test]
    public function with_nothing_kept_yet_the_first_reader_is_given_what_the_checks_find(): void
    {
        $this->soldWithoutACost($this->first);
        $report = $this->report($this->readerOf($this->first));

        self::assertSame(['1 sold product have no cost in this company'], $this->titles($report, 'missing_product_costs'));
        self::assertSame('2026-06-20T08:00:00+00:00', $report['worked_out']['at']);
        self::assertFalse($report['worked_out']['changed_since']);
    }

    #[Test]
    public function the_next_reader_of_the_same_companies_is_given_what_was_kept_and_told_as_of_when(): void
    {
        $this->report($this->readerOf($this->first));
        $this->travelTo('2026-06-20 09:00:00');
        $read = $this->tablesRead(fn (): array => $report = $this->report($this->readerOf($this->first)));

        self::assertSame([], array_values(array_intersect($read, ['sales_order_items', 'invoice_items', 'accounting_entry_lines'])));
        self::assertSame('2026-06-20T08:00:00+00:00', $this->report($this->readerOf($this->first))['worked_out']['at']);
    }

    /** A sentence that counts over two companies is not for somebody who holds one of them, in no part of it. */
    #[Test]
    public function a_reader_of_one_company_is_never_given_what_was_kept_for_two(): void
    {
        $this->soldWithoutACost($this->second);
        $both = $this->report($this->readerOf($this->first, $this->second));
        self::assertCount(1, $this->titles($both, 'missing_product_costs'));

        $one = $this->report($this->readerOf($this->first));

        self::assertSame(['Missing product costs: nothing found'], $this->titles($one, 'missing_product_costs', ['healthy']));
        self::assertStringNotContainsString('Second Company', (string) json_encode($one));
        self::assertSame(2, DB::table('quality_findings_kept')->count(), 'each set of companies has a row of its own');
    }

    /** The permission of a check is asked of whoever reads, and what was kept for another opens nothing. */
    #[Test]
    public function a_check_the_reader_may_not_have_is_left_out_although_it_was_kept(): void
    {
        $owner = $this->report($this->readerOf($this->first));
        $narrow = $this->report($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]));

        self::assertNotSame([], $this->titles($owner, 'expenses_of_unknown_kind', ['healthy', 'confirmed', 'unknowns']));
        self::assertSame([], $this->titles($narrow, 'expenses_of_unknown_kind', ['healthy', 'confirmed', 'unknowns', 'warnings']));
        self::assertGreaterThan(0, $narrow['methodology']['checks_not_permitted']);
    }

    /** What asks who is reading, or how the readings are going, is another answer for each reader and minute. */
    #[Test]
    public function nothing_about_a_reader_or_about_a_reading_is_ever_kept(): void
    {
        $this->report($this->readerOf($this->first));
        $kept = array_keys((array) json_decode((string) DB::table('quality_findings_kept')->value('findings'), true));

        self::assertSame([], array_intersect($kept, ['stale_records', 'sync_completeness', 'mapper_failures', 'skipped_sync_records', 'odoo_reconciliation_discrepancies', 'legal_evidence_coverage', 'tax_agreement']));

        foreach (QualityRegistry::checks() as $check) {
            $source = (string) file_get_contents((string) (new \ReflectionClass($check))->getFileName());

            if ($check instanceof KeptForItsAccount) {
                self::assertStringNotContainsString('->user', $source, $check->key().' is kept for everybody and asks who is reading');
                self::assertDoesNotMatchRegularExpression("/'sync_(?:jobs|errors|checkpoints|completeness_checks|runs)'/", $source, $check->key());
            }
        }
    }

    #[Test]
    public function a_reading_that_changed_something_has_them_worked_out_again_and_one_that_did_not_leaves_them(): void
    {
        $this->report($this->readerOf($this->first));
        $kept = app(KeptFindings::class);

        $kept->afterReading((int) $this->account->id);
        Queue::assertNothingPushed();

        KpiCacheVersion::raise((int) $this->account->id);
        $kept->afterReading((int) $this->account->id);
        Queue::assertPushed(WorkOutQualityFindings::class, fn (WorkOutQualityFindings $job): bool => $job->connectionId === (int) $this->account->id
            // Worked out a moment ago, so the next turn waits until this one has rested.
            && $job->delay?->toIso8601String() === '2026-06-20T08:05:00+00:00');
    }

    #[Test]
    public function the_end_of_a_reading_asks_for_a_turn(): void
    {
        KpiCacheVersion::raise((int) $this->account->id);
        (new RunPostSyncPasses((int) $this->account->id))->handle();

        Queue::assertPushed(WorkOutQualityFindings::class, 1);
    }

    #[Test]
    public function while_the_next_turn_is_on_its_way_the_findings_of_before_say_that_something_changed_since(): void
    {
        $reader = $this->readerOf($this->first);
        $this->report($reader);
        $this->soldWithoutACost($this->first);
        KpiCacheVersion::raise((int) $this->account->id);
        $this->travelTo('2026-06-20 08:10:00');

        $before = $this->report($reader);
        self::assertSame([], $this->titles($before, 'missing_product_costs'));
        self::assertTrue($before['worked_out']['changed_since']);
        self::assertSame('2026-06-20T08:00:00+00:00', $before['worked_out']['at']);
        Queue::assertPushed(WorkOutQualityFindings::class, 1);

        $this->turn();

        $after = $this->report($reader);
        self::assertCount(1, $this->titles($after, 'missing_product_costs'));
        self::assertFalse($after['worked_out']['changed_since']);
        self::assertSame('2026-06-20T08:10:00+00:00', $after['worked_out']['at']);
    }

    /** The queue stands still. Findings of before a change are not handed on for hours as if nothing were wrong. */
    #[Test]
    public function where_no_turn_came_the_reader_waits_for_the_checks_themselves(): void
    {
        $reader = $this->readerOf($this->first);
        $this->report($reader);
        $this->soldWithoutACost($this->first);
        KpiCacheVersion::raise((int) $this->account->id);
        $this->report($reader);

        $this->travelTo('2026-06-20 08:16:00');
        $report = $this->report($reader);

        self::assertCount(1, $this->titles($report, 'missing_product_costs'));
        self::assertSame('2026-06-20T08:16:00+00:00', $report['worked_out']['at']);
    }

    /** Some checks look at the last months, so what they found yesterday is not what they find today. */
    #[Test]
    public function what_was_found_more_than_a_day_ago_is_not_given_out(): void
    {
        $reader = $this->readerOf($this->first);
        $this->report($reader);

        $this->travelTo('2026-06-20 21:00:00');
        self::assertSame('2026-06-20T08:00:00+00:00', $this->report($reader)['worked_out']['at']);
        Queue::assertPushed(WorkOutQualityFindings::class, 1);

        $this->travelTo('2026-06-21 09:00:00');
        self::assertSame('2026-06-21T09:00:00+00:00', $this->report($reader)['worked_out']['at']);
    }

    #[Test]
    public function what_another_account_reads_leaves_the_findings_of_this_one(): void
    {
        [$other] = $this->otherAccount();
        $reader = $this->readerOf($this->first);
        $this->report($reader);

        KpiCacheVersion::raise((int) $other->id);
        $this->travelTo('2026-06-20 09:00:00');

        self::assertFalse($this->report($reader)['worked_out']['changed_since']);
    }

    /** Two accounts side by side: each says what it found, and nothing is counted over both. */
    #[Test]
    public function two_accounts_are_told_as_they_are_told_together(): void
    {
        [, $theirs] = $this->otherAccount();
        $this->soldWithoutACost($this->first);
        $this->soldWithoutACost($theirs);
        $reader = $this->userWithEverything([$this->first->id, $theirs->id]);
        $scope = QualityScope::of($reader, [$this->first->id, $theirs->id]);
        $said = static fn (array $report): array => array_map(
            static fn (string $state): array => array_map(static fn (Finding $one): array => [$one->check, $one->title, $one->detail, $one->evidence, $one->companyId, $one->connectionId], $report[$state]),
            ['confirmed' => 'confirmed', 'warnings' => 'warnings', 'unknowns' => 'unknowns', 'healthy' => 'healthy'],
        );

        self::assertEqualsCanonicalizing($said((new QualityCenter)->report($scope))['confirmed'], $said(QualityCenter::make()->report($scope))['confirmed']);
        self::assertSame($said((new QualityCenter)->report($scope))['healthy'], $said(QualityCenter::make()->report($scope))['healthy']);
        self::assertSame(2, DB::table('quality_findings_kept')->count());
    }

    /** A check that failed is unknown and says so. It is not kept, so the next reader has it tried again. */
    #[Test]
    public function a_check_that_could_not_run_is_unknown_and_is_tried_again(): void
    {
        $broken = new class extends MirrorCheck implements KeptForItsAccount
        {
            public int $tried = 0;

            public function key(): string
            {
                return 'one_that_breaks';
            }

            public function dataset(): string
            {
                return 'synthetic goods';
            }

            public function affectedMetrics(): array
            {
                return [];
            }

            public function run(QualityScope $scope): array
            {
                return ++$this->tried === 1 ? throw new RuntimeException('It broke.') : [$this->clean()];
            }

            protected function label(): string
            {
                return 'Synthetic';
            }

            protected function labelAr(): string
            {
                return 'اصطناعي';
            }

            protected function remediation(): array
            {
                return ['en' => '', 'ar' => ''];
            }
        };
        $scope = QualityScope::of($this->readerOf($this->first), [$this->first->id]);
        $center = new QualityCenter([$broken], null, app(KeptFindings::class));

        self::assertSame(['one_that_breaks'], array_column($center->report($scope)['unknowns'], 'check'));
        self::assertSame(0, DB::table('quality_findings_kept')->count());
        self::assertSame(['one_that_breaks'], array_column($center->report($scope)['healthy'], 'check'));
        $center->report($scope);
        self::assertSame(2, $broken->tried, 'and what it found then is kept');
    }

    #[Test]
    public function whoever_may_see_the_page_may_have_them_worked_out_again_one_turn_at_a_time(): void
    {
        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]);
        $this->actingAs($reader)->getJson('/api/v1/admin/data-quality')->assertOk()->assertJsonPath('data.worked_out.being_worked_out', false);

        $this->postJson('/api/v1/admin/data-quality/again')->assertStatus(202)->assertJsonPath('data.being_worked_out', true);
        $this->postJson('/api/v1/admin/data-quality/again')->assertStatus(202)->assertJsonPath('data.being_worked_out', true);
        Queue::assertPushed(WorkOutQualityFindings::class, 1);
        $this->getJson('/api/v1/admin/data-quality')->assertOk()->assertJsonPath('data.worked_out.being_worked_out', true);

        $this->travelTo('2026-06-20 08:01:00');
        $this->turn(true);
        $this->getJson('/api/v1/admin/data-quality')->assertOk()
            ->assertJsonPath('data.worked_out.being_worked_out', false)->assertJsonPath('data.worked_out.at', '2026-06-20T08:01:00+00:00');
    }

    #[Test]
    public function whoever_may_not_see_the_page_may_not_ask_for_it_and_no_other_account_is_named(): void
    {
        [$other] = $this->otherAccount();

        $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::FINANCE_VIEW], [$this->first->id]))->postJson('/api/v1/admin/data-quality/again')->assertForbidden();
        $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]))
            ->postJson('/api/v1/admin/data-quality/again', ['connection_id' => $other->id])->assertUnprocessable();
        Queue::assertNothingPushed();
    }

    /** Nobody asked yet: the turn after the first import finds what the owner of all of them will ask for. */
    #[Test]
    public function a_turn_nobody_asked_for_yet_is_over_all_companies_of_the_account(): void
    {
        KpiCacheVersion::raise((int) $this->account->id);
        $this->turn();

        self::assertSame([$this->first->id, $this->second->id], json_decode((string) DB::table('quality_findings_kept')->value('company_ids'), true));
        self::assertSame([], $this->titles($this->report($this->readerOf($this->first, $this->second)), 'missing_product_costs', ['unknowns']));
    }

    #[Test]
    public function a_set_nobody_asked_for_in_a_month_is_worked_out_no_more(): void
    {
        $this->report($this->readerOf($this->first));
        $this->report($this->readerOf($this->first, $this->second));
        DB::table('quality_findings_kept')->where('company_ids', '['.$this->first->id.']')->update(['asked_at' => '2026-05-01 00:00:00']);

        $this->turn();

        self::assertSame(1, DB::table('quality_findings_kept')->count());
    }

    /** What the worker does with the job. */
    private function turn(bool $asked = false): void
    {
        app()->call([new WorkOutQualityFindings((int) $this->account->id, $asked), 'handle']);
    }

    /** @return array<string, mixed> */
    private function report(User $reader): array
    {
        Cache::flush();

        return QualityCenter::make()->report(QualityScope::of($reader, $reader->companies()->pluck('companies.id')->map(intval(...))->all()));
    }

    private function readerOf(Company ...$companies): User
    {
        return $this->userWithEverything(array_map(static fn (Company $one): int => (int) $one->id, $companies));
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  list<string>  $lists
     * @return list<string>
     */
    private function titles(array $report, string $check, array $lists = ['confirmed']): array
    {
        $said = [];

        foreach ($lists as $list) {
            foreach ($report[$list] as $finding) {
                if ($finding->check === $check) {
                    $said[] = $finding->title['en'];
                }
            }
        }

        return $said;
    }

    /** @return list<string> */
    private function tablesRead(callable $what): array
    {
        $read = [];
        DB::listen(static function (object $one) use (&$read): void {
            preg_match_all('/\b(?:from|join)\s+"?(\w+)"?/i', $one->sql, $named);
            $read = [...$read, ...$named[1]];
        });
        $what();

        return array_values(array_unique($read));
    }

    /** @return array{0: OdooConnection, 1: Company} */
    private function otherAccount(): array
    {
        $account = OdooConnection::query()->create(['name' => 'Second synthetic account', 'base_url' => 'https://second.invalid', 'database_name' => 'second', 'provider' => 'mock', 'is_active' => true]);

        return [$account, Company::query()->create([
            'odoo_connection_id' => $account->id, 'odoo_id' => 1, 'name' => 'Third Company', 'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 1,
        ])];
    }

    private function soldWithoutACost(Company $company): void
    {
        $number = 1000 + DB::table('sales_orders')->count();
        $of = ['odoo_connection_id' => $company->odoo_connection_id, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $product = DB::table('products')->insertGetId([...$of, 'odoo_id' => $number, 'name' => 'Synthetic goods '.$number, 'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units', 'currency_code' => 'KWD', 'active' => true]);
        $order = DB::table('sales_orders')->insertGetId([...$of, 'odoo_id' => $number, 'company_id' => $company->id, 'name' => 'SO/SYN/'.$number, 'partner_odoo_id' => 1, 'partner_name' => 'Synthetic customer',
            'date_order' => '2026-06-10 09:00:00', 'state' => 'sale', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '5', 'amount_tax' => '0', 'amount_total' => '5']);
        DB::table('sales_order_items')->insert([...$of, 'odoo_id' => $number, 'sales_order_id' => $order, 'order_odoo_id' => $number, 'company_id' => $company->id, 'product_id' => $product, 'product_odoo_id' => $number,
            'name' => 'Synthetic goods', 'product_uom_qty' => '1', 'price_unit' => '5', 'discount' => '0', 'price_subtotal' => '5', 'price_total' => '5', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 1, 'is_downpayment' => false, 'order_date' => '2026-06-10 09:00:00']);
    }
}
