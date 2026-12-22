<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Where a closing period starts and ends — V4 §12 R12.2.
 *
 * R12.2's acceptance asks for "a test asserting all three scopes resolve exact bounds for a company
 * whose fiscal year does not start in January", and that is the whole point of the class: the
 * analytics presets are calendar-anchored, so a company whose year opens in April would otherwise
 * close a quarter running January to March — three months of the wrong revenue, under a filing
 * window that does not exist.
 *
 * The boundary cases are the ones worth having. A test that only checks the middle of a quarter
 * would pass with the comparison off by a day in either direction, and off by a day at a period edge
 * is an invoice in two periods or in none.
 */
final class ClosingScopeTest extends TestCase
{
    use RefreshDatabase;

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

    /**
     * A fiscal year opening on 1 April, read at six points that each move an edge.
     *
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function aprilAnchoredSpans(): iterable
    {
        // [scope, day asked about, expected start, expected end, expected label]
        yield 'year, mid-year' => [ClosingScope::YEAR, '2026-11-15', '2026-04-01', '2027-03-31', 'FY2026'];
        yield 'year, the day it opens' => [ClosingScope::YEAR, '2026-04-01', '2026-04-01', '2027-03-31', 'FY2026'];
        // The off-by-one that matters: the day before the opening belongs to the year before.
        yield 'year, the day before it opens' => [ClosingScope::YEAR, '2026-03-31', '2025-04-01', '2026-03-31', 'FY2025'];
        yield 'year, January' => [ClosingScope::YEAR, '2027-01-10', '2026-04-01', '2027-03-31', 'FY2026'];

        yield 'quarter, first' => [ClosingScope::QUARTER, '2026-04-01', '2026-04-01', '2026-06-30', 'FY2026-Q1'];
        yield 'quarter, last day of the second' => [ClosingScope::QUARTER, '2026-09-30', '2026-07-01', '2026-09-30', 'FY2026-Q2'];
        yield 'quarter, first day of the third' => [ClosingScope::QUARTER, '2026-10-01', '2026-10-01', '2026-12-31', 'FY2026-Q3'];
        // Q4 of FY2026 is the calendar quarter of the NEXT year, which is the case a
        // calendar-anchored preset gets wrong and labels Q1.
        yield 'quarter, fourth crosses the calendar year' => [ClosingScope::QUARTER, '2027-02-14', '2027-01-01', '2027-03-31', 'FY2026-Q4'];

        // A month is a month under any anchor; only its label carries the fiscal year.
        yield 'month' => [ClosingScope::MONTH, '2026-11-15', '2026-11-01', '2026-11-30', 'FY2026-11'];
        yield 'month, February of the next calendar year' => [ClosingScope::MONTH, '2027-02-14', '2027-02-01', '2027-02-28', 'FY2026-02'];
    }

    #[Test]
    #[DataProvider('aprilAnchoredSpans')]
    public function a_fiscal_year_opening_in_april_resolves_exact_bounds(
        string $scope,
        string $day,
        string $start,
        string $end,
        string $label,
    ): void {
        $anchor = FiscalAnchor::pinned(4, 1, 1);

        $bounds = ClosingScope::containing($scope, CarbonImmutable::parse($day), $anchor);

        self::assertNotNull($bounds, 'the scope resolved to nothing');
        self::assertSame($start, $bounds['start']->toDateString());
        self::assertSame($end, $bounds['end']->toDateString());
        self::assertSame($label, $bounds['label']);
    }

    /**
     * The four quarters of an April year abut, cover the year, and overlap nowhere.
     *
     * Asserted as a property rather than as four separate expectations, because the failure this
     * guards against — a gap or an overlap of one day between two quarters — is invisible when each
     * quarter is only checked on its own.
     */
    #[Test]
    public function the_four_quarters_tile_the_fiscal_year_exactly(): void
    {
        $anchor = FiscalAnchor::pinned(4, 1, 1);

        $year = ClosingScope::containing(ClosingScope::YEAR, CarbonImmutable::parse('2026-06-15'), $anchor);
        self::assertNotNull($year);

        $day = $year['start'];
        $seen = [];

        while ($day->lessThanOrEqualTo($year['end'])) {
            $quarter = ClosingScope::containing(ClosingScope::QUARTER, $day, $anchor);
            self::assertNotNull($quarter, 'no quarter contains '.$day->toDateString());

            $seen[$quarter['label']] = [$quarter['start']->toDateString(), $quarter['end']->toDateString()];

            // Walk a week at a time, and land exactly on each boundary as well.
            $day = $day->addWeek();
        }

        self::assertSame(
            [
                'FY2026-Q1' => ['2026-04-01', '2026-06-30'],
                'FY2026-Q2' => ['2026-07-01', '2026-09-30'],
                'FY2026-Q3' => ['2026-10-01', '2026-12-31'],
                'FY2026-Q4' => ['2027-01-01', '2027-03-31'],
            ],
            $seen,
        );
    }

