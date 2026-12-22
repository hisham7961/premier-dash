<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Forecast\LegalCostOutlook;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\Modules\Cost\LegalCostLedger;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesARisk;
use Tests\TestCase;

/**
 * §4's last two figures: critical legal risks (R4.10) and the legal cost outlook (R4.18).
 *
 * **R4.18** is the harder of the two and the acceptance text says why: *"a test asserts the two are
 * not summed into one published total"*. A blended figure is not a rounding problem — it tells the
 * owner that money already gone and money that might be spent are the same kind of fact, and it is
 * the figure somebody would quote in a board pack. So the separation is asserted three ways: the
 * keys are distinct, no key holds a total, and the forecast arrives as `estimated` with its own
 * basis and horizon while the recorded figures arrive as `ok`.
 *
 * **R4.10** turns on one sentence: *"a modelled risk never appears inside the confirmed count"*.
 * There are three populations, not two — confirmed, modelled, and what a model put forward — and
 * the third is in neither of the first two.
 *
 * Every figure, amount and reference below is synthetic. The repository is public.
 */
final class LegalCostAndCriticalRiskTest extends TestCase
{
    use ClosesARisk;
    use RefreshDatabase;

    private ?int $citedVersion = null;

    // -----------------------------------------------------------------------------------
    // R4.18 — the recorded figures
    // -----------------------------------------------------------------------------------

    #[Test]
    public function incurred_and_committed_are_two_figures_and_the_ledger_offers_no_total(): void
    {
        $entity = $this->entity();

        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: '2026-11-10');
        $this->cost($entity, LegalCostVocabulary::COMMITTED, '4500.000000', dueOn: '2027-02-01');

        $recorded = app(LegalCostLedger::class)->recorded(
            'KWD',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2027-12-31'),
        );

        self::assertSame(
            ['currency', 'from', 'to', 'incurred', 'committed'],
            array_keys($recorded),
            'A `total` key here is the whole failure R4.18 names.',
        );
        self::assertSame(Metric::OK, $recorded['incurred']->state);
        self::assertSame(Metric::OK, $recorded['committed']->state);
        self::assertSame('1200.000', $recorded['incurred']->value?->toResponseString());
        self::assertSame('4500.000', $recorded['committed']->value?->toResponseString());

