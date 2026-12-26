<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Guardrails\GroupAuthority;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Letting somebody read one legal person's records, and ending it.
 *
 * The grant is the whole of what stands between an outsider and the file, so each rule about who may
 * give one has a test that tries to break it, and each way it can end is tried on the records.
 */
final class LegalEntityAccessTest extends TestCase
{
    use RefreshDatabase;

    private LegalEntity $linked;

    private LegalEntity $standalone;

    private Company $first;

    private Company $second;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $owner = $this->userWith([], [], true);
        $this->linked = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Linked Entity', 'country_code' => 'KW']);
        $this->standalone = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Standalone Entity', 'country_code' => 'KW']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->linked->id, 'company_id' => $this->first->id, 'odoo_connection_id' => $this->first->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $owner->id, 'verified_at' => now(),
        ]);
        $this->manager = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_MANAGE_ADVISORS], [$this->first->id]);
    }

    #[Test]
    public function a_colleague_is_let_in_by_name_and_reads_that_one_file_and_no_other(): void
    {
        $colleague = $this->colleague('sara');
        $this->actingAs($colleague)->getJson($this->file($this->linked))->assertNotFound();

        $answer = $this->give($this->manager, $this->linked, ['sign_in_name' => 'Sara', 'until' => null])->assertCreated();
        self::assertSame(['sara', 'colleague', true, null], [$answer->json('data.person.name'), $answer->json('data.kind'), $answer->json('data.stands'), $answer->json('data.expires_at')]);

        // They hold none of its companies, so no selection of theirs would ever have shown it.
        $this->actingAs($colleague)->getJson($this->file($this->linked))->assertOk();
        $this->actingAs($colleague)->getJson($this->file($this->standalone))->assertNotFound();
        $this->actingAs($colleague)->getJson('/api/v1/legal/entities')->assertOk()->assertJsonCount(1, 'data');

        $row = AuditLog::query()->where('action', 'legal.entity.access_granted')->sole();
        self::assertSame([(int) $this->manager->id, (int) $colleague->id, (int) $this->linked->id], [(int) $row->user_id, $row->context['person_id'], $row->context['legal_entity_id']]);
        self::assertStringNotContainsString('annual audit', json_encode([$row->context, $row->changes]));
    }

    #[Test]
    public function access_ends_at_the_end_of_its_last_day_without_anybody_doing_anything(): void
    {
        $this->travelTo('2026-05-04 09:00:00');
        $advisor = $this->colleague('advisor');
        $answer = $this->give($this->manager, $this->linked, ['sign_in_name' => 'advisor', 'kind' => 'advisor', 'until' => '2026-05-10'])->assertCreated();
        // The end of that day in Kuwait, which is three hours before it ends in Greenwich.
        self::assertSame('2026-05-10T20:59:59+00:00', $answer->json('data.expires_at'));

        $this->travelTo('2026-05-10 20:59:00');
        $this->actingAs($advisor)->getJson($this->file($this->linked))->assertOk();

        $this->travelTo('2026-05-10 21:00:01');
        $this->actingAs($advisor)->getJson($this->file($this->linked))->assertNotFound();
        $this->actingAs($advisor)->getJson('/api/v1/legal/entities')->assertOk()->assertJsonCount(0, 'data');

        $ended = $this->actingAs($this->manager)->getJson($this->access($this->linked))->assertOk()->json('data.grants.0');
        self::assertFalse($ended['stands']);
        self::assertTrue($ended['ended']['ran_out']);
    }

    #[Test]
    public function taking_access_back_closes_the_next_request_and_keeps_the_record_of_it(): void
    {
        $colleague = $this->colleague('sara');
        $id = $this->give($this->manager, $this->linked, ['sign_in_name' => 'sara'])->assertCreated()->json('data.id');
        $this->actingAs($colleague)->getJson($this->file($this->linked))->assertOk();

        $this->actingAs($this->manager)->postJson($this->access($this->linked)."/{$id}/revocation", ['reason' => ''])->assertUnprocessable();
        $ended = $this->actingAs($this->manager)->postJson($this->access($this->linked)."/{$id}/revocation", ['reason' => 'Left the finance team'])->assertOk()->json('data');
        self::assertSame([false, 'Left the finance team', false, $this->manager->name], [$ended['stands'], $ended['ended']['reason'], $ended['ended']['ran_out'], $ended['ended']['by']]);

        $this->actingAs($colleague)->getJson($this->file($this->linked))->assertNotFound();
        self::assertSame([], LegalEntityContext::grantedTo($colleague->fresh()));
        self::assertCount(0, $colleague->fresh()->legalEntities()->withoutGlobalScopes()->get());

        // Ended is ended. Twice is not an error of the platform, and it is not a second ending.
        $this->actingAs($this->manager)->postJson($this->access($this->linked)."/{$id}/revocation", ['reason' => 'Again'])
            ->assertUnprocessable()->assertJsonPath('problems', ['already_ended']);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.entity.access_revoked')->count());
    }

    #[Test]
    public function a_grant_is_ended_only_under_the_legal_person_it_opens(): void
    {
        $this->colleague('sara');
        $id = $this->give($this->manager, $this->linked, ['sign_in_name' => 'sara'])->assertCreated()->json('data.id');
        $everywhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], [$this->first->id]);
        $this->grant($everywhere, $this->standalone);

        $this->actingAs($everywhere)->postJson($this->access($this->standalone)."/{$id}/revocation", ['reason' => 'Wrong file'])->assertNotFound();
        self::assertTrue(UserLegalEntityAccess::query()->findOrFail($id)->stands());
    }

    #[Test]
    public function a_longer_end_is_a_new_decision_and_the_old_one_is_kept(): void
    {
        $this->colleague('advisor');
        $first = $this->give($this->manager, $this->linked, ['sign_in_name' => 'advisor', 'kind' => 'advisor', 'until' => now()->addDays(5)->toDateString()])->assertCreated()->json('data.id');
        $this->travel(1)->days();
        $second = $this->give($this->manager, $this->linked, ['sign_in_name' => 'advisor', 'kind' => 'advisor', 'until' => now()->addDays(20)->toDateString(), 'purpose' => 'The audit runs on into next month'])->assertCreated();

        self::assertSame($first, $second->json('data.replaces'));
        $grants = $this->actingAs($this->manager)->getJson($this->access($this->linked))->json('data.grants');
        self::assertSame([[$second->json('data.id'), true], [$first, false]], array_map(static fn (array $grant): array => [$grant['id'], $grant['stands']], $grants));

        // The database holds it as well: two at the same moment is refused whoever writes them.
        $this->expectException(QueryException::class);
        $this->grant(User::findBySignInIdentifier('advisor'), $this->linked);
    }

    /**
     * The first page shows the legal persons of the company somebody has chosen. One whose company
     * was left out of the dashboards or archived in Odoo can be chosen by nobody, and its deadlines
     * are still theirs.
     */
    #[Test]
    public function whatever_a_person_was_given_is_shown_by_one_of_the_choices_they_have(): void
    {
        $states = ['shown' => [], 'left out' => ['is_selected' => false], 'archived' => ['is_active' => false], 'both' => ['is_selected' => false, 'is_active' => false]];
        $entities = [];

        foreach ([['shown'], ['left out'], ['archived'], ['both'], ['shown', 'left out'], ['left out', 'archived']] as $links) {
            $name = implode(' and ', $links);
            $entities[$name] = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);

            foreach ($links as $state) {
                $company = Company::query()->create([...$this->first->only(['odoo_connection_id', 'currency_code', 'country_code']),
                    'odoo_id' => 90 + Company::query()->count(), 'name' => $name.', '.$state, 'sequence' => 9, 'is_active' => true, 'is_selected' => true, ...$states[$state]]);
                LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                    'legal_entity_id' => $entities[$name]->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
                    'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->manager->id, 'verified_at' => now(),
                ]);
            }
        }

        $colleague = $this->userWith([], Company::query()->pluck('id')->all());
        $adviser = $this->userWith([], [$this->first->id]);
        $this->grant($adviser, $entities['left out']);

        foreach (['the owner' => User::query()->where('is_owner', true)->firstOrFail(), 'a colleague' => $colleague, 'an adviser' => $adviser] as $who => $person) {
            $given = LegalEntityContext::grantedTo($person);
            $choices = app(CompanyContext::class)->resolve($person)->grantedIds();
            $shown = [];

            foreach ($choices as $company) {
                app(CompanyContext::class)->resolve($person, [$company]);
                $scope = app(LegalEntityContext::class)->resolve($person)->ids();
                $shown = [...$shown, ...$scope];

                foreach (DB::table('legal_entity_companies')->whereIn('company_id', array_diff($choices, [$company]))->pluck('legal_entity_id') as $elsewhere) {
                    $here = DB::table('legal_entity_companies')->where(['legal_entity_id' => $elsewhere, 'company_id' => $company])->exists();
                    self::assertSame($here && in_array((int) $elsewhere, $given, true), in_array((int) $elsewhere, $scope, true), "{$who} looks at one company and is shown the legal person of another");
                }
            }

            self::assertNotSame([], $given, $who);
            self::assertEqualsCanonicalizing($given, array_values(array_unique($shown)), "{$who} was given a legal person that no choice of theirs shows");
        }
    }

    #[Test]
    public function nobody_hands_on_more_than_they_have(): void
    {
        $this->colleague('sara');
        $soon = now()->addDays(10);

        // Somebody let in until a date gives nothing that outlasts it.
        $until = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
        $this->grant($until, $this->standalone, ['expires_at' => $soon]);
        $this->refused($until, $this->standalone, ['until' => null], 'longer_than_your_own');
        $this->refused($until, $this->standalone, ['until' => $soon->copy()->addDays(5)->toDateString()], 'longer_than_your_own');

        // Somebody from outside passes nothing on, whatever permissions their role carries.
        $outside = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_MANAGE_ADVISORS]);
        $this->grant($outside, $this->standalone, ['kind' => 'advisor', 'expires_at' => $soon]);
        $this->refused($outside, $this->standalone, ['until' => now()->addDays(2)->toDateString()], 'not_yours_to_hand_on');

        // Letting in an outsider is its own authority.
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], [$this->first->id]);
        $this->refused($clerk, $this->linked, ['kind' => 'advisor', 'until' => now()->addDays(2)->toDateString()], 'kind_not_yours_to_give');
        self::assertSame(['colleague'], array_column($this->actingAs($clerk)->getJson($this->access($this->linked))->json('meta.kinds'), 'key'));

        // A legal person they do not reach is not there to be given.
        $this->give($clerk, $this->standalone, ['sign_in_name' => 'sara'])->assertNotFound();
        self::assertSame(2, UserLegalEntityAccess::query()->count(), 'only the two this test wrote by hand');
    }

    #[Test]
    public function a_grant_that_should_not_exist_is_refused_with_the_reason(): void
    {
        $this->colleague('sara');
        $this->colleague('gone')->forceFill(['is_active' => false])->save();
        $inside = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);
        $inside->forceFill(['username' => 'inside'])->save();
        $owner = User::query()->where('is_owner', true)->firstOrFail();
        $owner->forceFill(['username' => 'the-owner'])->save();
        $this->manager->forceFill(['username' => 'me'])->save();

        foreach ([
            'nobody_signs_in_with_that' => ['sign_in_name' => 'nobody-at-all'],
            'your_own_access' => ['sign_in_name' => 'me'],
            'an_owner_reaches_everything' => ['sign_in_name' => 'the-owner'],
            // A second way in would outlast the company that is the first.
            'already_through_a_company' => ['sign_in_name' => 'inside'],
            'purpose_too_short' => ['purpose' => 'Audit'],
            'end_has_passed' => ['until' => now()->subDays(2)->toDateString()],
            'advisor_needs_an_end' => ['kind' => 'advisor', 'until' => null],
            'end_too_far_away' => ['kind' => 'advisor', 'until' => now()->addYears(3)->toDateString()],
        ] as $problem => $asked) {
            $this->refused($this->manager, $this->linked, $asked, $problem);
        }

        // An account that is switched off is answered as one that never was.
        $this->refused($this->manager, $this->linked, ['sign_in_name' => 'gone'], 'nobody_signs_in_with_that');
        self::assertSame(0, UserLegalEntityAccess::query()->count());

        // The database refuses an outsider with no end to it, whoever writes the row.
        $this->expectException(QueryException::class);
        $this->grant($inside, $this->standalone, ['kind' => 'advisor']);
    }

    /** What an account opens is weighed when it is recovered. What it has can be taken from it at any time. */
    #[Test]
    public function an_account_that_is_being_recovered_is_let_in_nowhere_new_until_that_is_over(): void
    {
        $colleague = $this->colleague('sara');
        $id = $this->give($this->manager, $this->linked, ['until' => now()->addWeek()->toDateString()])->assertCreated()->json('data.id');
        $colleague->forceFill(['recovering_since' => now()])->save();

        // A longer end is a new decision too.
        $this->refused($this->manager, $this->linked, ['until' => null], 'is_being_let_back_in');
        self::assertSame([$id], UserLegalEntityAccess::query()->whereNull('revoked_at')->pluck('id')->all());
        $this->actingAs($this->manager)->postJson($this->access($this->linked)."/{$id}/revocation", ['reason' => 'Left the finance team'])->assertOk();

        $colleague->forceFill(['recovering_since' => null])->save();
        $this->give($this->manager, $this->linked, ['until' => null])->assertCreated();
    }

    #[Test]
    public function the_list_says_how_each_person_gets_in_and_names_nobody_the_reader_may_not_know_of(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->linked->id, 'company_id' => $this->second->id, 'odoo_connection_id' => $this->second->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->manager->id, 'verified_at' => now(),
        ]);
        $beside = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);
        $beside->forceFill(['name' => 'Works Beside'])->save();
        $without = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $without->forceFill(['name' => 'Sells Things'])->save();
        $hidden = $this->userWith([Permissions::LEGAL_VIEW], [$this->second->id]);
        $hidden->forceFill(['name' => 'Works Elsewhere'])->save();

        $answer = $this->actingAs($this->manager)->getJson($this->access($this->linked))->assertOk()->assertDontSee('Works Elsewhere');
        self::assertSame([$this->first->id], array_column(array_column($answer->json('data.companies'), 'company'), 'id'));
        self::assertSame(1, $answer->json('data.companies_not_named'));
        self::assertCount(1, $answer->json('data.owners'));
        $people = array_column($answer->json('data.companies.0.people'), 'opens_the_centre', 'name');
        self::assertTrue($people['Works Beside']);
        self::assertFalse($people['Sells Things'], 'reaching a company is not the same as being able to open its legal records');
        self::assertSame(['id' => (int) $this->linked->id, 'name' => $this->linked->name, 'name_ar' => $this->linked->name_ar], $answer->json('data.entity'));

        // Somebody who may let in only one kind of person still reads what the other kind is called.
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], [$this->first->id]);
        $meta = $this->actingAs($clerk)->getJson($this->access($this->linked))->assertOk()->json('meta');
        self::assertSame(['colleague'], array_column($meta['kinds'], 'key'));
        self::assertSame(['colleague', 'advisor'], array_keys($meta['words']));

        // Reading who gets in costs what changing it costs.
        $this->actingAs($beside)->getJson($this->access($this->linked))->assertForbidden();
    }

    #[Test]
    public function an_ended_grant_no_longer_counts_towards_deciding_for_the_group(): void
    {
        $decides = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS], Company::query()->withoutGlobalScopes()->pluck('id')->all());
        self::assertFalse(GroupAuthority::holds($decides), 'the standalone entity is beyond them');

        $mayBeGivenWork = fn (): bool => WorkHolder::mayBe((int) $decides->id, (int) $this->standalone->id);
        self::assertFalse($mayBeGivenWork());

        $grant = $this->grant($decides, $this->standalone, ['expires_at' => now()->addDay()]);
        self::assertTrue(GroupAuthority::holds($decides));
        self::assertTrue($mayBeGivenWork());

        $this->travel(2)->days();
        self::assertFalse(GroupAuthority::holds($decides));
        self::assertFalse($mayBeGivenWork(), 'a duty would go to somebody who can no longer open it');

        $this->travelBack();
        $grant->update(['revoked_at' => now(), 'revoked_reason' => 'Moved']);
        self::assertFalse(GroupAuthority::holds($decides));
        self::assertFalse($mayBeGivenWork());
    }

    /**
     * Whatever reads the grants asks which of them still stand. A second reader of the raw table
     * would let somebody in, or list them as let in, after their access had ended.
     */
    #[Test]
    public function the_grants_are_read_through_the_one_place_that_knows_which_still_stand(): void
    {
        $readers = [];

        foreach ($this->sources() as $file) {
            $code = php_strip_whitespace((string) $file);

            if (preg_match('/user_legal_entity_access|UserLegalEntityAccess::query/', $code) === 1 && ! str_contains($code, 'StandingGrant::')) {
                $readers[] = basename((string) $file);
            }
        }

        // The definition itself, the first grant of a legal person that did not exist a moment ago,
        // the model whose table it is, the act that ends one, which finds it by its number, the
        // restore, which names the table to say that it is not taken from a backup, and the taking
        // back of a company entered by mistake, which asks whether anybody was ever let in. And for
        // advisers, the record of who was engaged, whatever became of it, the search, which puts what
        // that record answers in order by name, and the desk that writes one and looks for another in
        // its way. What an adviser gets in by is EngagementInForce, which asks.
        // And the way back to this release after an older one ran: a right that waited comes back unless its grant was
        // taken back meanwhile. One that has run out, or has not begun, stands beside its rights as it did before.
        self::assertEqualsCanonicalizing(
            [
                'StandingGrant.php', 'LegalEntityDirectory.php', 'UserLegalEntityAccess.php', 'LegalEntityAccessController.php', 'EntityRestore.php', 'ExistingCompanies.php',
                'OutsideAdvisers.php', 'OutsideKinds.php', 'EngagementDesk.php', 'WorkSetAside.php',
            ],
            array_values(array_unique($readers)),
        );
    }

    /** @return iterable<string, string> */
    private function sources(): iterable
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname() => $file->getPathname();
            }
        }
    }

    private function colleague(string $name): User
    {
        $user = $this->userWith([Permissions::LEGAL_VIEW]);
        $user->forceFill(['username' => $name, 'name' => $name])->save();

        return $user;
    }

    /** @param  array<string, mixed>  $with */
    private function grant(User $to, LegalEntity $entity, array $with = []): UserLegalEntityAccess
    {
        return UserLegalEntityAccess::query()->create(['user_id' => $to->id, 'legal_entity_id' => $entity->id, 'granted_by' => $this->manager->id, ...$with]);
    }

    /** @param  array<string, mixed>  $asked */
    private function give(User $by, LegalEntity $entity, array $asked): TestResponse
    {
        return $this->actingAs($by)->postJson($this->access($entity), ['kind' => 'colleague', 'purpose' => 'To prepare the annual audit file', 'sign_in_name' => 'sara', ...$asked]);
    }

    /** @param  array<string, mixed>  $asked */
    private function refused(User $by, LegalEntity $entity, array $asked, string $problem): void
    {
        foreach (['en', 'ar'] as $locale) {
            $answer = $this->withHeader('X-Locale', $locale)->give($by, $entity, $asked)->assertUnprocessable();
            self::assertContains($problem, $answer->json('problems') ?? [], json_encode($answer->json(), JSON_UNESCAPED_UNICODE));
            self::assertSame(trans("legal_access.problem.{$problem}", [], $locale), collect($answer->json('details'))->firstWhere('key', $problem)[$locale]);
            self::assertStringContainsString(trans("legal_access.problem.{$problem}", [], $locale), $answer->json('message'));
        }
    }

    private function access(LegalEntity $entity): string
    {
        return $this->file($entity).'/access';
    }

    private function file(LegalEntity $entity): string
    {
        return "/api/v1/legal/entities/{$entity->id}";
    }
}
