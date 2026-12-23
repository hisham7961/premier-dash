<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxDomain;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\KeepsBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Where a legal entity stands against each registration threshold — V4 §10, and M4d.
 *
 * A threshold is a comparison, and a comparison needs three things to agree: a figure, a limit,
 * and the same unit. Every test here asks whether one of them is still being refused rather than
 * coerced — because each of the three has an obvious shortcut, and each shortcut produces a
 * registration obligation this platform invented.
 *
 * **Which figure** comes from the rule, named in its outcome or read off its own expression.
 * Never from the threshold's wording, its unit, or the first figure that happens to be computable.
 *
 * **Which unit** is not converted. A limit in dirhams against turnover in dinars needs a rate,
 * and a statutory limit crossed on an unstated rate is a conclusion nobody could defend.
 *
 * **Crossed is a fact, not an obligation.** A figure over a limit means the figure is over the
 * limit; whether the business must register is the obligation engine's question, decided from
 * evidence this class does not gather.
 */
final class ThresholdPositionTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, KeepsBooks, RefreshDatabase;

    private const AS_OF = '2026-12-20';

    private int $companyId;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;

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
    public function a_threshold_that_names_its_figure_is_compared_against_it(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('300000.000', tax: '15000.000');

        $version = $this->threshold('375000', DerivedFigure::TURNOVER);

        $row = $this->first($entity);

        self::assertSame('vat.registration', $row['rule_key']);
        self::assertSame((int) $version->id, $row['rule_version_id']);
        self::assertSame(DerivedFigure::TURNOVER, $row['measures']);
        self::assertSame('300000.000', $row['figure']->decimal());
        self::assertFalse($row['crossed']);

        // How far there is to go, signed from the business's point of view: a positive headroom
        // is room left and a negative one is the amount it is over by, which a bare boolean
        // cannot answer in either direction.
        self::assertSame('75000.000', $row['headroom']);
    }

    #[Test]
    public function a_figure_at_or_over_the_limit_is_crossed(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('375000.000', tax: '18750.000');

        $this->threshold('375000', DerivedFigure::TURNOVER);

        $row = $this->first($entity);

        // At the limit, not merely over it: a statute that says "exceeds 375,000" and one that
        // says "reaches 375,000" are different rules, and this answers the second. The rule's own
        // expression decides the first, which is the obligation engine's question.
        self::assertTrue($row['crossed']);
        self::assertSame('0.000', $row['headroom']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function howNear(): iterable
    {
        yield 'a fils short of the mark is below it' => ['79999.999', ThresholdPosition::BELOW, '79.9'];
        yield 'on the mark is near' => ['80000.000', ThresholdPosition::APPROACHING, '80.0'];
        yield 'a fils short of the limit is near, and is not all of it' => ['99999.999', ThresholdPosition::APPROACHING, '99.9'];
        yield 'on the limit is reached' => ['100000.000', ThresholdPosition::CROSSED, '100.0'];
        yield 'past the limit is more than all of it' => ['250500.000', ThresholdPosition::CROSSED, '250.5'];
    }

    #[Test]
    #[DataProvider('howNear')]
    public function a_limit_is_below_near_or_reached_and_says_how_much_of_it_is_used(string $sold, string $position, string $share): void
    {
        $entity = $this->linkedEntity();
        $this->sale($sold, tax: '1.000');
        $this->threshold('100000', DerivedFigure::TURNOVER);

        $row = $this->first($entity);

        self::assertSame([$position, $share], [$row['position'], $row['share_used']]);
        self::assertSame($position === ThresholdPosition::CROSSED, $row['crossed']);
    }

    /** More given back than sold leaves none of the limit used, and not less than none. */
    #[Test]
    public function more_given_back_than_sold_uses_none_of_a_limit(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('-500.000', tax: '-25.000');
        $this->threshold('100000', DerivedFigure::TURNOVER);

        $row = $this->first($entity);

        self::assertSame([ThresholdPosition::BELOW, '0.0', '100500.000'], [$row['position'], $row['share_used'], $row['headroom']]);
    }

    /**
     * Odoo is read newest first. Until the reading reaches the day the window opens, what is held
     * adds up to less than was sold, and "below the limit" would be a guess in the wrong direction.
     */
    #[Test]
    public function a_window_only_part_of_which_has_been_read_is_unknown_and_not_below(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('300000.000', tax: '15000.000');
        $this->threshold('375000', DerivedFigure::TURNOVER);

        $this->booksRead(Company::query()->findOrFail($this->companyId), '2026-12-19 22:00:00', heldFrom: '2026-02-01');
        $row = $this->first($entity);

        self::assertSame([ThresholdPosition::UNKNOWN, null, null, null], [$row['position'], $row['crossed'], $row['headroom'], $row['share_used']]);
        self::assertSame(Unavailable::BEFORE_COVERAGE, $row['figure']->reason);
        self::assertStringContainsString('1 February 2026', (string) $row['figure']->detail);
        self::assertStringContainsString('1 فبراير 2026', (string) $row['figure']->detailAr);

        // Read back to the day the window opens, there is nothing left to be missing.
        $this->booksRead(Company::query()->findOrFail($this->companyId), '2026-12-19 22:00:00', heldFrom: (string) $row['window_from']);
        self::assertSame(ThresholdPosition::APPROACHING, $this->first($entity)['position']);
    }

    /** What was never sold cannot be missing: the days before a company was formed are not a gap. */
    #[Test]
    public function the_days_before_a_company_was_formed_are_not_missing_from_its_window(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('300000.000', tax: '15000.000');
        $this->threshold('375000', DerivedFigure::TURNOVER);
        $this->booksRead(Company::query()->findOrFail($this->companyId), '2026-12-19 22:00:00', heldFrom: '2026-03-01');

        $entity->forceFill(['formation_date' => '2026-02-28'])->save();
        self::assertSame(ThresholdPosition::UNKNOWN, $this->first($entity->refresh())['position']);

        $entity->forceFill(['formation_date' => '2026-03-01'])->save();
        self::assertSame(ThresholdPosition::APPROACHING, $this->first($entity->refresh())['position']);
    }

    /**
     * A business that has not registered charges no tax, so nothing in its books is taxable by them.
     * It is the one business a registration limit is there to warn, and it would be told it is at nought.
     */
    #[Test]
    public function sales_that_carry_no_tax_are_unknown_against_a_limit_on_taxable_sales_and_never_nought(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('900000.000');
        $this->threshold('375000', DerivedFigure::TAXABLE_TURNOVER);

        $row = $this->first($entity);

        self::assertSame([ThresholdPosition::UNKNOWN, null, null], [$row['position'], $row['crossed'], $row['share_used']]);
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $row['figure']->reason);
        self::assertSame('No sale in these books carries a tax, so how much of them is taxable is not known.', $row['figure']->detail);

        // Once a sale carries a tax the books do answer, and only the taxed ones count.
        $this->sale('300000.000', tax: '15000.000');
        $row = $this->first($entity);

        self::assertSame('300000.000', $row['figure']->decimal());
        self::assertSame(ThresholdPosition::APPROACHING, $row['position']);
    }

    /** Books that were read and hold no sale at all do say nought, and that is below any limit. */
    #[Test]
    public function books_that_were_read_and_hold_no_sale_are_at_nought(): void
    {
        $entity = $this->linkedEntity();
        $this->threshold('375000', DerivedFigure::TAXABLE_TURNOVER);

        self::assertSame(Unavailable::NEVER_SYNCED, $this->first($entity)['figure']->reason, 'nobody has read them yet');

        $this->booksRead(Company::query()->findOrFail($this->companyId), '2026-12-19 22:00:00');
        $row = $this->first($entity);

        self::assertSame(['0.000', ThresholdPosition::BELOW, '0.0'], [$row['figure']->decimal(), $row['position'], $row['share_used']]);
    }

    /** @return iterable<string, array{string, array<string, string>, ?string}> */
    public static function whoseLimit(): iterable
    {
        yield 'read off the name of the rule' => ['vat.registration', [], 'vat'];
        yield 'said by the rule, whatever it is called' => ['nexus.sales', ['tax' => 'sales_tax'], 'sales_tax'];
        yield 'said by neither' => ['nexus.sales', [], null];
    }

    /** @param  array<string, string>  $says */
    #[Test]
    #[DataProvider('whoseLimit')]
    public function a_limit_names_the_tax_and_the_place_it_is_of(string $key, array $says, ?string $tax): void
    {
        $entity = $this->linkedEntity();
        $this->sale('100.000', tax: '5.000');
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => '375000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER, ...$says],
            key: $key,
            packCode: 'AE.vat',
        );

        $row = $this->first($entity);

        self::assertSame($tax, $row['tax']['key'] ?? null);
        self::assertSame($tax === null ? null : TaxDomain::labelAr($tax), $row['tax']['label_ar'] ?? null);
        self::assertSame(['id' => (int) $this->jurisdiction->id, 'name' => 'United Arab Emirates', 'name_ar' => 'الإمارات العربية المتحدة'], $row['jurisdiction']);
    }

    #[Test]
    public function crossing_a_threshold_is_never_reported_as_an_obligation(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('900000.000', tax: '45000.000');

        $this->threshold('375000', DerivedFigure::TURNOVER);

        $row = $this->first($entity);

        // Every key this answer carries, and not one of them says registered or must-register.
        // Whether the business must register depends on residency, activity and exemptions —
        // evidence this class does not gather — so conflating them would have a screen telling an
        // owner to register on the strength of a sum.
        self::assertTrue($row['crossed']);
        self::assertSame(
            ['amount', 'at_least', 'basis', 'because', 'because_ar', 'converted', 'crossed', 'currency', 'decimals', 'figure', 'headroom', 'jurisdiction',
                'known_from', 'measured_in', 'measured_over', 'measures', 'measures_name', 'pack_version', 'passed', 'position', 'reason', 'reason_ar',
                // What is on record of the tax, never that it has to be: null here.
                'registered', 'rule_id', 'rule_key', 'rule_version_id', 'share_used', 'tax', 'title', 'title_ar', 'unit', 'up_to', 'window_from', 'window_to'],
            $this->sortedKeys($row),
        );
        self::assertNull($row['registered']);
    }

    #[Test]
    public function a_threshold_that_names_no_figure_falls_back_to_the_one_its_rule_reads(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('100000.000', tax: '5000.000');

        // No `measures`. The rule's own expression tests one derived figure, which the curator
        // wrote — evidence rather than a guess.
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => '375000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months'],
            key: 'vat.registration',
            packCode: 'AE.vat',
            expression: ['compare' => ['input' => 'sold', 'op' => '>=', 'value' => '375000']],
            inputs: ['sold' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:KWD',
                'period' => 'rolling_12_months',
                'derived_key' => DerivedFigure::TAXABLE_TURNOVER,
            ]],
        );

        $row = $this->first($entity);

        self::assertSame(DerivedFigure::TAXABLE_TURNOVER, $row['measures']);
        self::assertSame('100000.000', $row['figure']->decimal());
    }

    #[Test]
    public function a_threshold_whose_rule_reads_no_computed_figure_settles_nothing(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('900000.000', tax: '45000.000');

        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => '375000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months'],
            key: 'vat.registration',
            packCode: 'AE.vat',
        );

        $row = $this->first($entity);

        // Not compared against whichever figure happens to be computable: the first pack whose
        // threshold means taxable supplies while the platform measured total turnover would
        // register a business that does not have to be registered.
        self::assertNull($row['crossed']);
        self::assertNull($row['measures']);
        self::assertStringContainsString('does not say which figure', (string) $row['reason']);
        self::assertNotSame('', trim((string) $row['reason_ar']));
    }

    #[Test]
    public function a_limit_in_another_currency_is_refused_and_never_converted(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('900000.000', tax: '45000.000');

        $this->threshold('375000', DerivedFigure::TURNOVER, unit: 'currency:AED');

        $row = $this->first($entity);

        // The conversion needs a rate, chosen for a date and a source neither the rule nor the
        // figure names. A limit crossed on an unstated rate is a conclusion this platform would
        // have invented — so both currencies are named and nothing is compared.
        self::assertNull($row['crossed']);
        self::assertNull($row['converted']);
        self::assertStringContainsString('This limit is in AED and the books are in KWD', (string) $row['reason']);
        self::assertStringContainsString('AED', (string) $row['reason_ar']);
        self::assertStringContainsString('KWD', (string) $row['reason_ar']);

        // And what would have to be written for them to be, in words and not in the platform's own codes.
        self::assertStringContainsString('at which day\'s exchange rate', (string) $row['reason']);
        self::assertStringNotContainsString('currency:', $row['reason'].$row['reason_ar']);
    }

    #[Test]
    public function a_window_the_platform_cannot_place_leaves_the_threshold_uncompared(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('900000.000', tax: '45000.000');

        $this->threshold('375000', DerivedFigure::TURNOVER, measuredOver: 'half_year');

        $row = $this->first($entity);

        self::assertNull($row['crossed']);
        self::assertSame(Metric::UNAVAILABLE, $row['figure']->state);
    }

    #[Test]
    public function an_entity_with_no_verified_company_is_uncompared_rather_than_under_the_limit(): void
    {
        $entity = $this->linkedEntity(linkState: 'proposed');

        $this->threshold('375000', DerivedFigure::TURNOVER);

        $position = (new ThresholdPosition)->for($entity, CarbonImmutable::parse(self::AS_OF));
        $row = $position['thresholds'][0];

        // Nought is under every limit, which is the whole danger: a business nobody could measure
        // would read as one comfortably below the threshold it may already have crossed.
        self::assertNull($row['crossed']);
        self::assertSame(Metric::UNAVAILABLE, $row['figure']->state);
        self::assertSame(0, $position['companies_counted']);
        self::assertSame(1, $position['companies_excluded_unverified']);
    }

    #[Test]
    public function a_jurisdiction_with_no_threshold_rule_says_so_rather_than_answering_empty(): void
    {
        $entity = $this->linkedEntity();

        $position = (new ThresholdPosition)->for($entity, CarbonImmutable::parse(self::AS_OF));

        self::assertSame([], $position['thresholds']);
        self::assertStringContainsString('No approved rule states a registration threshold', (string) $position['problem']);
        self::assertNotSame('', trim((string) $position['problem_ar']));
    }

    #[Test]
    public function an_entity_with_no_jurisdiction_has_no_rule_to_be_measured_against(): void
    {
        $entity = $this->linkedEntity(jurisdiction: false);

        $position = (new ThresholdPosition)->for($entity, CarbonImmutable::parse(self::AS_OF));

        self::assertSame([], $position['thresholds']);
        self::assertStringContainsString('names no jurisdiction', (string) $position['problem']);
    }

    #[Test]
    public function the_window_measured_travels_with_the_answer(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('100.000', tax: '5.000');

        $this->threshold('375000', DerivedFigure::TURNOVER);

        $row = $this->first($entity);

        // A figure without the window it was measured over is not a figure, and a reader checking
        // a threshold needs to see which twelve months were added up.
        self::assertSame('2025-12-21', $row['window_from']);
        self::assertSame('2026-12-20', $row['window_to']);
        self::assertSame('rolling_12_months', $row['measured_over']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function first(LegalEntity $entity): array
    {
        $position = app(LegalEntityContext::class)->runOnly((int) $entity->id, static fn (): array => (new ThresholdPosition)->for($entity, CarbonImmutable::parse(self::AS_OF)));

        self::assertNotSame([], $position['thresholds'], 'no threshold was in force for the fixture');

        return $position['thresholds'][0];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function sortedKeys(array $row): array
    {
        $keys = array_keys($row);
        sort($keys);

        return $keys;
    }

    private function threshold(
        string $amount,
        string $measures,
        string $unit = 'currency:KWD',
        string $measuredOver = 'rolling_12_months',
    ): LegalRuleVersion {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            [
                'amount' => $amount,
                'unit' => $unit,
                'measured_over' => $measuredOver,
                'measures' => $measures,
            ],
            key: 'vat.registration',
            packCode: 'AE.vat',
        );
    }

    private function sale(string $base, ?string $tax = null): void
    {
        $this->aSale(
            connectionId: (int) DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'),
            companyId: $this->companyId,
            moveType: 'out_invoice',
            base: $base,
            tax: $tax,
            date: '2026-06-15',
        );
    }

    private function linkedEntity(string $linkState = 'verified', bool $jurisdiction = true): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Threshold Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $jurisdiction ? $this->jurisdiction->id : null,
            'functional_currency' => 'KWD',
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'),
            'link_state' => $linkState,
            'verified_by' => $linkState === 'verified' ? $this->userWithEverything()->id : null,
            'verified_at' => $linkState === 'verified' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }
}
