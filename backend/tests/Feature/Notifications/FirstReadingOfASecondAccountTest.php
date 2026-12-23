<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\Detectors\LargeOrderDetector;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationEngine;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\RuleResolver;
use App\Domain\Notifications\WaitingAlerts;
use App\Domain\Sync\MapperRegistry;
use App\Models\Company;
use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A second account is added beside one that has been read for a year.
 *
 * Its first reading takes hours, and may meet a dataset it never gets. In all that time the people of
 * the first account go on being told what happens in their books, and nobody is told anything out of
 * books that are half here.
 */
final class FirstReadingOfASecondAccountTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $old;

    private OdooConnection $new;

    private Company $known;

    private Company $arriving;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['premier.notifications.suppress_during_initial_sync' => true]);

        $this->seedPermissions();
        [$this->old, $this->known, , $this->new, $this->arriving] = $this->seedTwoConnections();
        $this->userWithEverything([$this->known->id, $this->arriving->id]);

        $this->old->forceFill(['initial_sync_completed_at' => CarbonImmutable::now()->subYear()])->save();
    }

    #[Test]
    public function an_account_that_is_still_arriving_silences_nobody_elses_alerts(): void
    {
        $this->read($this->new, 'sales_orders', whole: false);

        $result = $this->pass(NotificationTypes::LARGE_ORDER, [[$this->known->id], [$this->arriving->id]]);

        self::assertTrue($result['waiting_for_initial_sync']);
        self::assertSame([$this->known->id], Notification::query()->pluck('company_id')->all());
        self::assertSame([1, 1], [$result['detectors'][0]['candidates'], $result['detectors'][0]['held']]);
    }

    /** The last day to file comes whether the books are here or not. */
    #[Test]
    public function an_alert_that_is_not_read_from_odoo_waits_for_no_account(): void
    {
        $this->read($this->new, 'sales_orders', whole: false);
        $waits = WaitingAlerts::now();
        $legal = array_filter(NotificationTypes::keys(), static fn (string $type): bool => str_starts_with($type, 'legal_'));

        self::assertNotSame([], $legal);
        self::assertSame([], array_intersect($legal, array_keys(NotificationTypes::READ_FROM_ODOO)));

        foreach (array_diff(NotificationTypes::keys(), array_keys(NotificationTypes::READ_FROM_ODOO)) as $type) {
            self::assertFalse($waits->hold(new Candidate(
                type: $type,
                companyId: $this->arriving->id,
                dedupeKey: 'found',
                severity: 'warning',
                title: 'Something happened',
                titleAr: 'حدث شيء ما',
            )), $type);
        }
    }

    /** One figure over both accounts would leave out most of one of them. */
    #[Test]
    public function what_is_added_up_over_both_accounts_waits_for_both(): void
    {
        $this->read($this->new, 'sales_orders', whole: false);
        $this->pass(NotificationTypes::DAILY_SUMMARY, [[$this->known->id, $this->arriving->id]]);
        self::assertSame(0, Notification::query()->count());

        $this->pass(NotificationTypes::DAILY_SUMMARY, [[$this->known->id]]);
        self::assertSame(1, Notification::query()->count());
    }

    /** Otherwise its history takes the places of the few hundred orders a pass reads. */
    #[Test]
    public function the_history_of_a_new_account_does_not_push_out_what_is_new_in_the_other(): void
    {
        config(['premier.notifications.detector_row_limit' => 2]);
        $this->read($this->new, 'sales_orders', whole: false);

        foreach (range(1, 5) as $n) {
            $this->order($this->arriving, "OLD{$n}");
        }

        $this->order($this->known, 'NEW1');

        $window = new DetectionWindow(now()->toImmutable()->subHour(), now()->toImmutable(), stillArriving: WaitingAlerts::now()->companiesFor(NotificationTypes::LARGE_ORDER));
        $detector = new LargeOrderDetector;
        $found = iterator_to_array($detector->detect($window), false);

        self::assertSame([$this->known->id], array_map(static fn (Candidate $one): ?int => $one->companyId, $found));
        self::assertFalse($detector->truncated());
    }

    #[Test]
    public function a_dataset_odoo_refuses_ends_the_first_reading_and_only_what_rests_on_it_goes_on_waiting(): void
    {
        $this->readEverythingBut('quants');
        self::assertFalse(FirstReading::hasEnded($this->new), 'its stock is still on its way');

        $this->read($this->new, 'quants', whole: false, failures: 1, code: 'permission', permanent: true);
        self::assertTrue(FirstReading::hasEnded($this->new));
        $this->new->forceFill(['initial_sync_completed_at' => now()])->save();

        $waits = WaitingAlerts::now();
        self::assertSame([], $waits->companiesFor(NotificationTypes::LARGE_ORDER));
        self::assertContains($this->arriving->id, $waits->companiesFor(NotificationTypes::LOW_STOCK));
        self::assertNotContains($this->known->id, $waits->companiesFor(NotificationTypes::LOW_STOCK));
        self::assertSame(
            [NotificationTypes::LOW_STOCK, NotificationTypes::EXPIRING_STOCK],
            $waits->typesFor([$this->arriving->id]),
        );

        $missing = FirstReading::of($this->new->fresh())['missing'];
        self::assertSame([['quants', FirstReading::REFUSED, 'permission']], array_map(
            static fn (array $one): array => [$one['dataset'], $one['state'], $one['reason']['category']],
            $missing,
        ));
    }

    /** An hour without an answer would otherwise end it with thirty datasets missing. */
    #[Test]
    public function a_server_that_is_down_is_not_taken_for_datasets_that_never_come(): void
    {
        $this->readEverythingBut('ledger_lines');
        $this->read($this->new, 'ledger_lines', whole: false, failures: 3, code: 'timeout');

        $this->jobs('ledger_lines', ['failed', 'failed', 'failed']);
        self::assertFalse(FirstReading::hasEnded($this->new));

        // The others are read again and again, and this one fails each time.
        foreach (range(1, 3) as $ignored) {
            $this->jobs('ledger_lines', ['failed']);
            $this->jobs('sales_orders', ['succeeded']);
        }

        self::assertTrue(FirstReading::hasEnded($this->new));
        self::assertSame(FirstReading::KEEPS_FAILING, FirstReading::of($this->new)['missing'][0]['state']);
    }

    /** What the account itself was refused is no property of a dataset. */
    #[Test]
    public function a_refused_key_ends_no_first_reading(): void
    {
        $this->readEverythingBut('quants');
        $this->read($this->new, 'quants', whole: false, failures: 1, code: 'auth', permanent: true);

        self::assertFalse(FirstReading::hasEnded($this->new));
    }

    #[Test]
    public function what_was_there_when_an_account_had_arrived_is_not_announced_as_news(): void
    {
        $this->pass(NotificationTypes::LOW_STOCK, [[$this->known->id]]);

        $this->travel(10)->minutes();
        $this->new->forceFill(['initial_sync_completed_at' => now()])->save();
        $this->travel(1)->minutes();

        $this->pass(NotificationTypes::LOW_STOCK, [[$this->arriving->id]]);
        self::assertSame(0, Notification::query()->count());

        $this->travel(10)->minutes();
        $this->pass(NotificationTypes::LOW_STOCK, [[$this->arriving->id]], 'news');
        self::assertSame(1, Notification::query()->count());
    }

    /** An empty list would read as nothing having happened. */
    #[Test]
    public function whoever_reads_their_notices_is_told_what_waits_for_the_companies_they_hold(): void
    {
        $this->read($this->new, 'sales_orders', whole: false);

        $sells = $this->userWith([Permissions::SALES_VIEW], [$this->arriving->id]);
        $sellsElsewhere = $this->userWith([Permissions::SALES_VIEW], [$this->known->id]);
        $administers = $this->userWith([Permissions::SALES_VIEW, Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->arriving->id]);

        $waiting = fn (User $reader): array => $this->actingAs($reader)->getJson('/api/v1/notifications')->assertOk()->json('meta.waiting');

        self::assertSame([], $waiting($sellsElsewhere));

        [$told] = $waiting($sells);
        self::assertSame([$this->arriving->id], array_column($told['companies'], 'id'));
        self::assertSame([NotificationTypes::LARGE_ORDER], array_column($told['alerts'], 'type'));
        // The account is named to whom its page opens, and to nobody else.
        self::assertNull($told['account']);
        self::assertSame($this->new->id, $waiting($administers)[0]['account']['id']);
    }

    /** A name nobody reads under would wait for nothing, and nobody would notice. */
    #[Test]
    public function every_dataset_an_alert_is_read_from_is_one_that_is_read(): void
    {
        foreach (NotificationTypes::READ_FROM_ODOO as $type => $datasets) {
            self::assertContains($type, NotificationTypes::keys());
            self::assertSame([], array_diff($datasets, MapperRegistry::keys()), $type);
        }
    }

    // ── Builders ─────────────────────────────────────────────────────────────────

    private function read(OdooConnection $account, string $dataset, bool $whole = true, int $failures = 0, ?string $code = null, bool $permanent = false): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $account->id,
            'model' => MapperRegistry::step($dataset)['model'],
            'step_key' => $dataset,
            'backfill_complete' => $whole,
            'last_success_at' => $whole ? now() : null,
            'last_attempt_at' => now(),
            'consecutive_failures' => $failures,
            'last_error_code' => $code,
            'last_failure_kind' => $code === null ? null : ($permanent ? 'deterministic' : 'transient'),
            'total_records' => 0,
        ]);
    }

    private function readEverythingBut(string $dataset): void
    {
        foreach (array_diff(MapperRegistry::keys(), MapperRegistry::keysThatMayBeLeftOut(), [$dataset]) as $key) {
            $this->read($this->new, $key);
        }
    }

    /** @param  list<string>  $statuses */
    private function jobs(string $dataset, array $statuses): void
    {
        foreach ($statuses as $status) {
            SyncJob::query()->create([
                'odoo_connection_id' => $this->new->id,
                'model' => MapperRegistry::step($dataset)['model'],
                'step_key' => $dataset,
                'mode' => 'initial',
                'status' => $status,
                'provider' => 'json2',
                'batch_id' => (string) Str::uuid(),
                'started_at' => now(),
            ]);
        }
    }

    private function order(Company $company, string $name): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => crc32($name),
            'company_id' => $company->id,
            'name' => $name,
            'partner_name' => 'Invented Customer',
            'date_order' => now()->subHour(),
            'state' => 'sale',
            'currency_code' => $company->currency_code,
            'amount_untaxed' => '12000.000000',
            'amount_tax' => '0',
            'amount_total' => '12000.000000',
            'company_currency_code' => $company->currency_code,
            'synced_at' => now(),
        ]);
    }

    /**
     * One pass in which something was found out of each of these sets of books.
     *
     * @param  list<list<int>>  $books
     * @return array<string, mixed>
     */
    private function pass(string $type, array $books, string $key = 'found'): array
    {
        $detector = new class($type, $books, $key) implements Detector
        {
            /** @param  list<list<int>>  $books */
            public function __construct(private readonly string $type, private readonly array $books, private readonly string $key) {}

            public function type(): string
            {
                return $this->type;
            }

            public function detect(DetectionWindow $window): iterable
            {
                foreach ($this->books as $companies) {
                    $one = count($companies) === 1 && $this->type !== NotificationTypes::DAILY_SUMMARY;

                    yield new Candidate(
                        type: $this->type,
                        companyId: $one ? $companies[0] : null,
                        dedupeKey: $this->key.':'.implode(',', $companies),
                        severity: 'warning',
                        title: 'Something happened',
                        titleAr: 'حدث شيء ما',
                        announceOnFirstRun: $this->type !== NotificationTypes::LOW_STOCK,
                        readFrom: $one ? [] : $companies,
                    );
                }
            }
        };

        $result = (new NotificationEngine(app(NotificationDispatcher::class), app(RuleResolver::class), $detector))->run();

        return ['detectors' => array_values($result['detectors'])] + $result;
    }
}
