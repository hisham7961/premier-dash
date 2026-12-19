<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Models\AccountingAccount;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\ExpenseAccountCategory;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The screen an administrator classifies their chart of accounts from.
 *
 * V3 §26 forbids hardcoded account numbers and asks for mappings built against the actual chart,
 * which means the mapping is something a person maintains rather than something the sync derives.
 * These tests are about the two ways that goes wrong: an administrator reaching a chart that is
 * not theirs, and a classification changing a disclosure boundary without leaving a trace.
 */
final class ExpenseCategoryAdminTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();

        $this->connection = $connection;
        $this->first = $first;
        $this->second = $second;
    }

    // ── Reading the chart ───────────────────────────────────────────────────────────────

    #[Test]
    public function the_chart_lists_every_expense_account_and_says_which_are_unclassified(): void
    {
        $this->account($this->first, '5000', 'expense_direct_cost');
        $this->account($this->first, '6100', 'expense');
        $this->account($this->first, '6200', 'expense');
        // Not an expense account, so not on this screen at all.
        $this->account($this->first, '4000', 'income', group: 'income');

        $body = $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/expense-categories')
            ->assertOk()
            ->json();

        self::assertSame(['5000', '6100', '6200'], array_column($body['data']['accounts'], 'code'));
        self::assertSame(3, $body['meta']['unclassified']);
        self::assertSame(['unclassified', 'unclassified', 'unclassified'], array_column($body['data']['accounts'], 'source'));
    }

    #[Test]
    public function the_catalogue_says_which_categories_this_administrator_may_read(): void
    {
        $body = $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/expense-categories')
            ->assertOk()
            ->json();

        $byId = collect($body['meta']['categories'])->keyBy('id');

        // An administrator may configure the payroll boundary without standing inside it. Saying
        // so on the screen is the difference between a category they chose not to look at and one
        // they cannot.
        self::assertFalse($byId[ExpenseCategory::PAYROLL]['readable_by_you']);
        self::assertTrue($byId[ExpenseCategory::RENT]['readable_by_you']);
        self::assertSame(Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, $byId[ExpenseCategory::PAYROLL]['permission']);
        self::assertNull($byId[ExpenseCategory::RENT]['permission']);
    }

    #[Test]
    public function an_administrator_who_may_read_payroll_is_told_so(): void
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES],
            [$this->first->id],
        );

        $body = $this->actingAs($user)->getJson('/api/v1/admin/expense-categories')->assertOk()->json();

        self::assertTrue(collect($body['meta']['categories'])->keyBy('id')[ExpenseCategory::PAYROLL]['readable_by_you']);
    }

    #[Test]
    public function every_category_carries_both_languages_and_a_description(): void
    {
        $body = $this->actingAs($this->admin())->getJson('/api/v1/admin/expense-categories')->assertOk()->json();

        self::assertCount(count(ExpenseCategory::all()), $body['meta']['categories']);

        foreach ($body['meta']['categories'] as $category) {
            self::assertNotSame('', $category['label']);
            self::assertNotSame('', $category['label_ar']);
            self::assertNotSame('', $category['description']);
            self::assertNotSame('', $category['description_ar']);
        }
    }

    // ── Classifying ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_administrator_classifies_an_account_and_the_chart_then_says_so(): void
    {
        $account = $this->account($this->first, '6200', 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", [
                'category' => ExpenseCategory::PAYROLL,
                'note' => 'Salaries and end-of-service',
            ])
            ->assertOk()
            ->assertJsonPath('data.category', ExpenseCategory::PAYROLL)
            ->assertJsonPath('data.source', 'manual');

        $body = $this->actingAs($this->admin())->getJson('/api/v1/admin/expense-categories')->assertOk()->json();

        self::assertSame(ExpenseCategory::PAYROLL, $body['data']['accounts'][0]['category']);
        self::assertSame(0, $body['meta']['unclassified']);
    }

    #[Test]
    public function a_category_outside_the_catalogue_is_rejected_by_validation(): void
    {
        $account = $this->account($this->first, '6200', 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", ['category' => 'bonuses'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category');
    }

    #[Test]
    public function an_account_odoo_does_not_call_an_expense_is_refused_with_a_reason(): void
    {
        $revenue = $this->account($this->first, '4000', 'income', group: 'income');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$revenue->id}", ['category' => ExpenseCategory::PAYROLL])
            ->assertStatus(422)
            ->assertJsonPath('error', 'not_an_expense_account')
            ->assertJsonStructure(['message', 'message_ar']);
    }

    // ── The boundary ────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_administrator_cannot_see_a_company_they_were_not_granted(): void
    {
        $this->account($this->second, '6100', 'expense');

        $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/expense-categories?company_id='.$this->second->id)
            ->assertNotFound();
    }

    #[Test]
    public function an_administrator_cannot_classify_an_account_of_a_company_they_were_not_granted(): void
    {
        $theirs = $this->account($this->second, '6100', 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$theirs->id}", ['category' => ExpenseCategory::PAYROLL])
            ->assertNotFound();

        // The account is still listed in company B's own chart — `forCompany` reports every
        // expense account, classified or not — but nothing was written against it. `unclassified`
        // is the source of an account nobody has decided about, which is what the refused request
        // must have left behind.
        self::assertSame(
            'unclassified',
            ExpenseClassification::forCompany($this->second)[$theirs->id]['source'],
        );
        self::assertSame(0, ExpenseAccountCategory::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function an_administrator_granted_two_companies_classifies_the_one_they_are_not_looking_at(): void
    {
        // The case `CompanyContext` separates configuration from analysis for. The caller's
        // analytical scope is company A — they named no `companies` parameter, so §7 narrowed it
        // to one — and the account they are classifying belongs to company B. Resolved through
        // `CompanyScope` this is a 404, which would make the screen unable to save a chart it had
        // just displayed.
        $theirs = $this->account($this->second, '6100', 'expense');

        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($user)
            ->patchJson("/api/v1/admin/expense-categories/{$theirs->id}", ['category' => ExpenseCategory::RENT])
            ->assertOk();

        // And again, because the first write is a create and the second is the update whose lookup
        // the ambient scope would have missed.
        $this->actingAs($user)
            ->patchJson("/api/v1/admin/expense-categories/{$theirs->id}", ['category' => ExpenseCategory::UTILITIES])
            ->assertOk();

        self::assertSame(
            ExpenseCategory::UTILITIES,
            ExpenseClassification::forCompany($this->second)[$theirs->id]['category'],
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

        $account = $this->account($elsewhere, '6100', 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", ['category' => ExpenseCategory::RENT])
            ->assertNotFound();
    }

    #[Test]
    public function settings_permission_is_required_to_classify(): void
    {
        $account = $this->account($this->first, '6200', 'expense');
        $reader = $this->userWith([Permissions::ADMIN_VIEW], [$this->first->id]);

        $this->actingAs($reader)
            ->getJson('/api/v1/admin/expense-categories')
            ->assertForbidden();

        $this->actingAs($reader)
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", ['category' => ExpenseCategory::RENT])
            ->assertForbidden();
    }

    // ── Discovery ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function discovery_classifies_what_odoo_identifies_and_reports_what_it_did(): void
    {
        $this->account($this->first, '5000', 'expense_direct_cost');
        $this->account($this->first, '6900', 'expense_depreciation');
        $this->account($this->first, '6100', 'expense');

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/expense-categories/discover')
            ->assertOk()
            ->assertJsonPath('data.added', 2)
            ->assertJsonPath('data.corrected', 0)
            ->assertJsonPath('data.left_alone', 0)
            ->assertJsonStructure(['meta' => ['note', 'note_ar']]);
    }

    // ── The audit trail ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_classification_that_moves_the_payroll_boundary_says_so_in_the_audit_log(): void
    {
        $account = $this->account($this->first, '6200', 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", ['category' => ExpenseCategory::PAYROLL])
            ->assertOk();

        $entry = AuditLog::query()->where('action', 'admin.expense_category_assigned')->sole();

        self::assertSame((int) $this->first->id, (int) $entry->company_id);
        self::assertSame('6200', $entry->context['account_code']);
        self::assertTrue($entry->context['changes_disclosure']);
        self::assertSame(ExpenseCategory::OTHER, $entry->changes['category']['from']);
        self::assertSame(ExpenseCategory::PAYROLL, $entry->changes['category']['to']);
    }

    #[Test]
    public function taking_payroll_off_an_account_is_recorded_as_moving_the_boundary_too(): void
    {
        // Both directions matter. Reclassifying payroll as administrative shows payroll lines to
        // readers who could not see them an hour earlier, and the log has to be able to answer
        // why.
        $account = $this->account($this->first, '6200', 'expense');
        ExpenseClassification::assign($this->first, $account, ExpenseCategory::PAYROLL);

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", ['category' => ExpenseCategory::ADMINISTRATIVE])
            ->assertOk();

        $entry = AuditLog::query()->where('action', 'admin.expense_category_assigned')->sole();

        self::assertTrue($entry->context['changes_disclosure']);
        self::assertSame(ExpenseCategory::PAYROLL, $entry->changes['category']['from']);
    }

    #[Test]
    public function an_ordinary_reclassification_is_logged_without_claiming_to_move_a_boundary(): void
    {
        $account = $this->account($this->first, '6100', 'expense');

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/expense-categories/{$account->id}", ['category' => ExpenseCategory::RENT])
            ->assertOk();

        $entry = AuditLog::query()->where('action', 'admin.expense_category_assigned')->sole();

        self::assertFalse($entry->context['changes_disclosure']);
    }

    #[Test]
    public function discovery_is_audited_against_the_company_it_ran_for(): void
    {
        $this->account($this->first, '5000', 'expense_direct_cost');

        $this->actingAs($this->admin())->postJson('/api/v1/admin/expense-categories/discover')->assertOk();

        $entry = AuditLog::query()->where('action', 'admin.expense_categories_discovered')->sole();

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
        string $group = 'expense',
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