    /**
     * An anchor on a day half the months do not have.
     *
     * Carbon's `addMonths()` on the 31st of January answers the 3rd of March, which would move a
     * quarter boundary by two days and put two days in two periods at once. The bounds are rebuilt
     * from the anchor and clamped instead, and the test asserts the quarters still abut.
     */
    #[Test]
    public function an_anchor_on_the_thirty_first_clamps_rather_than_overflowing(): void
    {
        $anchor = FiscalAnchor::pinned(1, 31, 1);

        $first = ClosingScope::containing(ClosingScope::QUARTER, CarbonImmutable::parse('2026-02-15'), $anchor);
        $second = ClosingScope::containing(ClosingScope::QUARTER, CarbonImmutable::parse('2026-05-15'), $anchor);

        self::assertNotNull($first);
        self::assertNotNull($second);

        self::assertSame('2026-01-31', $first['start']->toDateString());
        // April has thirty days, so the next quarter opens on the 30th and this one ends the day
        // before. Not the 1st of May, which is what an overflow would produce.
        self::assertSame('2026-04-29', $first['end']->toDateString());
        self::assertSame('2026-04-30', $second['start']->toDateString());

        self::assertSame(
            $first['end']->addDay()->toDateString(),
            $second['start']->toDateString(),
            'the quarters do not abut',
        );
    }

    /**
     * No recorded fiscal period means no fiscal year, and no assumed January.
     *
     * §1 forbids inventing the date an obligation starts. A calendar fallback here would look right
     * for the eleven companies in twelve whose year does open in January, and would silently close
     * the wrong twelve months for the twelfth.
     */
    #[Test]
    public function a_scope_that_needs_an_anchor_resolves_to_nothing_without_one(): void
    {
        foreach ([ClosingScope::QUARTER, ClosingScope::YEAR] as $scope) {
            self::assertNull(
                ClosingScope::containing($scope, CarbonImmutable::parse('2026-11-15'), null),
                $scope.' resolved a span with no fiscal anchor',
            );
        }

        // A month needs none: November is November under any fiscal year. Its label says so by
        // naming no year.
        $month = ClosingScope::containing(ClosingScope::MONTH, CarbonImmutable::parse('2026-11-15'), null);

        self::assertNotNull($month);
        self::assertSame('2026-11-01', $month['start']->toDateString());
        self::assertSame('2026-11-30', $month['end']->toDateString());
        self::assertSame('2026-11', $month['label']);
    }

    #[Test]
    public function the_anchor_comes_from_the_entity_the_company_is_verifiably_linked_to(): void
    {
        $entity = $this->entityFor($this->company, LegalEntityCompany::VERIFIED);
        $this->recordFiscalPeriod($entity, 4, 1);
        $this->asAReaderOfTheCompany();

        $anchor = FiscalAnchor::for($this->company, CarbonImmutable::parse('2026-11-15'));

        self::assertNotNull($anchor);
        self::assertSame(4, $anchor->month);
        self::assertSame(1, $anchor->day);
        self::assertSame((int) $entity->id, $anchor->legalEntityId);
    }

