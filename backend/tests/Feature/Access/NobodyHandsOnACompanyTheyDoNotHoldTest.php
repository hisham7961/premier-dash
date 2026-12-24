<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Nobody gives, changes or reads for a company what they do not hold themselves. An owner may. */
final class NobodyHandsOnACompanyTheyDoNotHoldTest extends TestCase
{
    use RefreshDatabase;

    private const USERS = '/api/v1/admin/users';

    private const COMPANIES = '/api/v1/admin/companies/';

    private Company $mine;

    private Company $alsoMine;

    private OdooConnection $otherAccount;

    private Company $theirs;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->mine, $this->alsoMine, $this->otherAccount, $this->theirs] = $this->seedTwoConnections();
        $this->theirs->forceFill(['name' => 'Invented Elsewhere', 'legal_name' => 'Invented Legal Name', 'vat' => 'INVENTED-0001'])->save();
        $this->otherAccount->forceFill(['name' => 'Invented Account'])->save();
        $this->admin = $this->withASecondFactor($this->userWith([
            Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::ADMIN_MANAGE_COMPANIES, Permissions::SALES_VIEW,
        ], [$this->mine->id, $this->alsoMine->id]));
        $this->owner = $this->withASecondFactor($this->userWith([], [], true));
    }

    // ── Giving ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_administrator_does_not_open_another_company_to_themselves(): void
    {
        $this->asks($this->admin, $this->admin, [$this->mine->id, $this->alsoMine->id, $this->theirs->id])->assertUnprocessable()->assertJsonPath('error', 'own_account');

        self::assertSame([$this->mine->id, $this->alsoMine->id], $this->companiesOf($this->admin));
    }

    #[Test]
    public function nor_do_they_take_one_from_themselves_while_a_form_that_changes_none_is_accepted(): void
    {
        $this->asks($this->admin, $this->admin, [$this->mine->id])->assertUnprocessable()->assertJsonPath('error', 'own_account');
        $this->asks($this->admin, $this->admin, [$this->alsoMine->id, $this->mine->id])->assertOk();

        self::assertSame([$this->mine->id, $this->alsoMine->id], $this->companiesOf($this->admin));
    }

    #[Test]
    public function they_do_not_open_it_to_a_colleague_and_an_unknown_number_is_answered_in_the_same_words(): void
    {
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->mine->id]);
        $others = $this->asks($this->admin, $colleague, [$this->mine->id, $this->theirs->id])->assertUnprocessable()->assertJsonPath('error', 'company_not_held');
        $nobodys = $this->asks($this->admin, $colleague, [$this->mine->id, 987654])->assertUnprocessable();

        self::assertSame($nobodys->json(), $others->json());
        self::assertNotSame($others->json('message'), $others->json('message_ar'));
        self::assertSame([$this->mine->id], $this->companiesOf($colleague));
    }

    #[Test]
    public function they_do_not_open_it_to_a_new_account_whose_password_they_choose(): void
    {
        $this->actingAs($this->admin)->postJson(self::USERS, $this->newAccount([$this->mine->id, $this->theirs->id]))->assertUnprocessable()->assertJsonPath('error', 'company_not_held');
        self::assertFalse(User::query()->where('username', 'invented-person')->exists());

        $this->actingAs($this->admin)->postJson(self::USERS, $this->newAccount([$this->mine->id]))->assertCreated();
        self::assertSame([$this->mine->id], $this->companiesOf(User::query()->where('username', 'invented-person')->sole()));
    }

    #[Test]
    public function what_they_hold_they_open_and_close_to_a_colleague(): void
    {
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->mine->id]);

        $this->asks($this->admin, $colleague, [$this->alsoMine->id])->assertOk();

        self::assertSame([$this->alsoMine->id], $this->companiesOf($colleague));
    }

    #[Test]
    public function an_owner_opens_every_company_and_is_told_of_a_number_that_is_none(): void
    {
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->mine->id]);
        $this->asks($this->owner, $colleague, [$this->mine->id, $this->theirs->id])->assertOk()->assertJsonPath('data.other_companies', 0);

        self::assertSame([$this->mine->id, $this->theirs->id], $this->companiesOf($colleague));
        $this->asks($this->owner, $colleague, [987654])->assertUnprocessable()->assertJsonValidationErrors('company_ids.0');
    }

    // ── What a form does not show stays ───────────────────────────────────────────────

    #[Test]
    public function a_company_the_administrator_cannot_see_is_kept_counted_and_not_named(): void
    {
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->mine->id, $this->theirs->id]);

        $list = $this->actingAs($this->admin)->getJson(self::USERS)->assertOk();
        $row = collect($list->json('data'))->firstWhere('id', $colleague->id);
        self::assertSame([[$this->mine->id], 1], [array_column($row['companies'], 'id'), $row['other_companies']]);
        self::assertSame([$this->mine->id, $this->alsoMine->id], collect($list->json('meta.companies'))->pluck('id')->sort()->values()->all());
        self::assertStringNotContainsString('Invented Elsewhere', (string) $list->getContent());

        // The form sends back what it was shown.
        $saved = $this->asks($this->admin, $colleague, [])->assertOk()->assertJsonPath('data.other_companies', 1);
        self::assertStringNotContainsString('Invented Elsewhere', (string) $saved->getContent());
        self::assertSame([$this->theirs->id], $this->companiesOf($colleague));
    }

    #[Test]
    public function the_page_of_one_persons_permissions_names_no_company_or_account_its_reader_does_not_hold(): void
    {
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->mine->id, $this->theirs->id]);

        $sheet = $this->actingAs($this->admin)->getJson(self::USERS.'/'.$colleague->id.'/permissions')->assertOk()->assertJsonPath('data.reach.other_companies', 1);
        self::assertSame([$this->mine->id], array_column($sheet->json('data.reach.companies'), 'id'));
        self::assertStringNotContainsString('Invented', (string) $sheet->getContent());

        $whole = $this->actingAs($this->owner)->getJson(self::USERS.'/'.$colleague->id.'/permissions')->assertOk()->assertJsonPath('data.reach.other_companies', 0);
        self::assertStringContainsString('Invented Elsewhere', (string) $whole->getContent());
    }

    #[Test]
    public function what_somebody_was_given_for_another_company_is_neither_shown_nor_taken_back(): void
    {
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->mine->id, $this->theirs->id]);
        $here = $this->grantAt($colleague, $this->mine);
        $elsewhere = $this->grantAt($colleague, $this->theirs);
        $url = self::USERS.'/'.$colleague->id.'/company-permissions';

        $page = $this->actingAs($this->admin)->getJson($url)->assertOk()->assertJsonPath('data.other_grants', 1);
        self::assertSame([$here->id], array_column($page->json('data.grants'), 'id'));
        self::assertStringNotContainsString('Invented', (string) $page->getContent());

        $decide = $this->actingAs($this->admin)->getJson(self::USERS.'/who-decides')->assertOk();
        self::assertStringNotContainsString('Invented Elsewhere', (string) $decide->getContent());

        $this->actingAs($this->admin)->postJson($url.'/'.$elsewhere->id.'/revocation')->assertNotFound();
        self::assertNull($elsewhere->refresh()->revoked_at);
    }

    // ── The companies themselves ──────────────────────────────────────────────────────

    #[Test]
    public function a_company_nobody_gave_them_is_not_listed_changed_classified_or_taken_out(): void
    {
        $list = $this->actingAs($this->admin)->getJson(rtrim(self::COMPANIES, '/'))->assertOk();
        self::assertSame([$this->mine->id, $this->alsoMine->id], collect($list->json('data'))->pluck('id')->sort()->values()->all());
        self::assertStringNotContainsString('INVENTED-0001', (string) $list->getContent());

        $this->actingAs($this->admin)->patchJson(self::COMPANIES.$this->theirs->id, ['is_selected' => false])->assertNotFound();
        // Before what was sent is looked at: "that is no colour" would say that there is such a company.
        $this->actingAs($this->admin)->patchJson(self::COMPANIES.$this->theirs->id, ['accent_color' => 'x'])->assertNotFound();
        $this->actingAs($this->admin)->putJson(self::COMPANIES.$this->theirs->id.'/profile', ['activities' => ['no-such']])->assertNotFound();
        $this->actingAs($this->admin)->getJson(self::COMPANIES.$this->theirs->id.'/profile/suggestion')->assertNotFound();
        self::assertTrue((bool) $this->theirs->fresh()?->is_selected);

        $this->actingAs($this->owner)->patchJson(self::COMPANIES.$this->theirs->id, ['is_selected' => false])->assertOk();
    }

    #[Test]
    public function one_they_hold_is_taken_out_and_brought_back_by_them(): void
    {
        $this->actingAs($this->admin)->patchJson(self::COMPANIES.$this->alsoMine->id, ['is_selected' => false])->assertOk();
        $this->actingAs($this->admin->fresh())->patchJson(self::COMPANIES.$this->alsoMine->id, ['is_selected' => true])->assertOk();

        self::assertTrue((bool) $this->alsoMine->fresh()?->is_selected);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @param  list<int>  $companies */
    private function asks(User $by, User $about, array $companies): TestResponse
    {
        return $this->actingAs($by->fresh())->patchJson(self::USERS.'/'.$about->id, ['company_ids' => $companies]);
    }

    /** @return list<int> */
    private function companiesOf(User $user): array
    {
        return $user->companyAccess()->orderBy('company_id')->pluck('company_id')->map(intval(...))->all();
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function newAccount(array $companies): array
    {
        return [
            'name' => 'Invented Person', 'username' => 'invented-person', 'password' => 'An-invented-1-password',
            'role_id' => $this->admin->role_id, 'company_ids' => $companies, 'must_change_password' => false,
        ];
    }

    private function grantAt(User $to, Company $company): UserCompanyPermission
    {
        return UserCompanyPermission::query()->create([
            'user_id' => $to->id, 'permission_id' => Permission::query()->where('key', Permissions::givenByCompany()[0])->valueOrFail('id'),
            'company_id' => $company->id, 'granted_by' => $this->owner->id, 'purpose' => 'Kept for the year end', 'starts_at' => now()->subDay(),
        ]);
    }

    private function withASecondFactor(User $user): User
    {
        $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();

        return $user->fresh() ?? $user;
    }
}