        // And the class exposes no way to add them. A `total()` someone adds later is a code review
        // problem; a `total()` that was never there is a design that cannot drift.
        self::assertFalse(method_exists(LegalCostLedger::class, 'total'));
        self::assertNotContains(
            'forecast',
            LegalCostVocabulary::STATES,
            'A third state a recorded cost could be filed under would let a projection be stored as '
            .'though it were money.',
        );
    }

    #[Test]
    public function no_recorded_cost_is_unavailable_with_a_reason_and_never_a_total_of_nought(): void
    {
        // SUM() over no rows is zero in SQL, and zero on a screen reads as "this cost us nothing".
        $this->entity();

        $recorded = app(LegalCostLedger::class)->recorded(
            'KWD',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-12-31'),
        );

        foreach (['incurred' => 'spent', 'committed' => 'owed'] as $key => $word) {
            self::assertSame(Metric::UNAVAILABLE, $recorded[$key]->state, $key);
            self::assertNull($recorded[$key]->value, $key);
            self::assertSame(Unavailable::NO_ACTIVITY, $recorded[$key]->reason, $key);
            self::assertStringContainsString('not the same as nothing '.$word, (string) $recorded[$key]->detail);
        }
    }

    #[Test]
    public function a_committed_cost_is_read_from_the_date_it_falls_due_and_an_incurred_one_from_the_date_it_was_spent(): void
    {
        // The two figures answer different questions over the same window, so they read different
        // columns. Reading one column for both would put a commitment due next year inside this
        // year's spend.
        $entity = $this->entity();

        $this->cost($entity, LegalCostVocabulary::INCURRED, '1000.000000', incurredOn: '2026-06-15');
        $this->cost($entity, LegalCostVocabulary::COMMITTED, '2000.000000', dueOn: '2027-06-15');

        $thisYear = app(LegalCostLedger::class)->recorded(
            'KWD',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertSame('1000.000', $thisYear['incurred']->value?->toResponseString());
        self::assertSame(
            Metric::UNAVAILABLE,
            $thisYear['committed']->state,
            'A commitment falling due in 2027 was counted into the 2026 window.',
        );
    }

    #[Test]
    public function the_database_refuses_a_cost_that_is_both_spent_and_still_owed(): void
    {
        $entity = $this->entity();

        $this->expectException(QueryException::class);

        LegalCost::query()->create([
            'legal_entity_id' => $entity->id,
            'category' => LegalCostVocabulary::ADVISOR_FEE,
            'state' => LegalCostVocabulary::INCURRED,
            'amount' => '100.000000',
            'currency' => 'KWD',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'incurred_on' => '2026-06-15',
            'due_on' => '2026-07-15',
            'recorded_at' => now(),
        ]);
    }

    #[Test]
    public function the_database_refuses_an_incurred_cost_with_no_date_it_was_incurred_on(): void
    {
        $entity = $this->entity();

        $this->expectException(QueryException::class);

        LegalCost::query()->create([
            'legal_entity_id' => $entity->id,
            'category' => LegalCostVocabulary::ADVISOR_FEE,
            'state' => LegalCostVocabulary::INCURRED,
            'amount' => '100.000000',
            'currency' => 'KWD',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'recorded_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------------------------
    // R4.18 — the projection, which lives in another module on purpose
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_month_with_no_recorded_spend_is_absent_from_the_history_rather_than_nought(): void
    {
        // The engine reads a hole differently from a measured zero, and a history padded with
        // zeroes would make the projection trend towards nothing for the wrong reason.
        $entity = $this->entity();

        $this->cost($entity, LegalCostVocabulary::INCURRED, '300.000000', incurredOn: '2026-01-10');
        $this->cost($entity, LegalCostVocabulary::INCURRED, '300.000000', incurredOn: '2026-03-10');

        $history = app(LegalCostLedger::class)->monthlyIncurredHistory(
            'KWD',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertSame(['2026-01-01', '2026-03-01'], array_keys($history));
        self::assertArrayNotHasKey('2026-02-01', $history);
    }

    #[Test]
    public function too_short_a_history_is_unavailable_and_says_so_is_not_a_forecast_of_nothing(): void
    {
        $outlook = app(LegalCostOutlook::class);

        $metric = $outlook->project(['2026-01-01' => '100.000000'], 'KWD');

        self::assertSame(Metric::UNAVAILABLE, $metric->state);
        self::assertNull($metric->value);
        self::assertSame(Unavailable::INSUFFICIENT_HISTORY, $metric->reason);
        self::assertGreaterThan(
            (int) $metric->meta['observations_available'],
            (int) $metric->meta['observations_needed'],
        );
        self::assertStringContainsString('not a forecast of', (string) $metric->meta['this_is_not_zero']);
    }

    #[Test]
    public function a_projection_is_estimated_and_carries_its_method_horizon_and_basis(): void
    {
        // R4.18's own words: the estimated component arrives "with a basis sentence and horizon".
        $history = [];
        $value = 100;

        foreach (range(1, 12) as $month) {
            $history[sprintf('2026-%02d-01', $month)] = sprintf('%d.000000', $value);
            $value += 10;
        }

        $metric = app(LegalCostOutlook::class)->project($history, 'KWD', horizonMonths: 3);

        self::assertSame(Metric::ESTIMATED, $metric->state);
        self::assertNotNull($metric->value);
        self::assertSame('KWD', $metric->value?->jsonSerialize()['currency'] ?? null);
        self::assertSame(3, $metric->meta['horizon_months']);
        self::assertSame('month', $metric->meta['grain']);
        self::assertNotSame('', trim((string) $metric->basis));
        self::assertNotSame('', trim((string) $metric->basisAr));
        self::assertNotSame('', trim((string) $metric->meta['method']));
        self::assertCount(3, $metric->meta['points']);
        self::assertStringContainsString('not money owed', (string) $metric->meta['is_not_a_commitment']);
    }

    /** Real months are uneven, and what is worked out of them does not end after six decimals. */
    #[Test]
    public function an_uneven_history_is_projected_like_any_other(): void
    {
        $history = [];

        foreach (['2100', '2100', '2250', '2100', '2400', '2400', '2350', '2500', '2450', '2600'] as $month => $amount) {
            $history[sprintf('2026-%02d-01', $month + 1)] = $amount;
        }

        $metric = app(LegalCostOutlook::class)->project($history, 'AED', horizonMonths: 3);
        $months = array_map(static fn (array $point): BigDecimal => BigDecimal::of($point['value']), $metric->meta['points']);

        self::assertSame(Metric::ESTIMATED, $metric->state);
        self::assertCount(3, $months);
        self::assertEqualsWithDelta(
            BigDecimal::sum(...$months)->toFloat(),
            (float) $metric->value?->jsonSerialize()['amount'],
            // The figure is printed in fils.
            0.006,
            'the months do not add up to the figure above them',
        );
    }

    #[Test]
    public function every_method_tried_says_how_wrong_it_was_or_why_it_could_not_be_tried(): void
    {
        $history = [];

        foreach (range(0, 11) as $month) {
            $history[sprintf('2026-%02d-01', $month + 1)] = (string) (100 + 10 * $month);
        }

        // As a client reads it, and not as the objects behind it.
        $meta = json_decode(json_encode(app(LegalCostOutlook::class)->project($history, 'KWD')->meta), true);
        $tried = array_column($meta['methods_considered'], null, 'method');

        self::assertArrayHasKey($meta['method'], $tried, 'the method used is not among the ones tried');
        self::assertGreaterThan(1, count($tried));

        foreach ($tried as $method) {
            self::assertNotSame($method['label'], $method['label_ar']);
            self::assertTrue(
                $method['accuracy']['mae'] !== null || (filled($method['accuracy']['reason'] ?? null) && filled($method['accuracy']['reason_ar'] ?? null)),
                $method['method'].' was passed over without a word',
            );
        }

        $errors = array_filter(array_map(static fn (array $method): ?string => $method['accuracy']['mae'], $tried), filled(...));
        self::assertEqualsWithDelta((float) min($errors), (float) $tried[$meta['method']]['accuracy']['mae'], 0.000001, 'a method that did worse was used');
    }

    #[Test]
    public function a_projection_never_goes_below_nothing(): void
    {
        // Legal spend cannot be negative. A falling history extrapolated through zero would publish
        // a negative cost, which is not a smaller cost but a different claim altogether.
        $history = [];
        $value = 1200;

        foreach (range(1, 12) as $month) {
            $history[sprintf('2026-%02d-01', $month)] = sprintf('%d.000000', max($value, 0));
            $value -= 100;
        }

        $metric = app(LegalCostOutlook::class)->project($history, 'KWD', horizonMonths: 6);

        self::assertSame(Metric::ESTIMATED, $metric->state);

        foreach ($metric->meta['points'] as $point) {
            self::assertGreaterThanOrEqual(
                0.0,
                (float) $point['value'],
                'A projected legal cost below nought is not a cost.',
            );
        }
    }

    #[Test]
    public function a_horizon_of_nothing_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(LegalCostOutlook::class)->project(['2026-01-01' => '100.000000'], 'KWD', horizonMonths: 0);
    }

    #[Test]
    public function the_outlook_depends_on_nothing_in_the_legal_module(): void
    {
        /*
         * The structural half of R4.18. `ARCHITECTURE.md` §2 does not let Legal import Intelligence,
         * which is why the projection lives here — and this asserts the class did not reach back the
         * other way to get its inputs, which would have made the two figures computable in one place
         * again.
         */
        $source = (string) file_get_contents(
            base_path('app/Domain/Intelligence/Forecast/LegalCostOutlook.php'),
        );

        self::assertSame(
            0,
            preg_match('/^use\s+App\\\\Domain\\\\Legal\\\\/m', $source),
            'LegalCostOutlook imports from the Legal module.',
        );
    }

    // -----------------------------------------------------------------------------------
    // R4.18 — the three keys on the Control Tower
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_control_tower_publishes_three_keys_and_no_blended_one(): void
    {
        $entity = $this->entity();

        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: '2026-11-10');
        $this->cost($entity, LegalCostVocabulary::COMMITTED, '4500.000000', dueOn: '2027-01-15');

        $figures = app(ControlTower::class)->figures(
            CarbonImmutable::parse('2026-12-22T00:00:00Z'),
        )['figures'];

        self::assertArrayHasKey('legal_cost_incurred', $figures);
        self::assertArrayHasKey('legal_cost_committed', $figures);
        self::assertArrayHasKey('legal_cost_forecast', $figures);

        foreach (array_keys($figures) as $key) {
            self::assertStringNotContainsString(
                'legal_cost_total',
                $key,
                'A blended legal cost key appeared on the Control Tower.',
            );
        }

        self::assertSame('1200.000', $figures['legal_cost_incurred']->value?->toResponseString());
        self::assertSame('4500.000', $figures['legal_cost_committed']->value?->toResponseString());

        // The committed figure is not the incurred one plus anything, and vice versa. Stated as an
        // assertion rather than left to inspection, because "they happen to differ" is what a
        // blended implementation also looks like when one of the two is empty.
        self::assertNotSame(
            $figures['legal_cost_incurred']->value?->toResponseString(),
            $figures['legal_cost_committed']->value?->toResponseString(),
        );
    }

    #[Test]
    public function the_injected_projection_is_published_as_estimated_beside_the_recorded_figures(): void
    {
        $entity = $this->entity();
        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: '2026-11-10');

        $history = [];

        foreach (range(1, 12) as $month) {
            $history[sprintf('2026-%02d-01', $month)] = '500.000000';
        }

        $forecast = app(LegalCostOutlook::class)->project($history, 'KWD', horizonMonths: 3);

        $figures = app(ControlTower::class)->figures(
            CarbonImmutable::parse('2026-12-22T00:00:00Z'),
            legalCostForecast: $forecast,
        )['figures'];

        self::assertSame(Metric::ESTIMATED, $figures['legal_cost_forecast']->state);
        self::assertSame(Metric::OK, $figures['legal_cost_incurred']->state);
        self::assertSame(
            3,
            $figures['legal_cost_forecast']->meta['horizon_months'],
            'The horizon must survive the hand-off, or the reader sees a projection over no stated '
            .'period.',
        );
    }

    #[Test]
    public function with_costs_recorded_but_no_projection_asked_for_the_forecast_says_which_of_the_two_reasons_applies(): void
    {
        $entity = $this->entity();
        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: '2026-11-10');

        $figures = app(ControlTower::class)->figures(
            CarbonImmutable::parse('2026-12-22T00:00:00Z'),
        )['figures'];

        self::assertSame(Metric::UNAVAILABLE, $figures['legal_cost_forecast']->state);
        self::assertStringContainsString(
            'did not produce a projection',
            (string) $figures['legal_cost_forecast']->detail,
            'The two reasons are different facts: nothing to fit a line to, and nobody asked.',
        );
    }

    #[Test]
    public function all_three_keys_are_withheld_by_name_from_a_reader_without_the_exposure_permission(): void
    {
        $entity = $this->entity();
        $this->cost($entity, LegalCostVocabulary::INCURRED, '1200.000000', incurredOn: '2026-11-10');

        $figures = app(ControlTower::class)->figures(
            CarbonImmutable::parse('2026-12-22T00:00:00Z'),
            maySeeFinancialExposure: false,
        )['figures'];

        foreach (['legal_cost_incurred', 'legal_cost_committed', 'legal_cost_forecast'] as $key) {
            self::assertSame(Metric::UNAVAILABLE, $figures[$key]->state, $key);
            self::assertSame(Unavailable::NOT_PERMITTED, $figures[$key]->reason, $key);
            self::assertNull($figures[$key]->value, $key.' leaked an amount');
        }

        // The permission answer wins over the measurement state: a withheld figure must not also
        // disclose, by its reason, whether anything was recorded at all.
        self::assertSame(
            $figures['legal_cost_committed']->detail,
            $figures['legal_cost_incurred']->detail,
            'Two withheld figures with different sentences tell a reader which one has data.',
        );
    }

    #[Test]
    public function two_sets_of_books_in_different_currencies_are_unavailable_rather_than_blended(): void
    {
        // §32's isolation rule reaching the money: two legal entities that each state a currency,
        // and a different one, have no shared reporting currency. A figure that picked one would be
        // a number about neither set of books.
        [, $first, $second] = $this->seedCompanies();
        $jurisdiction = $this->jurisdiction();

        $kuwaiti = $this->linkedEntity($first, 'Kuwaiti Arm', $jurisdiction);
        $emirati = $this->linkedEntity($second, 'Emirati Arm', $jurisdiction);

        $this->scopeWithBoth($first, $second);

        $this->cost($kuwaiti, LegalCostVocabulary::INCURRED, '1000.000000', incurredOn: '2026-11-10', currency: 'KWD');
        $this->cost($emirati, LegalCostVocabulary::INCURRED, '1000.000000', incurredOn: '2026-11-10', currency: 'AED');

        $figures = app(ControlTower::class)->figures(
            CarbonImmutable::parse('2026-12-22T00:00:00Z'),
        )['figures'];

        self::assertSame(Metric::UNAVAILABLE, $figures['legal_cost_incurred']->state);
        self::assertNull($figures['legal_cost_incurred']->value);
        self::assertStringContainsString(
            'no single reporting currency',
            (string) $figures['legal_cost_incurred']->detail,
        );
    }

    #[Test]
    public function another_entitys_legal_cost_is_not_in_this_readers_figure(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $jurisdiction = $this->jurisdiction();

        $mine = $this->linkedEntity($first, 'Mine', $jurisdiction);
        $theirs = $this->linkedEntity($second, 'Theirs', $jurisdiction);
        unset($mine);

        $this->scopeWith($second);
        $this->cost($theirs, LegalCostVocabulary::INCURRED, '9999.000000', incurredOn: '2026-11-10', currency: 'AED');

        // The fixture is real under its own reader.
        self::assertSame(
            Metric::OK,
            app(LegalCostLedger::class)->recorded(
                'AED',
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-12-31'),
            )['incurred']->state,
        );

        $this->scopeWith($first);

        $recorded = app(LegalCostLedger::class)->recorded(
            'KWD',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-12-31'),
        );

        self::assertSame(
            Metric::UNAVAILABLE,
            $recorded['incurred']->state,
            'Another legal person\'s spend appeared in this reader\'s figure.',
        );
    }

    // -----------------------------------------------------------------------------------
    // R4.10 — critical legal risks
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_headline_count_holds_only_what_somebody_confirmed(): void
    {
        $entity = $this->entity();

        $confirmed = $this->confirmedCriticalRisk($entity);
        $this->criticalRisk($entity);

        $figure = app(ControlTower::class)->figures()['figures']['critical_legal_risks'];

        self::assertSame(Metric::OK, $figure->state);
        self::assertSame(1, $figure->value, 'A modelled risk was counted inside the confirmed figure.');
        self::assertSame(1, $figure->meta['confirmed']);
        self::assertSame(1, $figure->meta['modelled']);

        $confirmedIds = array_column($figure->meta['confirmed_risks'], 'id');
        $modelledIds = array_column($figure->meta['modelled_risks'], 'id');

        self::assertSame([(int) $confirmed->id], $confirmedIds);
        self::assertSame([], array_intersect($confirmedIds, $modelledIds));
        self::assertSame(
            [RiskVocabulary::POSSIBLE],
            array_values(array_unique(array_column($figure->meta['modelled_risks'], 'determination'))),
        );
    }

    #[Test]
    public function a_models_proposal_is_in_neither_count(): void
    {
        // §33. A proposal is not a finding, so it is neither confirmed nor modelled-by-the-platform
        // — it is a third population, and the figure names it rather than quietly dropping it.
        $entity = $this->entity();

        $this->criticalRisk($entity, ['provenance' => 'ai_proposed']);

        $figure = app(ControlTower::class)->figures()['figures']['critical_legal_risks'];

        self::assertSame(0, $figure->value);
        self::assertSame(0, $figure->meta['confirmed']);
        self::assertSame(0, $figure->meta['modelled']);
        self::assertSame(1, $figure->meta['ai_proposed']);
        self::assertSame([], $figure->meta['modelled_risks']);
    }

    #[Test]
    public function a_risk_whose_remediation_has_finished_is_not_an_open_exposure(): void
    {
        $entity = $this->entity();
        $risk = $this->confirmedCriticalRisk($entity);

        self::assertSame(1, app(ControlTower::class)->figures()['figures']['critical_legal_risks']->value);

        // Closed the way the schema insists on: a closure names who closed it, when, and the
        // approval it was closed on. Writing the state alone is refused, asserted below.
        LegalRisk::query()->withoutLegalEntityScope()->whereKey($risk->id)->update([
            'remediation_state' => RiskVocabulary::RESOLVED,
            'closed_by' => $this->reviewer()->id,
            'closed_at' => now(),
            'closure_approval_id' => $this->spentClosure((int) $entity->id, $this->reviewer()),
        ]);

        self::assertSame(0, app(ControlTower::class)->figures()['figures']['critical_legal_risks']->value);
    }

    #[Test]
    public function a_risk_cannot_be_closed_without_naming_who_closed_it(): void
    {
        // The reason the test above closes a risk the long way. An exposure that left the count
        // because somebody set a string is an exposure nobody is accountable for having closed.
        $entity = $this->entity();
        $risk = $this->confirmedCriticalRisk($entity);

        $this->expectException(QueryException::class);

        LegalRisk::query()->withoutLegalEntityScope()->whereKey($risk->id)
            ->update(['remediation_state' => RiskVocabulary::RESOLVED]);
    }

    #[Test]
    public function a_risk_below_critical_severity_is_not_in_the_figure(): void
    {
        // The figure is about one severity. Including high would make the count larger and the word
        // "critical" on the tile a lie.
        $entity = $this->entity();
        $this->criticalRisk($entity, ['severity' => RiskVocabulary::HIGH]);

        $figure = app(ControlTower::class)->figures()['figures']['critical_legal_risks'];

        self::assertSame(0, $figure->value);
        self::assertSame(0, $figure->meta['modelled']);
        self::assertSame(RiskVocabulary::CRITICAL, $figure->meta['severity']);
    }

    #[Test]
    public function each_listed_row_names_what_it_hangs_off_and_carries_no_words_or_money(): void
    {
        // R4.10 asks each row to carry a link. It does not ask for the title or the penalty, and
        // those are gated by `legal.view_sensitive_parties` and `legal.view_financial_exposure` on
        // the register's own route — a Control Tower tile that carried them would be a cheaper way
        // to read what those keys protect.
        $entity = $this->entity();
        $this->confirmedCriticalRisk($entity);

        $figure = app(ControlTower::class)->figures()['figures']['critical_legal_risks'];
        $row = $figure->meta['confirmed_risks'][0];

        self::assertSame(
            ['id', 'determination', 'legal_obligation_id', 'legal_rule_version_id', 'jurisdiction_id'],
            array_keys($row),
        );

        $serialised = json_encode($figure->meta, JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('filed late', $serialised, 'A risk title reached the tile.');
        self::assertStringNotContainsString('penalty', $serialised, 'A penalty figure reached the tile.');
    }

    #[Test]
    public function the_figure_says_which_population_each_count_describes(): void
    {
        // A count with no sentence is a number a reader has to guess at, and the guess that matters
        // here is whether "critical risks: 4" means confirmed or suspected.
        $this->entity();

        $figure = app(ControlTower::class)->figures()['figures']['critical_legal_risks'];

        foreach (['value_is', 'modelled_is', 'ai_proposed_is'] as $key) {
            self::assertArrayHasKey($key, $figure->meta);
            self::assertNotSame('', trim((string) $figure->meta[$key]));
        }

        self::assertSame(0, $figure->value, 'No risks recorded is nought confirmed, which is a real count.');
    }

    #[Test]
    public function another_entitys_critical_risk_is_not_in_this_readers_count(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $jurisdiction = $this->jurisdiction();

        $mine = $this->linkedEntity($first, 'Mine', $jurisdiction);
        $theirs = $this->linkedEntity($second, 'Theirs', $jurisdiction);
        unset($mine);

        $this->scopeWith($second);
        $this->confirmedCriticalRisk($theirs);

        self::assertSame(1, app(ControlTower::class)->figures()['figures']['critical_legal_risks']->value);

        $this->scopeWith($first);

        $figure = app(ControlTower::class)->figures()['figures']['critical_legal_risks'];

        self::assertSame(0, $figure->value, 'Another legal person\'s exposure appeared in this count.');
        self::assertSame(0, $figure->meta['modelled']);
        self::assertSame(0, $figure->meta['ai_proposed']);
    }

    // -----------------------------------------------------------------------------------
    // Fixtures — synthetic throughout.
    // -----------------------------------------------------------------------------------

    private function cost(
        LegalEntity $entity,
        string $state,
        string $amount,
        ?string $incurredOn = null,
        ?string $dueOn = null,
        string $currency = 'KWD',
    ): LegalCost {
        /** @var LegalCost $cost */
        $cost = LegalCost::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'category' => LegalCostVocabulary::ADVISOR_FEE,
            'state' => $state,
            'amount' => $amount,
            'currency' => $currency,
            'period_start' => '2026-01-01',
            'period_end' => '2027-12-31',
            'incurred_on' => $incurredOn,
            'due_on' => $dueOn,
            'reference' => 'SYNTH-ADV-'.$entity->id.'-'.$state,
            'description' => 'Synthetic advisory fee recorded for a test.',
            'description_ar' => 'أتعاب استشارية اختبارية مسجلة لغرض الاختبار.',
            'recorded_at' => now(),
        ]);

        return $cost;
    }

    /** @param array<string, mixed> $overrides */
    private function criticalRisk(LegalEntity $entity, array $overrides = []): LegalRisk
    {
        if (($overrides['provenance'] ?? null) === 'ai_proposed') {
            // R21.22: a generated sentence carries its sources, so a proposal names the rule version
            // it applied. Supplied here because what the case is about is which count it lands in,
            // and a fixture that cannot be written at all tests nothing.
            $overrides['legal_rule_version_id'] ??= $this->citedRuleVersion();
        }

        [$risk, $problems] = app(RiskRegister::class)->record($overrides + [
            'legal_entity_id' => $entity->id,
            'title' => 'A statutory filing was missed in a period under audit',
            'title_ar' => 'فات تقديم إقرار نظامي في فترة خاضعة للتدقيق',
            'description' => 'A synthetic exposure recorded for a test.',
            'description_ar' => 'تعرُّض اختباري مسجَّل لغرض الاختبار.',
            'severity' => RiskVocabulary::CRITICAL,
            'likelihood' => RiskVocabulary::ALMOST_CERTAIN,
            'provenance' => 'observed',
            'detected_on' => '2026-11-01',
        ], $this->reviewer());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $risk);

        return $risk;
    }

    /** A critical risk a named person established against evidence. */
    private function confirmedCriticalRisk(LegalEntity $entity): LegalRisk
    {
        $risk = $this->criticalRisk($entity);

        app(RiskRegister::class)->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'SYNTH-RETURN-2026-Q3',
            'provenance' => 'the authority portal',
        ], $this->reviewer());

        [$promoted, $problems] = app(RiskRegister::class)->promote(
            $risk->fresh() ?? $risk,
            RiskVocabulary::ESTABLISHED,
            $this->reviewer(),
        );

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $promoted);

        return $promoted;
    }

    /**
     * A rule version a proposal can cite.
     *
     * An instance property rather than a `static`: a static survives `RefreshDatabase`, so a second
     * case in the file would point at a rule version whose row had been rolled back under it.
     */
    private function citedRuleVersion(): int
    {
        if ($this->citedVersion !== null) {
            return $this->citedVersion;
        }

        $packId = (int) DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'penalties',
            'code' => 'KW.vat.penalties',
            'title' => 'Penalties',
            'title_ar' => 'الغرامات',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packVersionId = (int) DB::table('country_pack_versions')->insertGetId([
            'country_pack_id' => $packId,
            'version_label' => '1.0.0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruleId = (int) DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => 'late_filing_penalty',
            'kind' => 'penalty',
            'title' => 'Penalty for filing late',
            'title_ar' => 'غرامة التأخير',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->citedVersion = (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '1.0.0',
            'status' => 'draft',
            'expression' => json_encode(['all' => []]),
            'expression_digest' => hash('sha256', 'late_filing_penalty'),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['penalty' => 'fixed']),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function reviewer(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'KW'],
            [
                'level' => 'country',
                'country_code' => 'KW',
                'name' => 'Kuwait',
                'name_ar' => 'الكويت',
                'timezone' => 'Asia/Kuwait',
                'coverage_status' => 'active',
            ],
        );

        return $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        [, $company] = $this->seedCompanies();

        $entity = $this->linkedEntity($company, 'Premier Synthetic Holding', $this->jurisdiction());

        $this->scopeWith($company);

        return $entity;
    }

    private function linkedEntity(Company $company, string $name, Jurisdiction $jurisdiction): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) $jurisdiction->country_code,
            'jurisdiction_id' => $jurisdiction->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function scopeWith(Company $company): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        app(CompanyContext::class)->resolve($reader, [(int) $company->id]);
        app(LegalEntityContext::class)->resolve($reader);
    }

    private function scopeWithBoth(Company $first, Company $second): void
    {
        $ids = [(int) $first->id, (int) $second->id];
        $reader = $this->userWith([Permissions::LEGAL_VIEW], $ids);
        app(CompanyContext::class)->resolve($reader, $ids);
        app(LegalEntityContext::class)->resolve($reader);
    }
}
