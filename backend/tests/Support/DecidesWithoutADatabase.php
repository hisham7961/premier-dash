<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Jurisdiction;
use App\Models\LegalHoliday;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What decides about the law is asked here with everything handed to it, and a query fails the test.
 *
 * A class that went to look something up for itself would answer otherwise on another day, and a test
 * that let it would not notice.
 *
 * The place, its days off and its rules are made up in memory, and no country has them. They are
 * filled with `forceFill()`: a new model given its values otherwise asks the database for its columns.
 */
trait DecidesWithoutADatabase
{
    protected function setUpDecidesWithoutADatabase(): void
    {
        // No account has been read, so a currency has the places the configuration gives it.
        CurrencyPrecision::flush();
        Cache::put('currency_precision_map', []);

        DB::connection()->beforeExecuting(static function (string $query): void {
            self::fail('Decided with the help of the database: '.$query);
        });
    }

    protected function tearDownDecidesWithoutADatabase(): void
    {
        // It is kept between tests, and the next one may have an account to read.
        CurrencyPrecision::flush();
    }

    /**
     * A place with nothing above it.
     *
     * @param  list<int>|null  $weekend  the days of the week, Monday being 1, or null where nobody recorded them
     */
    private static function inventedPlace(?array $weekend = [6, 7]): Jurisdiction
    {
        return (new Jurisdiction)->forceFill(['id' => 1, 'weekend_days' => $weekend])->setRelation('parent', null);
    }

    /**
     * The holidays of 2026 in that place, as somebody wrote them down.
     *
     * `WorkingDays` reads a year of a place once and keeps it. This is put where it keeps it.
     *
     * @param  list<string>  $holidays
     * @param  bool  $isWhole  whether whoever wrote them down said that these are all of them
     */
    private static function daysOffOf2026(array $holidays = [], bool $isWhole = true): WorkingDays
    {
        $read = [];

        foreach ($holidays as $on) {
            $read[$on] = (new LegalHoliday)->forceFill(['observed_on' => $on]);
        }

        $days = new WorkingDays;

        (function () use ($read, $isWhole): void {
            $this->years = ['1:2026' => ['complete' => $isWhole, 'days' => $read]];
        })->call($days);

        return $days;
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @param  list<array<string, mixed>>  $cases
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     */
    private static function inventedRule(string $kind, array $outcome, array $cases = [], array $expression = ['always' => true], array $inputs = []): LegalRuleVersion
    {
        return (new LegalRuleVersion)
            ->forceFill(['expression' => $expression, 'inputs' => $inputs, 'outcome' => $outcome, 'cases' => $cases])
            ->setRelation('rule', (new LegalRule)->forceFill(['kind' => $kind]));
    }
}
