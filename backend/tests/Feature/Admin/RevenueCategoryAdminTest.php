<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Domain\Business\RevenueCategory;
use App\Domain\Business\RevenueClassification;
use App\Models\AccountingAccount;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\RevenueAccountCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The screen an administrator classifies their income accounts from.
 *
 * The income twin of {@see ExpenseCategoryAdminTest}, built for V3 §37's revenue-category budgets.
 * §26 forbids hardcoded account numbers and asks for mappings built against the actual chart, so
 * this mapping is something a person maintains rather than something the sync derives — and the way
 * that goes wrong is an administrator reaching a chart that is not theirs.
 *
 * One difference from the expense screen is asserted here rather than assumed: no revenue category
 * is a disclosure boundary, so every category is readable and the audit entry claims no boundary
 * move. The day a section names one, `RevenueCategoryLabelTest` fails first.
 */
final class RevenueCategoryAdminTest extends TestCase
{
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $this->first = $first;
        $this->second = $second;
    }

    // ── Reading the chart ───────────────────────────────────────────────────────────────

    #[Test]
    public function the_chart_lists_every_income_account_and_says_which_are_unclassified(): void
    {
        $this->account($this->first, '4000', 'income');
        $this->account($this->first, '4100', 'income');
        $this->account($this->first, '4900', 'income_other');
        // Not an income account, so not on this screen at all.
        $this->account($this->first, '6100', 'expense', group: 'expense');

        $body = $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/revenue-categories')
            ->assertOk()
            ->json();

        self::assertSame(['4000', '4100', '4900'], array_column($body['data']['accounts'], 'code'));
        self::assertSame(3, $body['meta']['unclassified']);
        self::assertSame(['unclassified', 'unclassified', 'unclassified'], array_column($body['data']['accounts'], 'source'));
    }

    #[Test]
    public function every_category_is_readable_and_only_one_is_discoverable(): void
    {
        $body = $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/revenue-categories')
            ->assertOk()
            ->json();

        $byId = collect($body['meta']['categories'])->keyBy('id');

        self::assertCount(count(RevenueCategory::all()), $body['meta']['categories']);

        foreach ($byId as $id => $category) {
            self::assertTrue($category['readable_by_you'], "{$id} is withheld from an administrator");
            self::assertNull($category['permission'], "{$id} has acquired a permission of its own");
            self::assertNotSame('', $category['label']);
            self::assertNotSame('', $category['label_ar']);
            self::assertNotSame('', $category['description']);
            self::assertNotSame('', $category['description_ar']);
        }

        self::assertTrue($byId[RevenueCategory::OTHER_INCOME]['discoverable']);
        self::assertFalse($byId[RevenueCategory::PRODUCT_SALES]['discoverable']);
    }

    // ── Classifying ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_administrator_classifies_an_account_and_the_chart_then_says_so(): void
    {
        $account = $this->account($this->first, '4000', 'income');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/revenue-categories/{$account->id}", [
                'category' => RevenueCategory::PRODUCT_SALES,
                'note' => 'Pharmacy counter sales',
            ])
            ->assertOk()
            ->assertJsonPath('data.category', RevenueCategory::PRODUCT_SALES)
            ->assertJsonPath('data.source', 'manual');

        $body = $this->actingAs($this->admin())->getJson('/api/v1/admin/revenue-categories')->assertOk()->json();

        self::assertSame(RevenueCategory::PRODUCT_SALES, $body['data']['accounts'][0]['category']);
        self::assertSame(0, $body['meta']['unclassified']);
    }

    #[Test]
    public function a_category_outside_the_catalogue_is_rejected_by_validation(): void
    {
        $account = $this->account($this->first, '4000', 'income');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/revenue-categories/{$account->id}", ['category' => 'donations'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category');
    }

    #[Test]
    public function an_account_odoo_does_not_call_income_is_refused_with_a_reason(): void
    {
        $expense = $this->account($this->first, '6100', 'expense', group: 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/revenue-categories/{$expense->id}", ['category' => RevenueCategory::PRODUCT_SALES])
            ->assertStatus(422)
            ->assertJsonPath('error', 'not_an_income_account')
            ->assertJsonStructure(['message', 'message_ar']);
    }

    // ── The boundary ────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_administrator_cannot_see_a_company_they_were_not_granted(): void
    {
        $this->account($this->second, '4000', 'income');

        $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/revenue-categories?company_id='.$this->second->id)
            ->assertNotFound();
    }

    #[Test]
    public function an_administrator_cannot_classify_an_account_of_a_company_they_were_not_granted(): void
    {
        $theirs = $this->account($this->second, '4000', 'income');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/revenue-categories/{$theirs->id}", ['category' => RevenueCategory::PRODUCT_SALES])
            ->assertNotFound();

        self::assertSame(
            'unclassified',
            RevenueClassification::forCompany($this->second)[$theirs->id]['source'],
        );
        self::assertSame(0, RevenueAccountCategory::query()->withoutGlobalScopes()->count());
    }

    /**
     * The case `CompanyContext` separates configuration from analysis for.
     *
     * The caller's analytical scope is company A, and the account they are classifying belongs to
     * company B. Resolved through `CompanyScope` this is a 404, which would make the screen unable
     * to save a chart it had just displayed. Twice, because the first write is a create and the
     * second is the update whose lookup the ambient scope would have missed.
     */
    #[Test]
    public function an_administrator_granted_two_companies_classifies_the_one_they_are_not_looking_at(): void
    {
        $theirs = $this->account($this->second, '4000', 'income');

        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($user)
            ->patchJson("/api/v1/admin/revenue-categories/{$theirs->id}", ['category' => RevenueCategory::PRODUCT_SALES])
            ->assertOk();

        $this->actingAs($user)
            ->patchJson("/api/v1/admin/revenue-categories/{$theirs->id}", ['category' => RevenueCategory::COMMISSION])
            ->assertOk();

        self::assertSame(
            RevenueCategory::COMMISSION,
            RevenueClassification::forCompany($this->second)[$theirs->id]['category'],
        );
    }

    #[Test]
    public function an_account_from_another_odoo_connection_sharing_a_code_is_not_reachable(): void
    {
        $other = OdooConnection::query()->create([
            'name' => 'Second connection',
            'base_url' => 'https://second.odoo.com',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $elsewhere = Company::query()->create([
            'odoo_connection_id' => $other->id,
            'odoo_id' => 1,
            'name' => 'First Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 1,
        ]);

        $account = $this->account($elsewhere, '4000', 'income');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/revenue-categories/{$account->id}", ['category' => RevenueCategory::PRODUCT_SALES])
            ->assertNotFound();
    }

    #[Test]
    public function settings_permission_is_required_to_classify(): void
    {
        $account = $this->account($this->first, '4000', 'income');
        $reader = $this->userWith([Permissions::ADMIN_VIEW], [$this->first->id]);

        $this->actingAs($reader)
            ->getJson('/api/v1/admin/revenue-categories')
            ->assertForbidden();

        $this->actingAs($reader)
            ->patchJson("/api/v1/admin/revenue-categories/{$account->id}", ['category' => RevenueCategory::PRODUCT_SALES])
            ->assertForbidden();
    }

    // ── Discovery ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function discovery_classifies_what_odoo_identifies_and_reports_what_it_did(): void
    {
        $this->account($this->first, '4900', 'income_other');
        $this->account($this->first, '4000', 'income');

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/revenue-categories/discover')
            ->assertOk()
            ->assertJsonPath('data.added', 1)
            ->assertJsonPath('data.corrected', 0)
            ->assertJsonPath('data.left_alone', 0)
            ->assertJsonStructure(['meta' => ['note', 'note_ar']]);

        self::assertSame(
            RevenueCategory::OTHER_INCOME,
            RevenueClassification::forCompany($this->first)[
                AccountingAccount::query()->withoutGlobalScopes()->where('code', '4900')->sole()->id
            ]['category'],
        );
    }

    /** A sync that undid an administrator's decision every night would be a bug that looks haunted. */
    #[Test]
    public function discovery_leaves_an_administrators_own_choice_alone(): void
    {
        $account = $this->account($this->first, '4900', 'income_other');

        RevenueClassification::assign($this->first, $account, RevenueCategory::FINANCIAL_INCOME);

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/revenue-categories/discover')
            ->assertOk()
            ->assertJsonPath('data.added', 0)
            ->assertJsonPath('data.left_alone', 1);

        self::assertSame(
            RevenueCategory::FINANCIAL_INCOME,
            RevenueClassification::forCompany($this->first)[$account->id]['category'],
        );
    }

    // ── The audit trail ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_classification_is_audited_against_the_company_whose_chart_it_changed(): void
    {
        $account = $this->account($this->first, '4000', 'income');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/revenue-categories/{$account->id}", ['category' => RevenueCategory::PRODUCT_SALES])
            ->assertOk();

        $entry = AuditLog::query()->where('action', 'admin.revenue_category_assigned')->sole();

        self::assertSame((int) $this->first->id, (int) $entry->company_id);
        self::assertSame('4000', $entry->context['account_code']);
        self::assertSame(RevenueCategory::OTHER, $entry->changes['category']['from']);
        self::assertSame(RevenueCategory::PRODUCT_SALES, $entry->changes['category']['to']);

        // No disclosure flag, because no revenue category is a disclosure boundary. The expense
        // twin carries one and this deliberately does not.
        self::assertArrayNotHasKey('changes_disclosure', $entry->context);
    }

    #[Test]
    public function discovery_is_audited_against_the_company_it_ran_for(): void
    {
        $this->account($this->first, '4900', 'income_other');

        $this->actingAs($this->admin())->postJson('/api/v1/admin/revenue-categories/discover')->assertOk();

        $entry = AuditLog::query()->where('action', 'admin.revenue_categories_discovered')->sole();

        self::assertSame((int) $this->first->id, (int) $entry->company_id);
        self::assertSame(1, $entry->context['added']);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    private function admin(): User
    {
        return $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS],
            [$this->first->id],
        );
    }

    private function account(
        Company $company,
        string $code,
        string $accountType,
        string $group = 'income',
    ): AccountingAccount {
        return AccountingAccount::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id,
            'odoo_id' => crc32($company->id.'-'.$code),
            'company_id' => $company->id,
            'code' => $code,
            'name' => 'Account '.$code,
            'account_type' => $accountType,
            'internal_group' => $group,
            'reconcile' => false,
            'deprecated' => false,
            'synced_at' => now(),
        ]);
    }
}
