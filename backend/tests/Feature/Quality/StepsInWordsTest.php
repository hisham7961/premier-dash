<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Analytics\Support\AccountInWords;
use App\Domain\Quality\Checks\MissingHistoricalPeriods;
use App\Domain\Quality\Checks\SkippedSyncRecords;
use App\Domain\Quality\Checks\StaleRecords;
use App\Domain\Quality\Checks\SyncCompleteness;
use App\Domain\Quality\Checks\UnexpectedLocalRecords;
use App\Domain\Quality\Finding;
use App\Domain\Quality\HowLong;
use App\Domain\Quality\QualityCheck;
use App\Domain\Quality\QualityScope;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The checks over the steps of the synchronisation, each against a mirror seeded to make it speak.
 *
 * They name what a step reads by the name an alert gives it, and never by the step's own key, which is
 * a word of the program. And a step is called late against the pace it is really meant to run at.
 */
final class StepsInWordsTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->company] = $this->seedCompanies();
    }

    #[Test]
    public function what_a_step_reads_is_called_by_its_name_and_its_key_stands_in_the_evidence(): void
    {
        $this->read('accounting_entries', 'account.move', hoursAgo: 30);
        $this->read('stock_moves', 'stock.move', hoursAgo: 0, reaching: '2025-01-01', meantToReach: '2024-01-01');
        $this->read('quants', 'stock.quant', hoursAgo: 20 * 24, reaching: '2025-01-01', meantToReach: '2024-01-01');

        foreach (['incomplete', 'incremental_only', 'failed', 'access_restricted', 'in_progress', 'unverifiable'] as $status) {
            $this->counted('accounting_entries', $status);
            $this->assertNamed($this->found(new SyncCompleteness), $status);
        }

        // More here than in Odoo is the other check's, and is not said twice.
        $this->counted('accounting_entries', 'diverged');
        self::assertSame([], $this->found(new SyncCompleteness));
        $this->assertNamed($this->found(new UnexpectedLocalRecords), 'diverged');

        $this->skipped('accounting_entries', read: 100, skipped: 60);
        $this->skipped('stock_moves', read: 100, skipped: 1);

        foreach ([new StaleRecords, new MissingHistoricalPeriods, new SkippedSyncRecords] as $check) {
            $this->assertNamed($this->found($check), $check->key());
        }
    }

    #[Test]
    public function a_step_is_late_against_its_own_pace_and_the_sentence_says_that_pace(): void
    {
        $this->connection->forceFill(['min_sync_interval_seconds' => 6 * 3600])->save();
        $this->read('accounting_entries', 'account.move', hoursAgo: 4);
        $this->read('stock_moves', 'stock.move', hoursAgo: 13);

        $late = $this->found(new StaleRecords);

        self::assertSame(['stock_moves'], array_map(static fn (Finding $finding): string => (string) $finding->evidence['step'], $late),
            'an account that asked to be read every six hours is on time after four');
        self::assertSame(6 * 3600, $late[0]->evidence['cadence_seconds']);
        self::assertStringContainsString('every 6 hours', $late[0]->detail['en']);
        self::assertStringContainsString('كل 6 ساعات', $late[0]->detail['ar']);
        self::assertStringContainsString('13 hours ago', $late[0]->title['en']);
        self::assertStringContainsString('13 ساعة', $late[0]->title['ar']);
    }

    #[Test]
    public function the_pace_the_owner_set_for_one_step_is_the_one_it_is_measured_by(): void
    {
        $this->read('accounting_entries', 'account.move', hoursAgo: 15, every: 8 * 3600);

        self::assertSame([], $this->found(new StaleRecords));

        $this->read('stock_moves', 'stock.move', hoursAgo: 17, every: 8 * 3600);
        $late = $this->found(new StaleRecords);

        self::assertCount(1, $late);
        self::assertStringContainsString('every 8 hours', $late[0]->detail['en']);
        self::assertStringContainsString('كل 8 ساعات', $late[0]->detail['ar']);
    }

    #[Test]
    public function a_step_meant_to_run_every_minute_is_not_late_after_two_of_them(): void
    {
        $this->read('accounting_entries', 'account.move', hoursAgo: 1, every: 60);

        self::assertSame([], $this->found(new StaleRecords));
    }

    #[Test]
    public function a_stretch_of_time_is_said_in_the_form_each_language_counts_in(): void
    {
        $said = [
            30 => ['1 minute', 'دقيقة'],
            120 => ['2 minutes', 'دقيقتين'],
            300 => ['5 minutes', '5 دقائق'],
            3600 => ['1 hour', 'ساعة'],
            5400 => ['90 minutes', '90 دقيقة'],
            7200 => ['2 hours', 'ساعتين'],
            39600 => ['11 hours', '11 ساعة'],
            86400 => ['1 day', 'يوم'],
            172800 => ['2 days', 'يومين'],
            432000 => ['5 days', '5 أيام'],
            8640000 => ['100 days', '100 يوم'],
            8899200 => ['103 days', '103 أيام'],
        ];

        foreach ($said as $seconds => [$en, $ar]) {
            self::assertSame(['en' => $en, 'ar' => $ar], HowLong::of($seconds), $seconds.' seconds');
        }

        self::assertSame(['en' => 'every hour', 'ar' => 'كل ساعة'], HowLong::every(3600));
        self::assertSame(['en' => 'every 3 minutes', 'ar' => 'كل 3 دقائق'], HowLong::every(180));
    }

    // ---------------------------------------------------------------- seeding

    private function read(
        string $step,
        string $model,
        int $hoursAgo,
        ?int $every = null,
        ?string $reaching = null,
        ?string $meantToReach = null,
    ): void {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'step_key' => $step,
            'model' => $model,
            'last_success_at' => now()->subHours($hoursAgo),
            'interval_seconds' => $every,
            'backfill_oldest_date' => $reaching,
            'backfill_target_date' => $meantToReach,
        ]);
    }

    private function counted(string $step, string $status): void
    {
        DB::table('sync_completeness_checks')->insert([
            'odoo_connection_id' => $this->connection->id,
            'batch_id' => (string) Str::uuid(),
            'step_key' => $step,
            'model' => 'account.move',
            'status' => $status,
            'source_count' => 10,
            'local_count' => 7,
            'missing_count' => 3,
            'unexpected_count' => 5,
            'checked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function skipped(string $step, int $read, int $skipped): void
    {
        SyncJob::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'batch_id' => (string) Str::uuid(),
            'step_key' => $step,
            'model' => 'account.move',
            'mode' => 'incremental',
            'status' => 'succeeded',
            'provider' => 'json2',
            'started_at' => now(),
            'finished_at' => now(),
            'records_read' => $read,
            'records_written' => $read - $skipped,
            'records_skipped' => $skipped,
        ]);
    }

    // ---------------------------------------------------------------- reading

    /** @return list<Finding> what the check found about a step, without its remarks on what is in order */
    private function found(QualityCheck $check): array
    {
        $scope = QualityScope::of($this->userWithEverything(), [$this->company->id]);

        return array_values(array_filter(
            $check->run($scope),
            static fn (Finding $finding): bool => isset($finding->evidence['step']),
        ));
    }

    /** @param  list<Finding>  $findings */
    private function assertNamed(array $findings, string $of): void
    {
        self::assertNotEmpty($findings, $of.' said nothing, so nothing was held here');

        foreach ($findings as $finding) {
            $step = (string) $finding->evidence['step'];
            $name = AccountInWords::dataset($step);

            foreach (['en', 'ar'] as $language) {
                $words = $finding->title[$language].' '.$finding->detail[$language];

                self::assertStringContainsString($name[$language], $words, $of.': '.$words);
                self::assertStringNotContainsString($step, $words, $of.': '.$words);
            }
        }
    }
}
