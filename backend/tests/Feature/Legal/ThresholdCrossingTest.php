<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\ThresholdCrossing;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * When a monitored threshold is projected to be crossed — V4 §10, R10.13.
 *
 * Every test here is about one thing: **a window is not an accumulator**. A threshold is measured
 * over a window, and the shortcut — take today's total, add the projected monthly rate, divide the
 * headroom by it — is wrong for five of the six windows this platform supports. It is wrong in the
 * direction that matters, too: it crosses the limit early, which tells a business to register
 * before it must.
 *
 * The two tests that earn their place are `a_rolling_window_does_not_accumulate` and
 * `a_calendar_year_resets_and_does_not_carry_december_into_january`. Each is written so that the
 * naive implementation produces a specific, checkable wrong answer, and the assertion names it.
 *
 * The fold is tested directly on bucket maps rather than through a mirror, because the arithmetic
 * is the risk and rows would only obscure which month contributed what.
 */
final class ThresholdCrossingTest extends TestCase
{
    use RefreshDatabase;

    private const LIMIT = '375000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        [, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->reader = $this->userWithEverything([$this->companyId]);

        /*
         * The fiscal-period lookup reads `legal_entity_facts` through the entity scope rather than
         * around it, which is deliberate — it is the one answer to *whose facts may this caller
         * see*. So the entity needs a verified company link to be in scope at all, exactly as it
         * does in production, and these tests need a caller.
         */
        $this->actingAs($this->userWithEverything([$this->companyId]));
    }

    private int $companyId;

    private User $reader;

    /**
     * Puts the entity this test has created into the reader's scope, after it exists.
     *
     * Both contexts, in this order. The entity scope derives its ids from the selected companies,
     * so resolving it alone turns scoping ON with an empty set — which reaches less than not
     * resolving at all, and makes every fact read return nothing while looking like a missing
     * fact. `DerivedFiguresTest` keeps the same helper for the same reason.
     */
    private function inScope(): void
    {
        app(CompanyContext::class)->resolve($this->reader);
        app(LegalEntityContext::class)->resolve($this->reader);
    }

    private function entity(): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Crossing Fixture FZ-LLC',
            'country_code' => 'AE',
            'functional_currency' => 'KWD',
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'),
            'link_state' => 'verified',
            'verified_by' => $this->userWithEverything()->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        $this->inScope();

        return $entity;
    }

    /** @return array<string, string> */
    private function months(string $firstBucket, int $count, string $each): array
    {
        $out = [];
        $cursor = CarbonImmutable::createFromFormat('Y-m-d', $firstBucket.'-01');

        for ($i = 0; $i < $count; $i++) {
            $out[$cursor->format('Y-m')] = $each;
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $out;
    }

    #[Test]
    public function a_rolling_window_does_not_accumulate(): void
    {
        /*
         * Twelve measured months of 25,000 — a rolling total of 300,000 against a limit of
         * 375,000, so 75,000 of headroom — and a projection of 30,000 a month.
         *
         * The shortcut divides the headroom by the rate: 75,000 / 30,000 is 2.5, so it crosses in
         * the third projected month, March 2027, at a claimed 390,000.
         *
         * What actually happens is that each month a 25,000 LEAVES the window as a 30,000 enters
         * it, so the rolling total rises by 5,000 a month, not 30,000. Twelve months of that is
         * 360,000 — still under the limit. The correct answer is that it does not cross within the
         * year at all, and the shortcut is wrong by more than nine months.
         */
        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'rolling_12_months',
            self::LIMIT,
            $this->months('2026-01', 12, '25000'),
            $this->months('2027-01', 12, '30000'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertFalse($out['crosses'], 'A rolling window that sheds as much as it gains must not cross.');
        self::assertNull($out['bucket']);
        self::assertSame(12, $out['months_examined']);

        // The month the shortcut would have named, and what the window actually held there:
        // nine measured months of 25,000 still inside the window, plus three projected 30,000s.
        self::assertSame('315000', $out['window_totals']['2027-03']);
        self::assertNotSame('390000', $out['window_totals']['2027-03']);

        // And the rise is 5,000 a month — the difference between what enters and what leaves.
        self::assertSame('305000', $out['window_totals']['2027-01']);
        self::assertSame('310000', $out['window_totals']['2027-02']);

        // The last projected month is still under, which is why there is no date.
        self::assertSame('360000', $out['window_totals']['2027-12']);
    }

    #[Test]
    public function a_rolling_window_can_fall_while_every_projected_month_is_positive(): void
    {
        /*
         * The same 300,000 rolling total, but front-loaded: the three oldest months hold 60,000
         * each and the nine after them 13,333. A projection of 30,000 a month is higher than the
         * recent months and lower than the old ones, so as the 60,000s leave, the rolling total
         * FALLS — from 300,000 to 269,999 after the first month.
         *
         * An implementation that cannot represent a fall cannot be right about a rise.
         */
        $measured = $this->months('2026-01', 3, '60000') + $this->months('2026-04', 9, '13333');

        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'rolling_12_months',
            self::LIMIT,
            $measured,
            $this->months('2027-01', 6, '30000'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertFalse($out['crosses']);

        // 300,000 less the 60,000 that left, plus the 30,000 that entered.
        self::assertSame('269997', $out['window_totals']['2027-01']);
        self::assertTrue(
            (int) $out['window_totals']['2027-01'] < 299_997,
            'The rolling total must be allowed to fall.',
        );
    }

    #[Test]
    public function a_calendar_year_resets_and_does_not_carry_december_into_january(): void
    {
        /*
         * 300,000 recorded in the calendar year to December against a 375,000 limit, and a
         * projection of 30,000 a month.
         *
         * An accumulator carries the 300,000 into January, adds 30,000, reads 330,000, and crosses
         * in March. But a calendar year RESETS: January's window is January alone, and holds
         * 30,000. Twelve months of 30,000 is 360,000, so it does not cross in 2027 either — the
         * accumulator is wrong by more than a year.
         */
        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'calendar_year',
            self::LIMIT,
            $this->months('2026-01', 12, '25000'),
            $this->months('2027-01', 12, '30000'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertFalse($out['crosses']);
        self::assertSame('30000', $out['window_totals']['2027-01'], 'January must start again at its own month.');
        self::assertSame('90000', $out['window_totals']['2027-03']);
        self::assertSame('360000', $out['window_totals']['2027-12']);
    }

    #[Test]
    public function a_calendar_year_that_genuinely_reaches_the_limit_is_dated(): void
    {
        // 40,000 a month reaches 375,000 during the tenth month — 360,000 after nine, 400,000
        // after ten — so the answer is a date, and it is the tenth month and not the ninth.
        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'calendar_year',
            self::LIMIT,
            [],
            $this->months('2027-01', 12, '40000'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertTrue($out['crosses']);
        self::assertSame('2027-10', $out['bucket']);
        self::assertSame('2027-10-31', $out['not_after']);
        self::assertSame('400000', $out['at_figure']);
        self::assertSame(10, $out['months_examined']);
    }

    #[Test]
    public function the_limit_is_reached_at_the_boundary_and_not_one_unit_below(): void
    {
        // The same comparison `ThresholdPosition` makes. A month totalling exactly the limit
        // crosses; one a single unit below does not.
        // One entity, asked twice: a second fixture would be a second scope resolution, and the
        // thing under test is the comparison, not the fixture.
        $entity = $this->entity();

        $at = (new ThresholdCrossing)->fold(
            $entity, 'month', self::LIMIT, [], ['2027-01' => '375000'], CarbonImmutable::parse('2026-12-31'),
        );

        $under = (new ThresholdCrossing)->fold(
            $entity, 'month', self::LIMIT, [], ['2027-01' => '374999'], CarbonImmutable::parse('2026-12-31'),
        );

        self::assertTrue($at['crosses']);
        self::assertSame('2027-01', $at['bucket']);
        self::assertFalse($under['crosses']);
        self::assertNull($under['bucket']);
    }

    #[Test]
    public function a_gap_inside_a_future_window_stops_the_walk_rather_than_skipping_it(): void
    {
        /*
         * March is missing from both the measurements and the projection, and April's window —
         * a rolling year — contains March. So April's total is not known.
         *
         * The dangerous behaviour would be to skip March and report a crossing found in May as
         * the FIRST crossing, which asserts that the unknown month did not cross. The walk stops
         * instead, and publishes the months it did total so a reader can see how far it got.
         */
        $projected = $this->months('2027-01', 2, '200000') + $this->months('2027-04', 3, '200000');

        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'rolling_12_months',
            '10000000',
            $this->months('2026-01', 12, '1000'),
            $projected,
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertNull($out['crosses'], 'An unknown window must not be answered yes or no.');
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $out['unavailable_reason']);
        self::assertStringContainsString('2027-03', (string) $out['reason']);
        self::assertNotEmpty($out['reason_ar']);

        // The two months it could total are published; the third is not guessed.
        self::assertSame(2, $out['months_examined']);
        self::assertArrayHasKey('2027-02', $out['window_totals']);
        self::assertArrayNotHasKey('2027-04', $out['window_totals']);
    }

    #[Test]
    public function a_threshold_measured_since_inception_is_refused_rather_than_projected(): void
    {
        // Its total reaches back before the imported history, so there is no known figure for a
        // projection to be added to — and a crossing date on top of an unknown base has no basis.
        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'since_inception',
            self::LIMIT,
            $this->months('2026-01', 12, '25000'),
            $this->months('2027-01', 12, '30000'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertNull($out['crosses']);
        self::assertSame(Unavailable::BEFORE_COVERAGE, $out['unavailable_reason']);
        self::assertStringContainsString('imported history', (string) $out['reason']);
        self::assertNotEmpty($out['reason_ar']);
    }

    #[Test]
    public function nothing_projected_is_said_rather_than_shown_as_no_crossing(): void
    {
        $out = (new ThresholdCrossing)->fold(
            $this->entity(), 'rolling_12_months', self::LIMIT, $this->months('2026-01', 12, '25000'), [], CarbonImmutable::parse('2026-12-31'),
        );

        self::assertNull($out['crosses'], 'No projection is not the same answer as "it does not cross".');
        self::assertSame(Unavailable::INSUFFICIENT_HISTORY, $out['unavailable_reason']);
        self::assertNotEmpty($out['reason_ar']);
    }

    #[Test]
    public function not_crossing_within_the_horizon_says_so_and_claims_nothing_beyond_it(): void
    {
        $out = (new ThresholdCrossing)->fold(
            $this->entity(), 'month', self::LIMIT, [], $this->months('2027-01', 4, '1000'), CarbonImmutable::parse('2026-12-31'),
        );

        self::assertFalse($out['crosses']);
        self::assertSame(4, $out['months_examined']);
        self::assertStringContainsString('within the months projected (4)', (string) $out['reason']);

        // The sentence that keeps a bounded answer from reading as an unbounded one.
        self::assertStringContainsString('not a statement about any month after', (string) $out['reason']);
    }

    #[Test]
    public function a_measured_month_is_preferred_to_a_projected_one_for_the_same_month(): void
    {
        // Where a window reaches back into history, the recorded figure is what happened. A
        // projection for a month already measured is a method's guess about a settled fact.
        $out = (new ThresholdCrossing)->fold(
            $this->entity(),
            'month',
            '10000000',
            ['2027-01' => '1000'],
            ['2027-01' => '999000', '2027-02' => '2000'],
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertSame('1000', $out['window_totals']['2027-01']);
    }

    #[Test]
    public function a_fiscal_year_that_does_not_begin_on_the_first_is_refused_rather_than_folded(): void
    {
        /*
         * A business whose fiscal year starts on 15 April has a window this fold cannot place: it
         * counts in whole months, and summing April whole would put the first fortnight's trading
         * inside a year that legally excludes it — moving the crossing date by up to a month.
         *
         * The honest answer is to say so. A date computed against a window the entity's own
         * accounts do not have is the thing `fiscalYearStart()` already refuses for an entity that
         * records no period at all, and a recorded-but-unfoldable one is the same problem.
         */
        $entity = $this->entity();

        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::FISCAL_PERIOD,
            'value' => ['start_month' => 4, 'start_day' => 15],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2020-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->userWithEverything()->id,
        ]);

        $out = (new ThresholdCrossing)->fold(
            $entity,
            'fiscal_year',
            self::LIMIT,
            $this->months('2026-01', 12, '25000'),
            $this->months('2027-01', 12, '30000'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertNull($out['crosses'], 'A window that cannot be placed must not be answered.');
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $out['unavailable_reason']);
        self::assertStringContainsString('day 15', (string) $out['reason']);
        self::assertStringContainsString('15', (string) $out['reason_ar']);
    }

    #[Test]
    public function a_fiscal_year_that_begins_on_the_first_is_folded_normally(): void
    {
        // The guard is about month alignment, not about fiscal years. One starting on 1 April
        // folds like any other window, so that the refusal above cannot be mistaken for a refusal
        // of fiscal years in general.
        $entity = $this->entity();

        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::FISCAL_PERIOD,
            'value' => ['start_month' => 4, 'start_day' => 1],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2020-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->userWithEverything()->id,
        ]);

        $out = (new ThresholdCrossing)->fold(
            $entity,
            'fiscal_year',
            self::LIMIT,
            [],
            $this->months('2027-04', 12, '40000'),
            CarbonImmutable::parse('2027-03-31'),
        );

        // The fiscal year runs April to March, so the tenth month of it is January, by which point
        // 400,000 has been recorded against a 375,000 limit.
        self::assertTrue($out['crosses']);
        self::assertSame('2028-01', $out['bucket']);
        self::assertSame('400000', $out['at_figure']);
    }

    #[Test]
    public function a_horizon_longer_than_the_ceiling_is_cut_to_it(): void
    {
        // A projection is not evidence indefinitely. Whatever is handed in, no more than three
        // years of it is walked, so a caller cannot ask for a date forty years out.
        $out = (new ThresholdCrossing)->fold(
            $this->entity(), 'month', self::LIMIT, [], $this->months('2027-01', 60, '1000'), CarbonImmutable::parse('2026-12-31'),
        );

        self::assertFalse($out['crosses']);
        self::assertSame(ThresholdCrossing::MAX_HORIZON, $out['months_examined']);
    }
}
