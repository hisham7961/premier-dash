<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * When a monitored threshold is projected to be crossed — V4 §10, R10.13.
 *
 * The window arithmetic is `ThresholdCrossingTest`'s and the series is `DerivedFiguresTest`'s.
 * This is about the three-module composition the route performs — series from `DerivedFigures`,
 * projection from `ForecastEngine`, fold from `ThresholdCrossing` — and about the two things §10
 * qualifies the forecast with: **appropriate assumptions and coverage**, both of which have to be
 * on the wire or the qualification is decoration.
 *
 * The crossing month is deliberately not asserted to an exact value. Which method the engine picks
 * is the engine's business and is tested where it lives; pinning it here would make this test fail
 * when the engine legitimately improves, and would be testing the wrong thing. What is asserted is
 * that a date comes back, that it is a month and not a day, and that the figure behind it genuinely
 * reaches the limit.
 */
final class ThresholdForecastApiTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    private Company $company;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->company = $company;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    #[Test]
    public function a_reader_without_finance_view_is_refused_the_whole_forecast(): void
    {
        $entity = $this->linkedEntity();
        $this->threshold('500000');

        /*
         * Refused whole, not served with the figures withheld. On the position screen a limit
         * without its figure still says what the law requires. A crossing DATE without the figure
         * behind it is this business's own turnover expressed as a date.
         */
        $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson($this->url($entity))
            ->assertForbidden();
    }

    #[Test]
    public function a_rising_history_is_projected_and_the_crossing_is_dated_to_a_month(): void
    {
        $entity = $this->linkedEntity();
        $this->risingHistory();
        $this->threshold('500000');

        $body = $this->getJson($this->url($entity))->assertOk()->json();

        $forecast = $body['data']['forecasts'][0];
        $crossing = $forecast['crossing'];

        self::assertTrue($forecast['projection']['available'], 'Two years of monthly history is enough to fit.');
        self::assertTrue($crossing['crosses'], 'A rising rolling-12 series that reaches 500,000 inside a year crosses.');

        // A month, not a day. A monthly history cannot locate a crossing inside a month, and a
        // `YYYY-MM` string is structurally incapable of being rendered as a statutory due date —
        // every real one in this platform is `YYYY-MM-DD`.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}$/', (string) $crossing['bucket']);

        // The figure behind the date genuinely reaches the limit, rather than the date being a
        // position in a loop that happened to terminate.
        self::assertGreaterThanOrEqual(500000.0, (float) $crossing['at_figure']);
        self::assertSame('500000', $crossing['limit']);
        self::assertSame('rolling_12_months', $crossing['window']);
    }

    #[Test]
    public function the_payload_says_it_is_an_estimate_and_publishes_what_it_rested_on(): void
    {
        $entity = $this->linkedEntity();
        $this->risingHistory();
        $this->threshold('500000');

        $body = $this->getJson($this->url($entity))->assertOk()->json();
        $forecast = $body['data']['forecasts'][0];

        self::assertTrue($body['meta']['is_estimate']);
        self::assertNotSame('', trim((string) $body['meta']['estimate_note']));

        // §10 qualifies the forecast with "appropriate assumptions and coverage". The assumptions
        // are the engine's method and its caveat; the coverage is how many months were actually
        // measured. A date published without both meets half the requirement.
        self::assertNotSame('', trim((string) $forecast['projection']['methodology']));
        self::assertNotSame('', trim((string) $forecast['projection']['caveat']));
        self::assertArrayHasKey('accuracy', $forecast['projection']);

        $coverage = $forecast['coverage'];
        /*
         * Every month in the span is measured, including the thirteen before the first sale.
         * A month wholly inside what the mirror has imported, with no rows in it, is a real zero
         * — the business genuinely did not trade — and counting it as a gap would refuse a
         * forecast for every business with a quiet first year. A month the backfill has not
         * reached is the opposite and is counted in `months_not_imported`, which is what
         * distinguishes "nothing happened" from "nobody has looked".
         */
        self::assertSame(36, $coverage['months_in_span']);
        self::assertSame(36, $coverage['months_measured']);
        self::assertSame(0, $coverage['months_not_imported']);
        self::assertNull($coverage['imported_from'], 'This fixture backfills nothing, so there is no floor.');
        self::assertSame(1, $coverage['companies_counted']);
        self::assertSame(0, $coverage['companies_excluded_unverified']);
        self::assertSame('KWD', $coverage['currency']);

        // The series the projection was fitted to travels with the date, so a reader can see the
        // shape rather than taking the month on trust.
        self::assertNotEmpty($forecast['series']);
    }

    #[Test]
    public function too_little_history_carries_the_engine_own_refusal_rather_than_a_bare_no(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('20000.000', months: 1);
        $this->threshold('500000');

        $body = $this->getJson($this->url($entity))->assertOk()->json();
        $forecast = $body['data']['forecasts'][0];

        self::assertFalse($forecast['projection']['available']);
        self::assertNull($forecast['crossing']);

        // The engine knows how many observations the method needed and how many it had, and that
        // sentence is more use than a bare refusal — the same reasoning the reorder engine applies.
        self::assertGreaterThan(
            $forecast['projection']['observations_available'],
            $forecast['projection']['observations_needed'],
        );
        self::assertNotSame('', trim((string) $forecast['reason']));
        self::assertNotSame('', trim((string) $forecast['reason_ar']));
    }

    #[Test]
    public function a_limit_already_reached_is_given_a_trajectory_and_not_a_date(): void
    {
        $entity = $this->linkedEntity();
        $this->risingHistory();
        $this->threshold('375000');

        $body = $this->getJson($this->url($entity))->assertOk()->json();
        $forecast = $body['data']['forecasts'][0];

        self::assertTrue($forecast['already_crossed']);

        /*
         * No date — a date for an event that has happened is a contradiction, and the fold would
         * put it at the first projected month, which is true and useless.
         *
         * But the projection is still run and the window totals published, because a rolling
         * twelve months drops a month as it gains one: a business over its limit today, with
         * heavy months about to leave the window, can be well under within five. Refusing the
         * whole payload here would withhold the one fact a projection can add for a business that
         * is already over.
         */
        self::assertNull($forecast['crossing']);
        self::assertNotNull($forecast['projection']);
        self::assertNotEmpty($forecast['window_totals']);
        self::assertArrayHasKey('still_rising_at_horizon', $forecast);
        self::assertNotSame('', trim((string) $forecast['reason']));
    }

    #[Test]
    public function a_limit_already_reached_on_a_window_that_cannot_fall_gets_no_projection_at_all(): void
    {
        $entity = $this->linkedEntity();

        // `since_inception` is placed from the entity's own formation date and is refused without
        // one, so the window needs a date before it can be crossed at all.
        $entity->forceFill(['formation_date' => now()->subYears(3)->toDateString()])->save();
        $this->risingHistory();
        $this->threshold('375000', window: 'since_inception');

        $body = $this->getJson($this->url($entity))->assertOk()->json();
        $forecast = $body['data']['forecasts'][0];

        // `since_inception` only ever accumulates, so over is over for good. Here the refusal is
        // the honest answer and a trajectory would imply a recovery the window cannot have.
        self::assertNull($forecast['projection']);
        self::assertNull($forecast['crossing']);
        self::assertStringContainsString('already', (string) $forecast['reason']);
    }

    #[Test]
    public function a_month_before_the_entity_existed_is_not_counted_as_a_month_it_sold_nothing(): void
    {
        $entity = $this->linkedEntity();
        $entity->forceFill(['formation_date' => $this->monthBack(11)->toDateString()])->save();
        $this->risingHistory();
        $this->threshold('500000');

        $coverage = $this->getJson($this->url($entity))->assertOk()->json('data.forecasts.0.coverage');

        /*
         * The span is the 36 complete months ending last month; the entity was formed at the start
         * of the eleventh month back, so eleven of those months are its own and the other 25
         * precede it. Left in as measured noughts those 25 would flatten any trend fitted through
         * them — a company's incorporation read as a recovery from a slump, which is the
         * unimported-year error arriving from the other end.
         */
        self::assertSame(36, $coverage['months_in_span']);
        self::assertSame(25, $coverage['months_before_formation']);
        self::assertSame(11, $coverage['months_measured']);
        self::assertSame(
            $this->monthBack(11)->toDateString(),
            $coverage['formation_date'],
        );
    }

    #[Test]
    public function an_empty_month_inside_coverage_is_read_as_a_nought_and_counted(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('20000.000', months: 2);
        $this->sale('20000.000', months: 1);
        $this->threshold('500000');

        $coverage = $this->getJson($this->url($entity))->assertOk()->json('data.forecasts.0.coverage');

        /*
         * Thirty-four of the thirty-six months hold no rows. Nothing in `sync_checkpoints` can say
         * whether those are months the business did not trade or months whose rows never arrived —
         * a backfill that walked past a month and failed a batch leaves exactly this hole, and the
         * commercial-line guard can empty a month too. Refusing on any empty month would refuse
         * every business with a quiet season; reading them as noughts silently would present the
         * ambiguity as a measurement. So: read as noughts, and counted.
         */
        self::assertSame(36, $coverage['months_measured']);
        self::assertSame(34, $coverage['months_with_no_rows']);
        self::assertSame(0, $coverage['months_not_imported']);
    }

    /** None of these sales carries a tax, so how much of them is taxable is not known for any month. */
    #[Test]
    public function a_figure_with_no_history_to_read_says_so_and_still_states_what_it_rested_on(): void
    {
        $entity = $this->linkedEntity();
        $entity->forceFill(['formation_date' => '2020-02-01'])->save();
        $this->risingHistory();
        $this->threshold('500000', measures: DerivedFigure::TAXABLE_TURNOVER);

        $forecast = $this->getJson($this->url($entity))->assertOk()->json('data.forecasts.0');

        self::assertSame([null, null, null], [$forecast['projection'], $forecast['series'], $forecast['crossing']]);
        self::assertSame(__('legal.threshold_forecast_has_no_series', [], 'en'), $forecast['reason']);
        self::assertSame(__('legal.threshold_forecast_has_no_series', [], 'ar'), $forecast['reason_ar']);
        self::assertSame(['2020-02-01', 0, 1], [
            $forecast['coverage']['formation_date'], $forecast['coverage']['months_measured'], $forecast['coverage']['companies_counted'],
        ]);
    }

    #[Test]
    public function the_horizon_is_bounded_and_a_longer_one_is_refused_rather_than_honoured(): void
    {
        $entity = $this->linkedEntity();
        $this->risingHistory();
        $this->threshold('500000');

        // 24 months is the published ceiling. A caller asking for ten years is asking for a line
        // drawn far past anything the history can support, and the validator says no rather than
        // the engine quietly truncating.
        $this->getJson($this->url($entity).'?horizon=120')->assertStatus(422);

        $body = $this->getJson($this->url($entity).'?horizon=6')->assertOk()->json();
        self::assertSame(6, $body['data']['horizon_months']);
    }

    #[Test]
    public function the_history_ends_at_the_last_complete_month(): void
    {
        $entity = $this->linkedEntity();
        $this->risingHistory();
        $this->threshold('500000');

        $body = $this->getJson($this->url($entity))->assertOk()->json();

        /*
         * The current month is part-traded. A part-month at the end of a series is a dip the
         * business never had, and a trend fitted through it drags every projected month down.
         */
        $today = app(EntityClock::class)->today($entity);
        self::assertSame($today->startOfMonth()->subDay()->toDateString(), $body['data']['history_to']);
        self::assertSame($today->toDateString(), $body['data']['as_of']);
    }

    // ------------------------------------------------------------------ fixture

    /** In February a look of twelve months ends in January, where a count that starts anew each year is small again. */
    #[Test]
    public function a_longer_look_is_not_called_useless_where_it_finds_the_limit(): void
    {
        $this->travelTo('2026-02-10 09:00:00');
        $entity = $this->linkedEntity();
        $this->risingHistory();
        $this->threshold('700000', 'calendar_year');

        $year = $this->getJson($this->url($entity))->assertOk()->json('data.forecasts.0.crossing');
        $longer = $this->getJson($this->url($entity).'?horizon=24')->assertOk()->json('data.forecasts.0.crossing');

        self::assertFalse($year['crosses']);
        self::assertTrue($longer['crosses'], 'The longer look finds the month.');
        self::assertStringNotContainsString('asking for a longer one would not reach this limit', (string) $year['reason']);
    }

    private function url(LegalEntity $entity): string
    {
        return '/api/v1/legal/entities/'.$entity->id.'/thresholds/forecast';
    }

    /** Twenty-three complete months, rising by a thousand each, ending last month. */
    private function risingHistory(): void
    {
        for ($i = 23; $i >= 1; $i--) {
            $this->sale((string) (20000 + (23 - $i) * 1000).'.000', months: $i);
        }
    }

    private function sale(string $base, int $months): void
    {
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'out_invoice',
            base: $base,
            tax: null,
            // Mid-month, so the month a row lands in cannot depend on the day the suite runs.
            date: $this->monthBack($months)->addDays(14)->toDateString(),
        );
    }

    /** The month that lies so many months back where the company keeps its day: for some hours another one than the server's. */
    private function monthBack(int $months): CarbonImmutable
    {
        return app(EntityClock::class)->today(LegalEntity::query()->withoutLegalEntityScope()->firstOrFail())->startOfMonth()->subMonthsNoOverflow($months);
    }

    private function threshold(string $amount, string $window = 'rolling_12_months', string $measures = DerivedFigure::TURNOVER): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            [
                'amount' => $amount,
                'unit' => 'currency:KWD',
                'measured_over' => $window,
                'measures' => $measures,
            ],
            key: 'vat.registration',
            packCode: 'AE.vat',
            effectiveFrom: now()->subYears(4)->toDateString(),
        );
    }

    private function linkedEntity(): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Forecast Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]));

        return $entity;
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions): User
    {
        return $this->userWith($permissions, [(int) $this->company->id]);
    }
}
