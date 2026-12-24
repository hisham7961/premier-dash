<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * The entries of a company that is not on Odoo, read by everything that reads an entity's figures.
 *
 * A month nobody said anything about is unknown and never nought, what an entry cannot say stays
 * unavailable with its reason, and books in Odoo are never put together with entries typed here.
 */
final class FiguresOutOfOwnEntriesTest extends TestCase
{
    use AsksAScenario;
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const TODAY = '2026-06-20';

    private Company $company;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(self::TODAY.' 10:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create(['code' => 'AE', 'level' => 'country', 'country_code' => 'AE', 'name' => 'United Arab Emirates', 'name_ar' => 'الإمارات العربية المتحدة', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN]);
        $this->entity = $this->entityOf(null, ['formation_date' => '2026-01-10', 'jurisdiction_id' => $this->place->id]);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, ...self::KEEPS_OWN_BOOKS], $this->entity, $this->company);
        $this->actingIn($this->clerk);
    }

    #[Test]
    public function what_they_come_to_is_a_part_until_every_month_is_spoken_for(): void
    {
        $this->sold('2026-01-15', '100.00');
        $this->sold('2026-03-02', '200.50');

        $turnover = $this->turnover();
        $this->assertSame([Metric::ESTIMATED, '300.50'], [$turnover->state, $turnover->decimal()]);
        // It says which books, and how much of the time is missing from them.
        $this->assertStringContainsString('own books', (string) $turnover->basis);
        $this->assertFalse(OwnBooks::over($this->entity, '2026-01-01', self::TODAY)?->hasSomethingInEveryMonth());
        $this->assertSame(['2026-02', '2026-04', '2026-05', '2026-06'], OwnBooks::over($this->entity, '2026-01-01', self::TODAY)?->without);
        // Profit could go either way with those months, so there is none to give.
        $this->assertFalse(OwnBooks::over($this->entity, '2026-01-01', self::TODAY)?->profit()->isAvailable());

        $this->quiet('2026-02');
        $january = OwnBooks::over($this->entity, '2026-01-01', '2026-03-31');
        $this->assertTrue($january?->hasSomethingInEveryMonth());
        $this->assertSame('300.50', $january->profit()->decimal());
    }

    #[Test]
    public function a_limit_is_passed_by_what_is_certain_and_never_declared_free_by_what_is_not_known(): void
    {
        $this->limit('1000');
        $this->sold('2026-03-02', '400');

        $row = $this->standing();
        $this->assertNull($row['crossed'], 'months are missing, so nobody can say that it is below the limit');
        $this->assertTrue($row['at_least']);

        $this->sold('2026-04-02', '700');
        $this->assertTrue($this->standing()['crossed'], 'what is certain is already past it');
    }

    #[Test]
    public function what_an_entry_cannot_say_is_refused_with_a_reason_of_its_own(): void
    {
        $this->sold('2026-06-02', '400');
        $purchases = (new DerivedFigures)->for($this->entity, DerivedFigure::PURCHASES, 'rolling_12_months', CarbonImmutable::parse(self::TODAY))['metric'];

        $this->assertSame([Metric::UNAVAILABLE, Unavailable::NOT_SAID_BY_OWN_ENTRIES], [$purchases->state, $purchases->reason]);
        $this->assertNotSame('', (string) $purchases->detailAr);
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'twin'))->assertOk()->assertJsonPath('data.position.books.read_from', OwnBooks::OWN_ENTRIES);

        // Where in Odoo it would be read is no answer to a company that is not there.
        $traded = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'dealings/traded', 'from=2026-06-01&to='.self::TODAY))->assertOk()->assertJsonPath('meta.note', null);
        $readFrom = array_map(static fn (array $line): ?string => $line['source']['code'] ?? null, array_column([...$traded->json('data.sold'), ...$traded->json('data.bought')], null, 'key'));
        $this->assertSame([DerivedFigure::TURNOVER => 'own_entries'], array_filter($readFrom));
    }

    /** No document, no party and no country is in an entry. A list of them is not known, and never empty. */
    #[Test]
    public function lists_of_documents_say_that_there_are_none_to_read_and_a_pricing_file_needs_an_agreement(): void
    {
        $clerk = $this->granted([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::TAX_PREPARE_CALCULATIONS, Permissions::FINANCE_VIEW,
        ], $this->entity);
        $this->sold('2026-06-02', '400');

        foreach (['crossings', 'related-parties', 'related-parties/transactions', 'dealings/records'] as $list) {
            $meta = $this->actingAs($clerk)->getJson($this->entityUrl($this->entity, $list, 'from=2026-06-01&to='.self::TODAY.'&of=sales'))->assertOk()->json('meta');
            $this->assertSame([false, OwnBooks::OWN_ENTRIES, false], [$meta['books_are_whole'], $meta['books']['read_from'], $meta['books']['are_there']], $list);
            $this->assertStringContainsString('not on Odoo', $meta['books']['said']);
            $this->assertNotSame('', (string) $meta['books']['said_ar']);
        }

        $party = $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'related-parties'), [
            'name' => 'Synthetic Related', 'basis' => 'common_ownership', 'effective_from' => '2026-01-10',
        ])->assertCreated()->json('data.id');
        $days = ['period_from' => '2026-01-10', 'period_to' => self::TODAY];
        $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'transfer-pricing'), $days + ['related_party_id' => $party, 'category' => 'goods'])
            ->assertStatus(422)->assertJsonPath('problems', ['it_is_not_on_odoo_so_choose_an_agreement']);

        $loan = $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'arrangements'), [
            'kind' => 'loan', 'related_party_id' => $party, 'our_side' => 'provider', 'title' => 'A synthetic loan', 'currency_code' => 'AED',
            'effective_from' => '2026-02-01', 'principal' => '1000', 'annual_rate_percent' => '5', 'day_count' => 'actual_365', 'drawn_on' => '2026-02-01',
        ])->assertCreated()->json('data.id');
        $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'transfer-pricing'), $days + ['intercompany_arrangement_id' => $loan])
            ->assertCreated()->assertJsonPath('data.transactions.0.what', 'entry');
    }

    /** One entity, two sets of books over the same days. Together they would count its sales twice. */
    #[Test]
    public function an_entity_on_odoo_is_read_from_odoo_alone_and_says_so(): void
    {
        $both = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
        $this->let($this->clerk, $both);
        $this->actingIn($this->clerk);
        $this->sold('2026-06-02', '999.00', $both);

        $this->assertNotSame('999.00', $this->turnover($both)->decimal());
        $this->assertFalse(OwnBooks::areRead($both));
        $this->assertSame(OwnBooks::ON_ODOO, OwnBooks::standing($both)['read_from']);
        $this->assertStringContainsString('Odoo', (string) OwnBooks::standing($both)['said']);
        // And the entries of one entity are never read for another.
        $this->assertNull(OwnBooks::over($this->entity, '2026-01-01', self::TODAY));
    }

    #[Test]
    public function a_forecast_out_of_own_books_says_how_far_they_are_known_to_be_complete(): void
    {
        $this->limit('100000');
        $this->sold('2026-04-10', '100.00');
        $ask = fn (string $in): array => $this->withHeader('X-Locale', $in)->getJson($this->entityUrl($this->entity, 'thresholds/forecast'))->assertOk()->json();

        $english = $ask('en');
        $this->assertSame('partial', $english['data']['books']['completeness']);
        $this->assertStringContainsString('Something is missing from these books', $english['meta']['estimate_note']);
        $this->assertStringContainsString((string) __('legal_books.completeness.said.partial', [], 'ar'), $ask('ar')['meta']['estimate_note']);
    }

    /** 600 in February and 500 in April pass a limit of 1,000 on 10 April. Books that may hold more may have passed it before. */
    #[Test]
    public function the_day_a_limit_was_passed_is_the_latest_it_can_be_until_the_books_are_known_to_be_complete(): void
    {
        $this->entity->update(['formation_date' => '2026-02-01']);
        $this->limit('1000');
        $this->sold('2026-02-10', '600.00');
        $this->sold('2026-04-10', '500.00');
        $this->quiet('2026-03');
        $passed = fn (): array => (new ThresholdPosition)->for($this->entity->fresh(), CarbonImmutable::parse(self::TODAY), true, true)['thresholds'][0]['passed'];

        $open = $passed();
        $this->assertSame(['2026-04-10', false, __('legal.rule_gap_its_own_books_are_not_known_to_be_complete', [], 'en')], [$open['on'], $open['is_exact'], $open['because']]);

        foreach (['2026-02' => '600.00', '2026-03' => '600.00', '2026-04' => '1100.00'] as $month => $held) {
            $this->agreesWithItsPapers($this->entity, $month, 'Bank', $held, 'AED');
            $this->saidToBeComplete($this->entity, $month);
        }

        $this->actingIn($this->clerk);
        $known = $passed();
        $this->assertSame(['2026-04-10', true, null], [$known['on'], $known['is_exact'], $known['because']]);
    }

    /** A plan counts on from what was sold, so a month it gives is as sure as the books that say it. */
    #[Test]
    public function a_plan_that_dates_a_limit_out_of_own_books_says_how_complete_they_are(): void
    {
        $this->entity->update(['formation_date' => '2026-01-01', 'functional_currency' => 'AED']);
        $this->limit('1000', 'calendar_year');
        $this->sold('2026-01-10', '500.00');
        $this->sold('2026-05-10', '200.00');
        array_map($this->quiet(...), ['2026-02', '2026-03', '2026-04']);
        $planner = $this->granted([
            Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_SIMULATIONS,
        ], $this->entity, $this->company);
        $ask = fn (): array => $this->answered($planner, LegalScenarioType::THRESHOLD_CROSSING, [
            'jurisdiction_ids' => [$this->place->id], 'supposed_turnover' => '1200', 'supposed_monthly_turnover' => '100', 'currency' => 'AED', 'as_of' => self::TODAY,
        ], ['legal_entity_id' => $this->entity->id]);

        $open = $ask();
        $this->assertSame('2026-08', collect($open['legal_impact'])->firstWhere('kind', RuleOutcome::REGISTRATION_THRESHOLD)['crossing']['month']);
        $this->assertContains(['en' => __('legal_books.completeness.said.unverified', [], 'en'), 'ar' => __('legal_books.completeness.said.unverified', [], 'ar')], $open['taken_as']);

        foreach (['2026-01' => '500.00', '2026-02' => '500.00', '2026-03' => '500.00', '2026-04' => '500.00', '2026-05' => '700.00'] as $month => $held) {
            $this->agreesWithItsPapers($this->entity, $month, 'Bank', $held, 'AED');
            $this->saidToBeComplete($this->entity, $month);
        }

        $this->assertStringNotContainsString('these books are complete', (string) json_encode($ask()['taken_as']));
    }

    private function sold(string $on, string $amount, ?LegalEntity $entity = null): void
    {
        $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($entity ?? $this->entity, 'books/entries'), [
            'entry_date' => $on, 'amount' => $amount, 'source_note' => 'Receipt',
            'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Sales', 'credit_type' => 'income',
        ]), $this->clerk);
        $this->actingIn($this->clerk);
    }

    private function quiet(string $month): void
    {
        $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/quiet-months'), ['from' => $month, 'source_note' => 'The owner said so']), $this->clerk);
        $this->assertTrue(LegalAccountingImport::query()->withoutGlobalScopes()->where('kind', LegalAccountingImport::NOTHING_BOOKED)->whereDate('covers_from', $month.'-01')->exists());
        $this->actingIn($this->clerk);
    }

    private function turnover(?LegalEntity $entity = null): Metric
    {
        return (new DerivedFigures)->for($entity ?? $this->entity, DerivedFigure::TURNOVER, 'rolling_12_months', CarbonImmutable::parse(self::TODAY))['metric'];
    }

    private function limit(string $amount, string $over = 'rolling_12_months'): void
    {
        $this->approvedRule($this->place, RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => $amount, 'unit' => 'currency:AED', 'measured_over' => $over, 'measures' => DerivedFigure::TURNOVER,
        ], key: 'vat.registration', packCode: 'AE.vat');
        $this->actingIn($this->clerk);
    }

    /** @return array<string, mixed> */
    private function standing(): array
    {
        $rows = (new ThresholdPosition)->for($this->entity, CarbonImmutable::parse(self::TODAY))['thresholds'];
        $this->assertNotSame([], $rows, 'no limit was in force for the fixture');

        return $rows[0];
    }
}
