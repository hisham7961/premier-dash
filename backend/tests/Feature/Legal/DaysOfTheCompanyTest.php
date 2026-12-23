<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Closing\BookClock;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Http\Controllers\Api\V1\Legal\LegalCrossingController;
use App\Models\ClosingPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

final class DaysOfTheCompanyTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    /** Half past midnight on 1 December for the business, and still the afternoon of 30 November where the entity is. */
    #[Test]
    public function a_month_that_still_runs_where_the_entity_is_cannot_be_signed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:30:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $place = $this->placeOnTheMap('ZZ', 'ZZ');
        $place->forceFill(['timezone' => 'America/Los_Angeles'])->save();
        $this->entityOf($company, ['country_code' => 'ZZ', 'jurisdiction_id' => $place->id]);
        $owner = $this->userWith([], [], true);
        app(CompanyContext::class)->resolve($owner);

        [$period, $problems] = app(ClosingWorkspace::class)->open($company, ClosingScope::MONTH, CarbonImmutable::parse('2026-11-15'), $owner);
        self::assertSame([], $problems);
        self::assertInstanceOf(ClosingPeriod::class, $period);

        self::assertContains('period_not_over', array_column(app(ClosingReadiness::class)->for($period)['holding_the_close'], 'reason'));

        // A little later the day is over there too: eight hours after midnight in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:30:00', 'UTC'));
        self::assertNotContains('period_not_over', array_column(app(ClosingReadiness::class)->for($period)['holding_the_close'], 'reason'));
        self::assertSame('2026-12-01T08:00:00+00:00', BookClock::endOf($period->book(), '2026-11-30')->toIso8601String());
    }

    #[Test]
    public function the_year_that_ends_on_a_leap_day_begins_on_the_first_of_march(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        [$from] = LegalCrossingController::period($this->entityOf($company), ['to' => '2028-02-29']);

        self::assertSame('2027-03-01', $from->toDateString());
    }
}