    /**
     * A proposed link is not a verified one, and a close resolved from a probably is the wrong
     * three months. `EntityBooks` draws the same line for tax figures, in the same words.
     */
    #[Test]
    public function a_proposed_link_supplies_no_anchor(): void
    {
        $entity = $this->entityFor($this->company, LegalEntityCompany::PROPOSED);
        $this->recordFiscalPeriod($entity, 4, 1);
        // Granted the entity directly, so the proposed link is the only thing in the way. Without
        // that this test would pass because the reader could not see the entity at all, which is a
        // different refusal wearing the same answer.
        $this->asAReaderOfTheCompany([(int) $entity->id]);

        self::assertNull(FiscalAnchor::for($this->company, CarbonImmutable::parse('2026-11-15')));
    }

    #[Test]
    public function an_entity_with_no_fiscal_fact_supplies_no_anchor(): void
    {
        $this->entityFor($this->company, LegalEntityCompany::VERIFIED);
        $this->asAReaderOfTheCompany();

        self::assertNull(FiscalAnchor::for($this->company, CarbonImmutable::parse('2026-11-15')));
    }

    /**
     * The fact is dated, so the anchor is asked as at a day.
     *
     * §8 keeps legal-effective time apart from the system clock: a fiscal year changed in 2027 did
     * not change what 2026 was closed against, and a lookup that ignored the date would rewrite
     * history every time somebody recorded a change.
     */
    #[Test]
    public function an_anchor_recorded_later_does_not_apply_to_an_earlier_day(): void
    {
        $entity = $this->entityFor($this->company, LegalEntityCompany::VERIFIED);
        $this->recordFiscalPeriod($entity, 4, 1, '2027-01-01');
        $this->asAReaderOfTheCompany();

        self::assertNull(FiscalAnchor::for($this->company, CarbonImmutable::parse('2026-11-15')));
        self::assertNotNull(FiscalAnchor::for($this->company, CarbonImmutable::parse('2027-06-15')));
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /**
     * A reader holding the company, with the scopes resolved as a request would resolve them.
     *
     * Holding a company already grants the legal entities verifiably linked to it —
     * `LegalEntityContext::grantedIds()` derives them from `legal_entity_companies` joined to
     * `user_company_access` — so no second grant is needed, and that is the production path: anybody
     * who can reach a company's close can read the fiscal calendar of the entity it files under.
     *
     * @param  list<int>  $alsoEntities  entities granted directly, for the cases where the link
     *                                   itself is what is being tested
     */
    private function asAReaderOfTheCompany(array $alsoEntities = []): void
    {
        $reader = $this->userWith([], [(int) $this->company->id]);

        foreach ($alsoEntities as $entityId) {
            DB::table('user_legal_entity_access')->insert([
                'user_id' => $reader->id,
                'legal_entity_id' => $entityId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($reader);

        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolve($reader);
    }

    private function entityFor(Company $company, string $linkState): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Closing Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $linkState,
            'verified_by' => $linkState === LegalEntityCompany::VERIFIED ? $this->userWith([], [], true)->id : null,
            'verified_at' => $linkState === LegalEntityCompany::VERIFIED ? now() : null,
        ]);

        return $entity;
    }

    private function recordFiscalPeriod(
        LegalEntity $entity,
        int $month,
        int $day,
        string $effectiveFrom = '2020-01-01',
    ): void {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::FISCAL_PERIOD,
            'value' => ['start_month' => $month, 'start_day' => $day],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => $effectiveFrom,
            'recorded_at' => now(),
            'recorded_by' => $this->userWith([], [], true)->id,
        ]);
    }
}
