<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Models\AccountRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/** Where an administrator says what an account is for. The rules of a role are tested with the checks that read it. */
final class AccountRoleAdminTest extends TestCase
{
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
    }

    #[Test]
    public function a_role_is_given_shown_and_taken_back_with_each_change_on_the_record(): void
    {
        $loan = (new MirroredBooks($this->first))->account('liability_non_current', 'Fixture bank loan', '250000');
        $admin = $this->admin([$this->first->id]);

        $this->actingAs($admin)->patchJson("/api/v1/admin/account-roles/{$loan->id}", ['role' => AccountRoles::LOAN_RECEIVED, 'note' => 'Fixture note'])
            ->assertOk()->assertJsonPath('data.role', AccountRoles::LOAN_RECEIVED);

        $body = $this->actingAs($admin)->getJson('/api/v1/admin/account-roles')->assertOk()->json();
        self::assertSame(['250000', AccountRoles::LOAN_RECEIVED, 'liability'], [
            $body['data']['accounts'][0]['code'], $body['data']['accounts'][0]['role'], $body['data']['accounts'][0]['group'],
        ]);
        self::assertSame(1, $body['meta']['named']);

        // The page says which of them take a permission of their own, and which one.
        $opens = array_column($body['meta']['roles'], 'opens_with', 'id');
        self::assertSame([Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS, Permissions::FINANCE_VIEW_STOCK_JOURNALS, null], [
            $opens[AccountRoles::LOAN_RECEIVED]['permission'], $opens[AccountRoles::STOCK_VALUATION]['permission'], $opens[AccountRoles::DEFERRED_REVENUE],
        ]);

        $this->actingAs($admin)->patchJson("/api/v1/admin/account-roles/{$loan->id}", ['role' => null])->assertOk();
        self::assertSame(0, AccountRole::query()->withoutGlobalScopes()->count());

        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'admin.account_role_assigned')->orderBy('id')->get();
        self::assertEquals([
            ['from' => null, 'to' => AccountRoles::LOAN_RECEIVED], ['from' => AccountRoles::LOAN_RECEIVED, 'to' => null],
        ], $log->map(static fn (AuditLog $row): array => $row->changes['role'])->all());
        self::assertSame([$this->first->id], $log->pluck('company_id')->unique()->all());
    }

    #[Test]
    public function a_role_that_cannot_sit_there_is_refused_in_both_languages(): void
    {
        $books = new MirroredBooks($this->first);
        $admin = $this->admin([$this->first->id]);

        foreach (['income' => AccountRoles::LOAN_RECEIVED, 'asset_cash' => AccountRoles::LOAN_GIVEN] as $type => $role) {
            $body = $this->actingAs($admin)->patchJson('/api/v1/admin/account-roles/'.$books->account($type, 'Fixture '.$type)->id, ['role' => $role])
                ->assertStatus(422)->assertJsonPath('error', 'role_does_not_fit')->json();
            self::assertNotSame('', $body['message_ar']);
        }

        $this->actingAs($admin)->patchJson('/api/v1/admin/account-roles/'.$books->account('equity', 'Fixture')->id, [])->assertStatus(422);
        self::assertSame(0, AccountRole::query()->withoutGlobalScopes()->count());
    }

    /** A chart that is not theirs is not there, whether it is asked for by company or by account. */
    #[Test]
    public function an_administrator_reaches_only_the_companies_they_were_given(): void
    {
        $theirs = (new MirroredBooks($this->second))->account('equity', 'Second capital');
        $admin = $this->admin([$this->first->id]);

        $this->actingAs($admin)->getJson('/api/v1/admin/account-roles?company_id='.$this->second->id)->assertNotFound();
        $this->actingAs($admin)->patchJson("/api/v1/admin/account-roles/{$theirs->id}", ['role' => AccountRoles::OWNER_CAPITAL])->assertNotFound();
        $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::FINANCE_VIEW], [$this->second->id]))
            ->getJson('/api/v1/admin/account-roles')->assertForbidden();
        self::assertSame(0, AccountRole::query()->withoutGlobalScopes()->count());
    }

    /** @param  list<int>  $companyIds */
    private function admin(array $companyIds): User
    {
        return $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS], $companyIds);
    }
}
