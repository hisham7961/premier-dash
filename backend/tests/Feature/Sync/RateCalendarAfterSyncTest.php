<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Money\RateCalendar;
use App\Jobs\RunPostSyncPasses;
use App\Models\CurrencyRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The fast conversion path has to arrive on its own.
 *
 * `SqlMoneyFold` converts money inside PostgreSQL by joining the rate calendar, and falls back to
 * the PHP fold whenever that calendar no longer describes the rate table. Both give the same
 * figures; one of them is several times faster, and the whole after column of
 * `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md` is measured with the calendar built.
 *
 * `PostSyncPasses::rebuildRateCalendar()` has rebuilt it since 046b0ac, and nothing asserted that
 * — so nothing would have noticed the pass being dropped, and the published figures would then
 * have described a state the owner never reached. A database that has been migrated and not yet
 * synced is covered by the hourly `premier:rate-calendar` entry in routes/console.php instead.
 */
final class RateCalendarAfterSyncTest extends TestCase
{
    use RefreshDatabase;

    private function rate(int $connectionId): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $connectionId,
            'currency_code' => 'AED',
            'company_id' => null,
            'base_currency_code' => 'KWD',
            'rate_date' => '2026-06-01',
            'rate' => '0.0837',
            'inverse_rate' => '11.947431302270',
            'source' => 'test',
        ]);
    }

    #[Test]
    public function a_sync_leaves_the_rate_calendar_describing_the_rates_it_brought(): void
    {
        [$connection] = $this->seedCompanies();

        $this->rate($connection->id);

        // What a database that has never run the command looks like.
        DB::table('currency_rate_calendar_state')->delete();
        $this->assertFalse(RateCalendar::make()->state()['fresh'], 'the calendar should start stale');

        (new RunPostSyncPasses($connection->id))->handle();

        $state = RateCalendar::make()->state();

        $this->assertTrue($state['fresh'], 'the post-sync job should have rebuilt the calendar');
        $this->assertSame('2026-06-01', $state['from']);
        $this->assertGreaterThan(0, DB::table(RateCalendar::TABLE)->count());
    }

    #[Test]
    public function a_second_sync_that_brought_no_new_rates_does_not_rebuild_it(): void
    {
        [$connection] = $this->seedCompanies();

        $this->rate($connection->id);

        (new RunPostSyncPasses($connection->id))->handle();

        $before = DB::table('currency_rate_calendar_state')->first();

        $this->travel(5)->seconds();
        (new RunPostSyncPasses($connection->id))->handle();

        $after = DB::table('currency_rate_calendar_state')->first();

        // Rebuilding a five-year calendar takes seconds, and a sync that changed no rate has no
        // reason to pay for it. Freshness is read from the rate table, not from the clock.
        $this->assertEquals($before, $after);
    }
}
