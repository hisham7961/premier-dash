<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\MirroredBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * A finding points at records. It does not copy them.
 *
 * The sweep reads customers, products, categories and the words typed on a document in order to
 * decide what a rule says about a sale. None of that belongs in what it stores, because a finding is
 * read by people who may not open those records, is quoted to advisers, and outlives the document.
 * So the words are planted here on every record the engine reads, and then looked for everywhere the
 * engine writes and answers.
 */
final class HistoricalAuditPrivacyTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    private const PLANTED = [
        'Planted Customer Name', 'planted.person@example.test', '+965 5550 1234', 'PLANTEDVAT123',
        'Planted Product Category', 'PLANTED-SKU', 'Planted wording on the line', 'PLANTED/INV/1', 'Planted customer reference',
    ];

    /** Everything a piece of evidence may consist of: a kind, an identifier, a date or a count. */
    private const EVIDENCE_KEYS = [
        'kind', 'rule_key', 'rule_version_id', 'rule_version_ids', 'effective_date', 'edge', 'period_key',
        'rules_resolved_on', 'rules', 'sale_shapes', 'sale_shapes_undecided', 'earliest_mirrored_document',
        'periods_not_examined', 'formation_on_record', 'periods_before_formation',
    ];

    /** Which version decided which days, and nothing about a sale it decided. */
    private const RULE_KEYS = ['rule_key', 'rule_version_id', 'from', 'to'];

    private Company $company;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();

        $jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE', 'level' => 'country', 'country_code' => 'AE', 'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Privacy Fixture FZ-LLC', 'country_code' => 'AE', 'jurisdiction_id' => $jurisdiction->id,
            'functional_currency' => 'KWD', 'formation_date' => '2025-02-01',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id, 'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);

        $this->approvedRule($jurisdiction, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'vat'], key: 'vat.standard');
        $this->plantedSale();
        (new MirroredBooks($this->company, 990_000))->readEverything();
        NothingSoldBefore::of((int) $this->entity->id);
    }

    #[Test]
    public function nothing_a_sweep_stores_repeats_a_word_from_the_documents_it_read(): void
    {
        $this->sweep($this->everything());

        $findings = DB::table('legal_audit_findings')->get();
        self::assertGreaterThanOrEqual(3, $findings->count(), 'The fixture is meant to produce several kinds of finding.');

        foreach ($findings as $finding) {
            foreach (json_decode((string) $finding->evidence, true) as $evidence) {
                self::assertSame([], array_values(array_diff(array_keys($evidence), self::EVIDENCE_KEYS)), 'Evidence holds something other than a reference, a date or a count.');

                foreach ($evidence['rules'] ?? [] as $rule) {
                    self::assertEqualsCanonicalizing(self::RULE_KEYS, array_keys($rule));
                }
            }
        }

        $stored = json_encode([
            $findings, DB::table('legal_audit_runs')->get(), DB::table('legal_audit_periods')->get(),
            DB::table('audit_logs')->get(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        self::assertNothingPlantedIn((string) $stored);
    }

    /** Even for a reader who holds every grant: the answer is not where those records are opened. */
    #[Test]
    public function nothing_the_audit_answers_with_repeats_one_either(): void
    {
        $reader = $this->everything();
        $runId = $this->sweep($reader);
        $base = '/api/v1/legal/entities/'.$this->entity->id.'/audit-runs';

        foreach ([$base, $base.'/'.$runId] as $url) {
            $body = $this->actingAs($reader)->getJson($url)->assertOk()->getContent();
            self::assertNothingPlantedIn((string) json_encode(json_decode((string) $body, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }

    private function sweep(User $reader): int
    {
        return (int) $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$this->entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::QUARTER, 'from' => '2024-10-01', 'to' => '2026-03-31',
            ])->assertCreated()->json('data.id');
    }

    private function everything(): User
    {
        return $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_PREPARE_CALCULATIONS,
        ], [(int) $this->company->id]);
    }

    private function plantedSale(): void
    {
        $connectionId = (int) $this->company->odoo_connection_id;
        $customer = $this->aCustomer($connectionId, (int) $this->company->id, country: 'AE', taxNumber: 'PLANTEDVAT123');
        $product = $this->aProduct($connectionId, category: 'Planted Product Category', reference: 'PLANTED-SKU');

        DB::table('partners')->where('odoo_id', $customer)->update([
            'name' => 'Planted Customer Name', 'display_name' => 'Planted Customer Name',
            'email' => 'planted.person@example.test', 'phone' => '+965 5550 1234',
        ]);

        $sale = $this->aSale(
            connectionId: $connectionId, companyId: (int) $this->company->id, moveType: 'out_invoice',
            base: '1000.000', tax: '50.000', date: '2026-02-15', on: ['customer' => $customer, 'product' => $product],
        );

        DB::table('invoices')->where('odoo_id', $sale)->update([
            'name' => 'PLANTED/INV/1', 'partner_name' => 'Planted Customer Name', 'ref' => 'Planted customer reference',
        ]);
        DB::table('invoice_items')->where('odoo_id', $sale)->update(['name' => 'Planted wording on the line']);
    }

    private static function assertNothingPlantedIn(string $text): void
    {
        self::assertNotSame('', $text);

        foreach (self::PLANTED as $word) {
            self::assertStringNotContainsString($word, $text);
        }
    }
}
