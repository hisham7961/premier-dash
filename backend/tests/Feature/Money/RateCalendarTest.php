<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\RateCalendar;
use App\Domain\Sync\PostSyncPasses;
use App\Models\CurrencyRate;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConversionCorpus;
use Tests\TestCase;

/**
 * The calendar is a transcript of the converter's rate policy, and this suite is what makes
 * "transcript" a verifiable claim rather than a description.
 *
 * Every row is checked against the converter it was built from, for the same key, with no
 * sampling: a calendar that is right on the days somebody thought to check is not a calendar
 * a figure can be converted with.
 */
final class RateCalendarTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    /** @var array{first: int, second: int} */
    private array $companies;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companies = ['first' => $first->id, 'second' => $second->id];

        ConversionCorpus::seed($connection->id, $this->companies);
    }

    #[Test]
    public function every_row_it_builds_is_the_rate_the_converter_would_have_used(): void
    {
        $built = RateCalendar::make()->rebuild();

        self::assertGreaterThan(0, $built['rows'], 'the calendar built nothing from a seeded rate table');

        $converter = CurrencyConverter::make();
        $checked = 0;
        $disagreements = [];

        foreach (DB::table(RateCalendar::TABLE)->orderBy('rate_date')->cursor() as $row) {
            $expected = $converter->rateOn(
                (string) $row->currency_code,
                (string) $row->base_currency_code,
                CarbonImmutable::parse((string) $row->rate_date),
                (int) $row->company_key === RateCalendar::NO_COMPANY ? null : (int) $row->company_key,
            );

            $stored = $row->rate === null ? null : rtrim(rtrim((string) $row->rate, '0'), '.');
            $wanted = $expected === null ? null : rtrim(rtrim((string) $expected->toScale(12), '0'), '.');

            if ($stored !== $wanted) {
                $disagreements[] = sprintf(
                    '%s/%s company %s on %s: calendar %s, converter %s',
                    $row->currency_code, $row->base_currency_code, $row->company_key,
                    $row->rate_date, $stored ?? 'null', $wanted ?? 'null',
                );
            }

            $checked++;
        }

        self::assertSame([], array_slice($disagreements, 0, 10),
            count($disagreements).' of '.$checked.' calendar rows disagree with the converter');
        self::assertSame($built['rows'], $checked, 'rows reported built and rows present differ');
    }

    #[Test]
    public function a_day_the_converter_refuses_is_stored_as_a_null_rate_not_left_out(): void
    {
        RateCalendar::make()->rebuild();

        // The euro is published once, on 2025-01-01. The 31-day window makes 2025-02-01 the last
        // day it governs, so the calendar must hold a rate there and a null the day after — not
        // nothing, which a join cannot tell from an unbuilt calendar.
        $governed = DB::table(RateCalendar::TABLE)->where([
            'company_key' => $this->companies['first'], 'base_currency_code' => 'KWD',
            'currency_code' => 'EUR', 'rate_date' => '2025-02-01',
        ])->first();

        $lapsed = DB::table(RateCalendar::TABLE)->where([
            'company_key' => $this->companies['first'], 'base_currency_code' => 'KWD',
            'currency_code' => 'EUR', 'rate_date' => '2025-02-02',
        ])->first();

        self::assertNotNull($governed, 'no calendar row on the last day the euro rate governs');
        self::assertNotNull($lapsed, 'the day after the window is missing, not null');
        self::assertSame('3.000000000000', (string) $governed->rate);
        self::assertNull($lapsed->rate, 'a lapsed rate must be a null row, not an absent one');
    }

    #[Test]
    public function an_invalid_rate_is_stored_as_null_rather_than_divided_by(): void
    {
        RateCalendar::make()->rebuild();

        foreach (['JOD', 'BHD'] as $currency) {
            $row = DB::table(RateCalendar::TABLE)->where([
                'company_key' => $this->companies['first'], 'base_currency_code' => 'KWD',
                'currency_code' => $currency, 'rate_date' => '2025-03-15',
            ])->first();

            self::assertNotNull($row, "{$currency} has no calendar row at all");
            self::assertNull($row->rate, "{$currency}'s zero or negative rate reached the calendar");
        }
    }

    #[Test]
    public function the_company_that_keeps_its_own_rate_gets_its_own_rate(): void
    {
        RateCalendar::make()->rebuild();

        $own = DB::table(RateCalendar::TABLE)->where([
            'company_key' => $this->companies['first'], 'base_currency_code' => 'KWD',
            'currency_code' => 'USD', 'rate_date' => '2025-03-15',
        ])->value('rate');

        $shared = DB::table(RateCalendar::TABLE)->where([
            'company_key' => RateCalendar::NO_COMPANY, 'base_currency_code' => 'KWD',
            'currency_code' => 'USD', 'rate_date' => '2025-03-15',
        ])->value('rate');

        self::assertSame('3.300000000000', (string) $own);
        self::assertSame('3.250000000000', (string) $shared,
            'the shared series must survive the company one, not be overwritten by it');
    }

    #[Test]
    public function a_currency_that_is_its_own_base_is_recorded_as_one(): void
    {
        RateCalendar::make()->rebuild();

        $identity = DB::table(RateCalendar::TABLE)->where([
            'company_key' => $this->companies['first'], 'base_currency_code' => 'KWD',
            'currency_code' => 'KWD', 'rate_date' => '2025-03-15',
        ])->value('rate');

        self::assertSame('1.000000000000', (string) $identity,
            'without an identity row the join finds nothing for an amount already in the base');
    }

    #[Test]
    public function a_new_rate_makes_the_calendar_stale(): void
    {
        $calendar = RateCalendar::make();
        $calendar->rebuild();

        self::assertTrue($calendar->isFresh(), 'a calendar is not fresh immediately after building it');

        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => 'SAR',
            'company_id' => null,
            'base_currency_code' => 'KWD',
            'rate_date' => '2025-08-01',
            'rate' => '13.000000000000',
            'inverse_rate' => '0.076923076923',
            'source' => 'test',
        ]);

        // A fresh reader, because the state is memoised for the life of an instance the way the
        // converter memoises a lookup.
        self::assertFalse(RateCalendar::make()->isFresh(),
            'a rate synced after the calendar was built left it reporting itself as current');
    }

    #[Test]
    public function a_calendar_that_was_never_built_is_not_fresh(): void
    {
        self::assertFalse(RateCalendar::make()->isFresh());
    }

    #[Test]
    public function the_post_sync_pass_builds_the_calendar_and_leaves_a_fresh_one_alone(): void
    {
        $connection = OdooConnection::query()->findOrFail($this->connectionId);
        $passes = new PostSyncPasses($connection);

        $built = $passes->rebuildRateCalendar();

        self::assertGreaterThan(0, $built, 'the post-sync pass built no calendar rows');
        self::assertTrue(RateCalendar::make()->isFresh());

        // Rebuilding an unchanged calendar would be pure cost on every sync cycle.
        self::assertSame(0, $passes->rebuildRateCalendar());

        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'company_id' => null,
            'currency_code' => 'SAR',
            'base_currency_code' => 'KWD',
            'rate_date' => '2025-08-01',
            'rate' => '12.750000000000',
            'inverse_rate' => '0.078431372549',
        ]);

        // A new rate changes which rate applies on every later day, so the next cycle rebuilds.
        self::assertGreaterThan(0, (new PostSyncPasses($connection))->rebuildRateCalendar());
    }

    #[Test]
    public function a_changed_tolerance_window_makes_the_calendar_stale(): void
    {
        RateCalendar::make()->rebuild();

        // The window decides which days have a rate at all, so a calendar built under one window
        // is a wrong answer under another.
        config(['premier.fx_rate_tolerance_days' => 7]);

        self::assertFalse(RateCalendar::make()->isFresh());
    }

    /**
     * The freshness check is the price of the fast path, and it must stay a fixed price.
     *
     * Deciding whether the calendar still describes the rate table costs two statements: one
     * read of the state row, and one `count(*) / max(id) / max(updated_at)` over
     * `currency_rates`. The second is linear in the size of that table — measured on this
     * machine at 0.05 ms over 160 rows and 11.7 ms over 200,000 — so how many times it runs per
     * request is the whole question.
     *
     * Two things keep it at one: `RateCalendar` is bound with `$this->app->scoped()`, so a
     * request or a queue job resolves one instance, and `state()` memoises on that instance.
     * Either one quietly becoming `bind()` or being dropped would turn a fixed cost into a cost
     * per converting query, and nothing would fail — the figures would be identical and the
     * dashboard merely slower, which is the kind of regression that survives for months.
     */
    #[Test]
    public function the_freshness_check_costs_two_statements_however_often_it_is_asked(): void
    {
        RateCalendar::make()->rebuild();

        // Resolve through the container, as every caller in the application does.
        $calendar = app(RateCalendar::class);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $calendar->isFresh();
        $calendar->isFresh();
        app(RateCalendar::class)->isFresh();
        app(RateCalendar::class)->state();

        $asked = array_map(
            static fn (array $query): string => $query['query'],
            DB::getQueryLog(),
        );

        DB::disableQueryLog();

        $probes = array_filter($asked, static fn (string $q): bool => str_contains($q, 'currency_rates'));
        $stateReads = array_filter($asked, static fn (string $q): bool => str_contains($q, 'currency_rate_calendar_state'));

        self::assertCount(1, $probes, 'the rate-table fingerprint was computed more than once in one request');
        self::assertCount(1, $stateReads, 'the calendar state row was read more than once in one request');
        self::assertCount(2, $asked, "four questions asked more than two statements:\n".implode("\n", $asked));
    }

    /** Four resolutions, one instance: the binding is `scoped`, not `bind`. */
    #[Test]
    public function the_container_hands_out_one_calendar_for_the_life_of_a_request(): void
    {
        self::assertSame(app(RateCalendar::class), app(RateCalendar::class));
    }
}
