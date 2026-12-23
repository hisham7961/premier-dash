<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * One legal entity with one verified company, two markets and one mirrored product, reached the way
 * a person reaches them: through the API, as somebody who may keep files and somebody who may only
 * read them.
 */
trait KeepsProductFiles
{
    use BuildsAnApprovedRule;

    private OdooConnection $connection;

    private Company $company;

    private Company $otherCompany;

    private LegalEntity $entity;

    private Jurisdiction $here;

    private Jurisdiction $there;

    private Product $product;

    private User $clerk;

    private User $reader;

    private function startWithOneProduct(): void
    {
        $this->seedPermissions();
        [$this->connection, $this->company, $this->otherCompany] = $this->seedCompanies();

        $this->here = $this->market('KW', 'Kuwait', 'الكويت');
        $this->there = $this->market('AE', 'United Arab Emirates', 'الإمارات');
        $this->entity = $this->entityFor($this->company, 'Synthetic Trading', $this->here);
        $this->product = $this->mirrored($this->company, 501);

        $this->clerk = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            // What the upgrade gave whoever kept obligations.
            Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_PREPARE_CALCULATIONS, Permissions::TAX_PREPARE_RETURNS,
        ], [(int) $this->company->id]);

        $this->reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
    }

    private function market(string $code, string $name, string $arabic): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => $name,
            'name_ar' => $arabic, 'coverage_status' => 'active', 'is_active' => true,
        ]);
    }

    private function regulator(Jurisdiction $market): LegalAuthority
    {
        return LegalAuthority::query()->firstOrCreate(
            ['jurisdiction_id' => $market->id, 'code' => 'regulator_'.strtolower((string) $market->code)],
            ['kind' => 'regulator', 'name' => 'A product regulator', 'name_ar' => 'جهة تنظيم المنتجات'],
        );
    }

    private function entityFor(Company $company, string $name, Jurisdiction $home): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name, 'country_code' => $home->country_code, 'jurisdiction_id' => $home->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    /** @param  array<string, mixed>  $attributes */
    private function mirrored(Company $company, int $odooId, array $attributes = []): Product
    {
        return Product::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => $odooId,
            'name' => 'Synthetic cream '.$odooId,
            'default_code' => 'SYN-'.$odooId,
            'active' => true,
            ...$attributes,
        ]);
    }

    /** Ask as somebody, forgetting whoever asked before. */
    private function ask(User $as, string $method, string $path, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as, 'sanctum')->json($method, '/api/v1/legal/'.$path, $body);
    }

    /** Open a file and answer with its id. */
    private function openFile(?Jurisdiction $market = null, string $role = 'importer', ?Product $product = null): int
    {
        $product ??= $this->product;

        return (int) $this->ask($this->clerk, 'POST', "products/{$product->id}/files", [
            'legal_entity_id' => $this->entity->id,
            'company_id' => $this->company->id,
            'jurisdiction_id' => ($market ?? $this->here)->id,
            'role' => $role,
        ])->assertCreated()->json('data.id');
    }

    /** Open a file, record that the market was researched and that the regulator approved it. */
    private function registeredFile(?Jurisdiction $market = null, array $paper = []): int
    {
        $market ??= $this->here;
        $file = $this->openFile($market);

        $this->ask($this->clerk, 'PATCH', "product-files/{$file}", ['research_state' => 'researched'])->assertOk();
        $this->ask($this->clerk, 'POST', "product-files/{$file}/documents", [
            'kind' => 'market_registration', 'status' => 'approved', 'number' => 'SYN-REG-1',
            'authority_id' => $this->regulator($market)->id, 'decided_on' => '2026-01-10',
            'effective_from' => '2026-01-10', 'expires_on' => '2028-01-10', ...$paper,
        ])->assertCreated();

        return $file;
    }

    /**
     * A rule in force in a market that asks something of a product.
     *
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $more  the named arguments of `approvedRule`
     */
    private function productRule(Jurisdiction $market, array $outcome, array $more = []): int
    {
        static $sequence = 0;
        $sequence++;

        return (int) $this->approvedRule($market, 'product_requirement', $outcome, ...[
            'key' => 'fixture.product.rule_'.$sequence,
            'packCode' => 'FIX.product_'.$sequence,
            'topic' => 'sector_specific',
            ...$more,
        ])->id;
    }

    /**
     * Several rules in one market. One market has one pack on a topic, and publishing closes it, so
     * the last rule is the one that publishes.
     *
     * @param  list<array<string, mixed>>  $outcomes
     * @return list<int>
     */
    private function productRules(Jurisdiction $market, array $outcomes): array
    {
        $last = array_key_last($outcomes);

        return array_map(fn (int $index): int => $this->productRule($market, $outcomes[$index], [
            'packCode' => 'FIX.products_'.strtolower((string) $market->code),
            'publish' => $index === $last,
        ]), array_keys($outcomes));
    }

    /** Somebody with the authority decides an approval on exactly what was asked. */
    private function decided(int $approvalId, User $by): void
    {
        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($approvalId);

        [$row, $problems] = app(ApprovalGate::class)->approve(
            $approvalId, $by, (string) $approval->payload_digest, null, 'a qualified reviewer',
        );

        self::assertSame([], $problems);
        self::assertNotNull($row);
    }

    /** @param  list<string>  $also */
    private function approverOf(array $also = []): User
    {
        return $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS,
            // What the upgrade gave whoever approved actions.
            Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_REVIEW_CALCULATIONS, Permissions::TAX_APPROVE_RETURNS, ...$also,
        ], [(int) $this->company->id]);
    }
}
