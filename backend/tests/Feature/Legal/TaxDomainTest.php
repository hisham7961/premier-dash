<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\DomainCoverage;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/** Every matter the owner asked the tax centre to answer for has a place in it, answered or not. */
final class TaxDomainTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    /** What the owner's list calls each, in the owner's own words. */
    private const AS_ASKED = [
        'Corporate Income Tax' => TaxDomain::CORPORATE_INCOME,
        'Federal Tax' => TaxDomain::FEDERAL,
        'State Tax' => TaxDomain::STATE,
        'Sales Tax' => TaxDomain::SALES,
        'VAT' => TaxDomain::VAT,
        'GST' => TaxDomain::GST,
        'Withholding Tax' => TaxDomain::WITHHOLDING,
        'Digital Services Tax' => TaxDomain::DIGITAL_SERVICES,
        'Customs Duties' => TaxDomain::CUSTOMS,
        'Payroll Taxes' => TaxDomain::PAYROLL,
        'Tax Residency' => TaxDomain::RESIDENCY,
        'Tax Treaties' => TaxDomain::TREATIES,
        'Economic Nexus' => TaxDomain::ECONOMIC_NEXUS,
        'Permanent Establishment' => TaxDomain::PERMANENT_ESTABLISHMENT,
        'Tax Exemptions' => TaxDomain::EXEMPTIONS,
        'Tax Credits' => TaxDomain::CREDITS,
        'Tax Losses' => TaxDomain::LOSSES,
        'Tax Provisions' => TaxDomain::PROVISIONS,
        'Tax Registration Monitoring' => TaxDomain::REGISTRATION_MONITORING,
        'Tax Optimization' => TaxDomain::OPTIMIZATION,
        'Tax Filing' => TaxDomain::FILING,
        'Tax Payment Tracking' => TaxDomain::PAYMENTS,
        'Tax Refunds' => TaxDomain::REFUNDS,
        'Tax Penalties' => TaxDomain::PENALTIES,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->travelTo('2026-12-22 09:00:00');
    }

    #[Test]
    public function every_matter_on_the_owners_list_has_a_key_and_a_name_in_both_languages(): void
    {
        $specification = (string) file_get_contents(base_path('../docs/specifications/MASTER_V4.md'));
        $section = explode("\n## 11.", explode("\n## 10. Smart Tax Compliance Center\n", $specification)[1])[0];
        preg_match_all('/^- (.+)\.$/m', $section, $asked);

        self::assertNotEmpty($asked[1]);
        self::assertSame(array_keys(self::AS_ASKED), $asked[1], 'The list the owner wrote and the one this test reads have parted.');
        self::assertEqualsCanonicalizing(array_values(self::AS_ASKED), TaxDomain::ALL);

        foreach (TaxDomain::ALL as $domain) {
            self::assertTrue(TaxDomain::valid($domain));
            self::assertNotSame($domain, TaxDomain::label($domain));
            self::assertMatchesRegularExpression('/\p{Arabic}/u', TaxDomain::labelAr($domain));
            self::assertContains(TaxDomain::group($domain), TaxDomain::GROUPS);
            self::assertContains(TaxDomain::waitsFor($domain), [TaxDomain::A_RULE, TaxDomain::A_SOURCE, TaxDomain::A_PERSON]);
        }

        self::assertFalse(TaxDomain::valid('stamp_duty'));
    }

    #[Test]
    public function no_two_matters_share_a_name(): void
    {
        $english = array_map(TaxDomain::label(...), TaxDomain::ALL);
        $arabic = array_map(TaxDomain::labelAr(...), TaxDomain::ALL);

        self::assertSame($english, array_unique($english));
        self::assertSame($arabic, array_unique($arabic));
    }

    #[Test]
    public function a_matter_nobody_has_approved_a_rule_on_is_not_covered_and_still_listed(): void
    {
        $coverage = $this->coverageOf($this->entity($this->country()));

        self::assertSame(TaxDomain::ALL, array_column($coverage, 'domain'));

        foreach ($coverage as $row) {
            self::assertSame(match (TaxDomain::waitsFor($row['domain'])) {
                TaxDomain::A_RULE => DomainCoverage::NOT_COVERED,
                TaxDomain::A_SOURCE => DomainCoverage::NO_SOURCE,
                TaxDomain::A_PERSON => DomainCoverage::NOTHING_RECORDED,
            }, $row['state'], $row['domain']);
            self::assertSame([], $row['rules']);
            self::assertArrayNotHasKey('figure', $row);
        }
    }

    #[Test]
    public function an_approved_rule_covers_its_own_matter_and_no_other(): void
    {
        $country = $this->country();
        $entity = $this->entity($country);
        $version = $this->approvedRule($country, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'SYN.vat');

        $coverage = array_column($this->coverageOf($entity), null, 'domain');

        self::assertSame(DomainCoverage::RULE_IN_FORCE, $coverage[TaxDomain::VAT]['state']);
        self::assertSame([$version->id], array_column($coverage[TaxDomain::VAT]['rules'], 'rule_version_id'));
        self::assertSame('Synthetica', $coverage[TaxDomain::VAT]['rules'][0]['place']);
        self::assertSame([TaxDomain::VAT], array_keys(array_filter($coverage, static fn (array $row): bool => $row['rules'] !== [])));
    }

    #[Test]
    public function a_draft_covers_nothing(): void
    {
        $country = $this->country();
        $this->approvedRule($country, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'SYN.vat', activate: false, publish: false);

        self::assertSame(DomainCoverage::NOT_COVERED, $this->stateOf($this->entity($country), TaxDomain::VAT));
    }

    #[Test]
    public function a_rule_covers_from_the_day_it_takes_effect(): void
    {
        $country = $this->country();
        $entity = $this->entity($country);
        $this->approvedRule($country, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'SYN.vat', effectiveFrom: '2026-07-01');

        self::assertSame(DomainCoverage::NOT_COVERED, $this->stateOf($entity, TaxDomain::VAT, '2026-06-30'));
        self::assertSame(DomainCoverage::RULE_IN_FORCE, $this->stateOf($entity, TaxDomain::VAT, '2026-07-01'));
    }

    #[Test]
    public function wages_and_duties_have_no_source_whatever_the_rules_say(): void
    {
        $country = $this->country();
        $this->approvedRule($country, RuleOutcome::RATE, ['rate' => '7', 'unit' => 'percent', 'tax' => TaxType::PAYROLL], key: 'payroll.standard', packCode: 'SYN.payroll');
        $coverage = array_column($this->coverageOf($this->entity($country)), null, 'domain');

        self::assertSame(DomainCoverage::NO_SOURCE, $coverage[TaxDomain::PAYROLL]['state']);
        self::assertCount(1, $coverage[TaxDomain::PAYROLL]['rules'], 'The rule is still named: the rate is known and the wages are not.');
        self::assertStringContainsString('payroll', (string) $coverage[TaxDomain::PAYROLL]['why']);
        self::assertStringContainsString('رواتب', (string) $coverage[TaxDomain::PAYROLL]['why_ar']);
        self::assertStringContainsString('customs', (string) $coverage[TaxDomain::CUSTOMS]['why']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function levels(): iterable
    {
        yield 'a state' => ['state', TaxDomain::STATE];
        yield 'a province' => ['province', TaxDomain::STATE];
        yield 'the federation' => ['federal', TaxDomain::FEDERAL];
    }

    #[Test]
    #[DataProvider('levels')]
    public function a_rate_covers_its_tax_and_the_level_that_charges_it(string $level, string $covered): void
    {
        $country = $this->country();
        $place = Jurisdiction::query()->create([
            'code' => 'XA-ONE', 'level' => $level, 'name' => 'Synthetic Place', 'name_ar' => 'مكان اصطناعي', 'country_code' => 'XA', 'parent_id' => $country->id,
        ]);
        $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '4', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], key: 'corporate_income.standard', packCode: 'SYN.cit');

        $covered = [TaxDomain::CORPORATE_INCOME, $covered];
        $rules = array_filter(array_column($this->coverageOf($this->entity($place)), 'rules', 'domain'));

        self::assertEqualsCanonicalizing($covered, array_keys($rules));
    }

    private function country(): Jurisdiction
    {
        return Jurisdiction::query()->firstOrCreate(
            ['code' => 'XA'], ['level' => 'country', 'name' => 'Synthetica', 'name_ar' => 'سينثيتيكا', 'country_code' => 'XA'],
        );
    }

    private function entity(Jurisdiction $home): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Synthetic Entity', 'name_ar' => 'كيان اصطناعي', 'country_code' => $home->country_code, 'jurisdiction_id' => $home->id, 'status' => 'active',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function coverageOf(LegalEntity $entity, string $on = '2026-12-22'): array
    {
        return app(LegalEntityContext::class)->runUnscoped(
            static fn (): array => (new DomainCoverage)->of($entity, CarbonImmutable::parse($on)),
        );
    }

    private function stateOf(LegalEntity $entity, string $domain, string $on = '2026-12-22'): string
    {
        return array_column($this->coverageOf($entity, $on), 'state', 'domain')[$domain];
    }
}
