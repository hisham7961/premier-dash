<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EffectivePermissions;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * A permission given to one person for one company: what it opens, and that it opens nothing else.
 */
final class CompanyAuthorityTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private const KEY = Permissions::LEGAL_APPROVE_CLOSING;

    private Company $first;

    private Company $second;

    private User $owner;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->owner = $this->userWith([], isOwner: true);
        $this->person = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED], [$this->first->id, $this->second->id]);
    }

    #[Test]
    public function a_permission_given_for_one_company_opens_nothing_at_another(): void
    {
        $this->give([$this->first])->assertCreated();
        $person = $this->person->fresh();

        self::assertTrue(CompanyAuthority::holds($person, self::KEY, $this->first->id));
        self::assertFalse(CompanyAuthority::holds($person, self::KEY, $this->second->id));
        self::assertSame([$this->first->id], CompanyAuthority::companyIdsHolding($person, self::KEY));
        self::assertFalse(CompanyAuthority::holdsForAll($person, self::KEY, [$this->first->id, $this->second->id]));

        // Never part of what is held everywhere, which is what every other door reads.
        self::assertNotContains(self::KEY, $person->grantedPermissionKeys());
    }

    #[Test]
    public function a_request_is_let_through_where_it_is_about_that_company_alone(): void
    {
        $mine = $this->legalEntity($this->first);
        $other = $this->legalEntity($this->second);
        $both = $this->legalEntity();
        Route::middleware(['api', 'auth:sanctum', 'permission:'.self::KEY])->prefix('api/v1/legal')->group(function (): void {
            Route::get('entities/{entity}/probe', static fn () => ['data' => true])->whereNumber('entity');
            Route::get('probe', static fn () => ['data' => true]);
        });
        $this->give([$this->first])->assertCreated();

        $ask = fn (string $path): int => $this->callAs($this->person->fresh(), 'GET', '/api/v1/legal/'.$path)->getStatusCode();

        self::assertSame(200, $ask("entities/{$mine->id}/probe"));
        self::assertSame(403, $ask("entities/{$other->id}/probe"));
        // No company stands behind it, so nothing given for a company reaches it.
        self::assertSame(403, $ask("entities/{$both->id}/probe"));

        self::assertSame(200, $ask('probe?companies='.$this->first->id));
        self::assertSame(403, $ask('probe?companies='.$this->second->id));
        self::assertSame(403, $ask('probe?companies=all'), 'a total over both would show the other company\'s figures');
    }

    #[Test]
    public function a_legal_entity_with_two_companies_needs_it_for_both(): void
    {
        $entity = $this->legalEntity($this->first);
        $this->linkCompany($entity, $this->second);

        $this->give([$this->first])->assertCreated();
        self::assertFalse(CompanyAuthority::holdsForEntity($this->person->fresh(), self::KEY, $entity->id));

        $this->give([$this->second])->assertCreated();
        self::assertTrue(CompanyAuthority::holdsForEntity($this->person->fresh(), self::KEY, $entity->id));
    }

    #[Test]
    public function it_counts_from_its_first_day_to_the_end_of_its_last_and_not_after_it_is_taken_back(): void
    {
        $this->travelTo('2026-05-04 09:00:00');
        $id = $this->give([$this->first], ['from' => '2026-05-06', 'until' => '2026-05-10'])->assertCreated()->json('data.0.id');
        $holds = fn (): bool => CompanyAuthority::holds($this->person->fresh(), self::KEY, $this->first->id);

        self::assertFalse($holds());
        $this->travelTo('2026-05-06 09:00:00');
        self::assertTrue($holds());
        // The end of that day in Kuwait.
        $this->travelTo('2026-05-10 21:00:01');
        self::assertFalse($holds());

        $this->travelTo('2026-05-07 09:00:00');
        self::assertTrue($holds());
        $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$this->person->id}/company-permissions/{$id}/revocation", ['reason' => 'The year is closed'])
            ->assertOk()->assertJsonPath('data.state', 'taken_back');
        self::assertFalse($holds());
    }

    #[Test]
    public function taking_the_company_away_ends_it_for_good(): void
    {
        $this->give([$this->first, $this->second])->assertCreated();

        $this->callAs($this->owner, 'PATCH', "/api/v1/admin/users/{$this->person->id}", ['company_ids' => [$this->second->id]])->assertOk();
        self::assertSame([self::KEY => [$this->second->id]], $this->person->fresh()->companyPermissions());

        $this->callAs($this->owner, 'PATCH', "/api/v1/admin/users/{$this->person->id}", ['company_ids' => [$this->first->id, $this->second->id]])->assertOk();
        self::assertSame([self::KEY => [$this->second->id]], $this->person->fresh()->companyPermissions(), 'given back, the company brings nothing with it');
        self::assertSame(1, AuditLog::query()->where('action', 'admin.company_authority_taken_back')->where('company_id', $this->first->id)->count());
    }

    #[Test]
    public function a_permission_switched_off_for_somebody_can_be_given_for_one_company(): void
    {
        $this->give([$this->first], to: $this->userWith([Permissions::LEGAL_VIEW, self::KEY], [$this->first->id]))
            ->assertUnprocessable()->assertJsonPath('problems', ['held_for_every_company_already']);

        $this->give([$this->first])->assertCreated();
        $this->person->permissionOverrides()->syncWithoutDetaching([UserCompanyPermission::query()->sole()->permission_id => ['granted' => false]]);
        $row = collect(EffectivePermissions::for($this->person->fresh()))->firstWhere('key', self::KEY);

        self::assertSame(['revoked', false, EffectivePermissions::FOR_COMPANIES], [$row['override'], $row['effective'], $row['source']]);
        self::assertSame([$this->first->id], array_column($row['companies'], 'id'));
    }

    #[Test]
    public function nobody_gives_what_they_may_not_hand_on(): void
    {
        $admin = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, self::KEY], [$this->first->id, $this->second->id]);

        // It decides, so an owner gives it and nobody passes it along.
        $this->give([$this->first], by: $admin)->assertUnprocessable()->assertJsonPath('problems', ['only_an_owner_gives_this']);
        $this->give([$this->first], to: $admin, by: $admin)->assertUnprocessable()->assertJsonPath('problems', ['your_own_authority']);
        $this->give([$this->first], to: $this->owner)->assertUnprocessable()->assertJsonPath('problems', ['an_owner_holds_everything']);
        $this->give([$this->first], to: $this->userWith([], [$this->second->id]))->assertUnprocessable()->assertJsonPath('problems', ['company_not_theirs']);
        $this->give([$this->first], ['permission' => Permissions::SALES_VIEW])->assertUnprocessable()->assertJsonPath('problems', ['permission_not_given_by_company']);
        $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$this->person->id}/company-permissions", ['permission' => self::KEY], freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');

        self::assertSame(0, UserCompanyPermission::query()->count());

        // Whoever takes the account over would have it too.
        $this->give([$this->first])->assertCreated();
        $plain = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED], [$this->first->id, $this->second->id]);
        $this->callAs($plain, 'PUT', "/api/v1/admin/users/{$this->person->id}/password", ['password' => 'another-long-one'])
            ->assertForbidden()->assertJsonPath('permission', self::KEY);
    }

    /** What an account opens is weighed when it is recovered. What it has can be taken from it at any time. */
    #[Test]
    public function an_account_that_is_being_recovered_is_given_nothing_until_that_is_over(): void
    {
        $grant = $this->give([$this->first])->assertCreated()->json('data.0.id');
        $this->person->forceFill(['recovering_since' => now()])->save();

        // Another company, and a longer end of what they have.
        foreach ([$this->second, $this->first] as $company) {
            $this->give([$company])->assertUnprocessable()->assertJsonPath('problems', ['is_being_let_back_in'])
                ->assertJsonPath('details.0.en', __('company_authority.problems.is_being_let_back_in', locale: 'en'))
                ->assertJsonPath('details.0.ar', __('company_authority.problems.is_being_let_back_in', locale: 'ar'));
        }

        self::assertSame([$grant], UserCompanyPermission::query()->whereNull('revoked_at')->pluck('id')->all());
        $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$this->person->id}/company-permissions/{$grant}/revocation", ['reason' => 'They left that team'])->assertOk();

        $this->person->forceFill(['recovering_since' => null])->save();
        $this->give([$this->second])->assertCreated();
    }

    #[Test]
    public function a_grant_is_ended_under_the_person_it_was_given_to_and_every_company_hears_of_its_own(): void
    {
        $given = $this->give([$this->first, $this->second])->assertCreated()->json('data');
        $somebody = $this->userWith([], [$this->first->id]);

        $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$somebody->id}/company-permissions/{$given[0]['id']}/revocation", ['reason' => 'Wrong person'])->assertNotFound();
        self::assertEqualsCanonicalizing(
            [$this->first->id, $this->second->id],
            AuditLog::query()->where('action', 'admin.company_authority_given')->pluck('company_id')->map(intval(...))->all(),
        );
        self::assertStringNotContainsString('To close the books', (string) json_encode(AuditLog::query()->where('action', 'admin.company_authority_given')->get()->map->only(['context', 'changes'])));
    }

    #[Test]
    public function it_decides_the_requests_of_its_own_company(): void
    {
        $this->give([$this->first])->assertCreated();
        $person = $this->person->fresh();
        $request = static fn (Company $company): Approval => new Approval([
            'operation' => ApprovalOperation::CLOSING_APPROVE, 'company_id' => $company->id, 'status' => Approval::PENDING,
        ]);
        $gate = app(ApprovalGate::class);

        self::assertTrue($gate->mayDecide($person, ApprovalOperation::CLOSING_APPROVE));
        self::assertTrue($gate->mayDecideThis($person, $request($this->first)));
        self::assertFalse($gate->mayDecideThis($person, $request($this->second)));
    }

    /**
     * @param  list<Company>  $companies
     * @param  array<string, mixed>  $terms
     */
    private function give(array $companies, array $terms = [], ?User $to = null, ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', '/api/v1/admin/users/'.($to ?? $this->person)->id.'/company-permissions', $terms + [
            'permission' => self::KEY,
            'company_ids' => array_map(static fn (Company $company): int => (int) $company->id, $companies),
            'purpose' => 'To close the books of the year',
        ]);
    }
}
