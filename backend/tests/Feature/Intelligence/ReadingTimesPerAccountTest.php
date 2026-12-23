<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** When something was last read is asked of every Odoo account by itself, and the oldest answer stands. */
final class ReadingTimesPerAccountTest extends TestCase
{
    use RefreshDatabase;

    private const MODEL = 'stock.lot';

    private Company $here;

    private Company $there;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->seedPermissions();
        [, $this->here, , , $this->there] = $this->seedTwoConnections();
        $this->reader = $this->userWithEverything([(int) $this->here->id, (int) $this->there->id]);
    }

    #[Test]
    public function the_account_read_longest_ago_answers_for_both(): void
    {
        $this->read($this->here, '2026-12-20 08:00:00', oldest: '2019-01-01');
        $this->read($this->there, '2026-12-11 08:00:00', whole: false, oldest: '2026-03-01');

        self::assertSame(['2026-12-11', false, '2026-03-01'], $this->said($this->here, $this->there));
        // Each by itself, and neither spoilt by the other.
        self::assertSame(['2026-12-20', true, '2019-01-01'], $this->said($this->here));
        self::assertSame(['2026-12-11', false, '2026-03-01'], $this->said($this->there));
    }

    #[Test]
    public function an_account_that_never_read_it_is_not_vouched_for_by_the_other(): void
    {
        $this->read($this->here, '2026-12-20 08:00:00', oldest: '2019-01-01');

        self::assertSame([null, false, null], $this->said($this->here, $this->there));

        // Asked for, and never once with success.
        $this->read($this->there, null, whole: false);
        self::assertSame([null, false, null], $this->said($this->here, $this->there));
    }

    #[Test]
    public function an_account_that_does_not_offer_it_is_not_asked(): void
    {
        $this->read($this->here, '2026-12-20 08:00:00', oldest: '2019-01-01');
        SyncJob::query()->create([
            'odoo_connection_id' => $this->there->odoo_connection_id, 'model' => self::MODEL, 'step_key' => 'lots',
            'mode' => 'incremental', 'status' => 'skipped', 'batch_id' => (string) Str::uuid(),
        ]);

        self::assertSame(['2026-12-20', true, '2019-01-01'], $this->said($this->here, $this->there));
    }

    private function read(Company $company, ?string $at, bool $whole = true, ?string $oldest = null): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'model' => self::MODEL, 'step_key' => 'lots',
            'last_success_at' => $at, 'last_attempt_at' => now(), 'backfill_complete' => $whole, 'backfill_oldest_date' => $oldest,
        ]);
    }

    /** @return array{0: ?string, 1: bool, 2: ?string} */
    private function said(Company ...$companies): array
    {
        $asked = app(CompanyContext::class)->resolve($this->reader, array_map(static fn (Company $one): int => (int) $one->id, $companies));
        $read = HistoricalCoverage::for(MetricContext::from($asked, DateRange::of('2026-01-01', '2026-12-20'), 'KWD'))['freshness'][self::MODEL];

        return [$read['last_success'] === null ? null : CarbonImmutable::parse($read['last_success'])->toDateString(), $read['backfill_complete'], $read['backfill_oldest']];
    }
}
