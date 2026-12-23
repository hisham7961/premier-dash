<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\FilingCycle;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Legal & Compliance Center over HTTP: §3's one entry, §5's four kinds of entity, §5's masking.
 *
 * `LegalEntityIsolationTest` proves the scope at the query layer. This proves the same boundary
 * holds through a request — §29 requires it "for DB records/joins, API, search ..." and the API is
 * where a reader actually meets it.
 */
final class LegalEntityApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_centre_is_refused_without_legal_view(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$first->id]);

        $this->actingAs($reader)->getJson('/api/v1/legal/entities')->assertForbidden();
        $this->actingAs($reader)->getJson('/api/v1/legal/fact-keys')->assertForbidden();
    }

    #[Test]
    public function a_reader_sees_the_entities_their_company_grant_reaches_and_no_others(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $mine = $this->linkedEntity($first, 'Mine Holdings');
        $theirs = $this->linkedEntity($second, 'Theirs Holdings');

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $body = $this->actingAs($reader)->getJson('/api/v1/legal/entities')
            ->assertOk()
            ->json();

        $names = array_column($body['data'], 'name');

        $this->assertSame(['Mine Holdings'], $names);
        $this->assertSame([$mine->id], $body['meta']['scope']['entity_ids']);

        // And the one they do not hold is a 404, not a 403. §29: a refusal that distinguishes
        // "exists but not yours" is itself a disclosure.
        $this->actingAs($reader)->getJson('/api/v1/legal/entities/'.$theirs->id)->assertNotFound();
    }

    #[Test]
    public function the_four_kinds_of_entity_report_their_source_distinctly(): void
    {
        $this->seedPermissions();
        [, $alphaFirst, $alphaSecond, , $betaFirst] = $this->seedTwoConnections();

        $owner = $this->userWith([], [], true);

        $odooLinked = $this->linkedEntity($alphaFirst, 'Odoo Linked');

        $multiSource = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'Two Databases', 'country_code' => 'AE']);
        foreach ([$alphaSecond, $betaFirst] as $company) {
            $this->link($multiSource, $company, LegalEntityCompany::VERIFIED, $owner);
        }

        $standalone = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'No ERP', 'country_code' => 'US']);

        $planned = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Not Yet', 'country_code' => 'US',
            'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft',
        ]);

        $body = $this->actingAs($owner)->getJson($this->acrossCompanies('/api/v1/legal/entities'))
            ->assertOk()->json();

        $sources = [];

        foreach ($body['data'] as $row) {
            $sources[$row['id']] = $row['source'];
        }

        $this->assertSame('odoo_linked', $sources[$odooLinked->id]);
        $this->assertSame('multi_source', $sources[$multiSource->id]);
        $this->assertSame('standalone', $sources[$standalone->id]);
        $this->assertSame('planned', $sources[$planned->id]);

        // §4: a planned entity is counted separately and never inside a compliance denominator.
        $this->assertSame(3, $body['meta']['registered']);
        $this->assertSame(1, $body['meta']['planned']);
    }

    /** The platform's own activities have a name in both languages. An authority's number has none. */
    #[Test]
    public function an_activity_the_platform_knows_is_named_beside_its_key(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        $this->factOn($entity, LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Import and export', 'code' => ActivityRegistry::IMPORT_EXPORT]);
        $this->factOn($entity, LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'General trading', 'code' => 'EX-4669']);

        $facts = collect($this->actingAs($this->userWith([Permissions::LEGAL_VIEW], [$first->id]))
            ->getJson('/api/v1/legal/entities/'.$entity->id)->assertOk()->json('data.facts'))->keyBy('fact_key');
        $known = ActivityRegistry::get(ActivityRegistry::IMPORT_EXPORT);

        $this->assertSame(['code' => ['name' => $known?->label, 'name_ar' => $known?->labelAr, 'withheld' => false]], $facts[LegalFactKey::LICENSED_ACTIVITY]['names']);
        $this->assertSame([], $facts[LegalFactKey::ACTUAL_ACTIVITY]['names']);
    }

    #[Test]
    public function a_shareholding_is_masked_without_the_sensitive_parties_permission(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        $this->factOn($entity, LegalFactKey::SHAREHOLDER, ['name' => 'Fatima Al-Sabah', 'percentage' => 60]);
        $this->factOn($entity, LegalFactKey::LICENSED_ACTIVITY, ['label' => 'General trading']);

        $plain = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $facts = collect($this->actingAs($plain)->getJson('/api/v1/legal/entities/'.$entity->id)
            ->assertOk()->json('data.facts'))->keyBy('fact_key');

        // Masked, not omitted: the row is there, the shape is there, the name is not. A shareholder
        // list that vanished would read as a company with no shareholders, which is a false fact.
        $this->assertTrue($facts[LegalFactKey::SHAREHOLDER]['masked']);
        $this->assertSame(
            ['name' => LegalFactKey::MASK, 'percentage' => LegalFactKey::MASK],
            $facts[LegalFactKey::SHAREHOLDER]['value'],
        );
        $this->assertStringNotContainsString(
            'Al-Sabah',
            json_encode($facts->all(), JSON_UNESCAPED_UNICODE) ?: '',
        );

        // The activity is not one of §5's protected four and comes back whole.
        $this->assertFalse($facts[LegalFactKey::LICENSED_ACTIVITY]['masked']);
        $this->assertSame(['label' => 'General trading'], $facts[LegalFactKey::LICENSED_ACTIVITY]['value']);

        $trusted = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES],
            [$first->id],
        );

        $seen = collect($this->actingAs($trusted)->getJson('/api/v1/legal/entities/'.$entity->id)
            ->assertOk()->json('data.facts'))->keyBy('fact_key');

        $this->assertFalse($seen[LegalFactKey::SHAREHOLDER]['masked']);
        $this->assertSame('Fatima Al-Sabah', $seen[LegalFactKey::SHAREHOLDER]['value']['name']);
    }

    /** One holder's total is that holder's percentage, printed under the bullets that hide it. */
    #[Test]
    public function the_total_of_masked_holdings_is_withheld_with_them(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);
        $plain = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $url = '/api/v1/legal/entities/'.$entity->id;

        // Nothing recorded is null for this reader too: there is nothing to keep from them.
        $before = $this->actingAs($plain)->getJson($url)->assertOk();
        $this->assertNull($before->json('data.shareholding'));

        $this->factOn($entity, LegalFactKey::SHAREHOLDER, ['name' => 'Fatima Al-Sabah', 'percentage' => 61.5]);

        $body = $this->actingAs($plain)->getJson($url)->assertOk();
        $this->assertSame(
            ['total' => null, 'problem' => null, 'withheld' => true],
            $body->json('data.shareholding'),
        );
        // Anywhere in the body, not only where it was found.
        $this->assertStringNotContainsString('61.5', (string) $body->getContent());

        $trusted = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], [$first->id]);
        $this->assertSame(
            ['total' => '61.5000', 'problem' => 'under_one_hundred', 'withheld' => false],
            $this->actingAs($trusted)->getJson($url)->assertOk()->json('data.shareholding'),
        );
    }

    #[Test]
    public function the_note_beside_a_masked_fact_is_masked_with_it(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        // A source note is free text a person types beside the fact, and the natural thing to type
        // beside a shareholding is where it was read and whose it is. Masking the value and
        // publishing the note returns the name one field lower down, which is the whole disclosure
        // §5 and §29 were protecting — and it would read as working, because the `value` field is
        // visibly bulleted.
        $fact = $this->factOn($entity, LegalFactKey::SHAREHOLDER, ['name' => 'Fatima Al-Sabah', 'percentage' => 60]);
        $fact->forceFill([
            'source_note' => 'Per the 2026 share register: Fatima Al-Sabah holds 60%.',
        ])->save();

        $open = $this->factOn($entity, LegalFactKey::LICENSED_ACTIVITY, ['label' => 'General trading']);
        $open->forceFill(['source_note' => 'Trade licence 12345, renewed in March.'])->save();

        $plain = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $response = $this->actingAs($plain)->getJson('/api/v1/legal/entities/'.$entity->id)->assertOk();
        $facts = collect($response->json('data.facts'))->keyBy('fact_key');

        $this->assertNull(
            $facts[LegalFactKey::SHAREHOLDER]['source_note'],
            'the note on a masked fact must not be published to a reader who may not read the fact',
        );

        // Said in the payload, not inferred from a null. "There is no note" and "there is a note you
        // may not read" are different facts, and a screen that cannot tell them apart will show the
        // first — which is §4's missing-read-as-nothing, on a smaller scale.
        $this->assertTrue($facts[LegalFactKey::SHAREHOLDER]['source_note_masked']);

        $this->assertStringNotContainsString(
            'Al-Sabah',
            (string) $response->getContent(),
            'the masked name came back in the response body',
        );
        $this->assertStringNotContainsString('share register', (string) $response->getContent());

        // A note on a fact that is not sensitive is untouched — this is a mask, not a blanket.
        $this->assertSame('Trade licence 12345, renewed in March.', $facts[LegalFactKey::LICENSED_ACTIVITY]['source_note']);
        $this->assertFalse($facts[LegalFactKey::LICENSED_ACTIVITY]['source_note_masked']);

        // And the reader who holds the key reads both.
        $trusted = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES],
            [$first->id],
        );

        $seen = collect($this->actingAs($trusted)->getJson('/api/v1/legal/entities/'.$entity->id)
            ->assertOk()->json('data.facts'))->keyBy('fact_key');

        $this->assertSame(
            'Per the 2026 share register: Fatima Al-Sabah holds 60%.',
            $seen[LegalFactKey::SHAREHOLDER]['source_note'],
        );
        $this->assertFalse($seen[LegalFactKey::SHAREHOLDER]['source_note_masked']);
    }

    #[Test]
    public function the_narrowed_key_is_worthless_without_its_parent(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->linkedEntity($first);

        // §27's refinement rule, applied to V4's two reading keys: holding the narrow key alone
        // opens nothing, because `hasPermission()` requires the parent.
        $narrowOnly = $this->userWith([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], [$first->id]);

        $this->assertFalse($narrowOnly->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES));
        $this->actingAs($narrowOnly)->getJson('/api/v1/legal/entities')->assertForbidden();
    }

    #[Test]
    public function creating_an_entity_needs_the_manage_key_and_grants_the_creator_access(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $readOnly = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $this->actingAs($readOnly)->postJson('/api/v1/legal/entities', [
            'name' => 'Attempted LLC', 'country_code' => 'US',
        ])->assertForbidden();

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );

        $created = $this->actingAs($manager)->postJson('/api/v1/legal/entities', [
            'name' => 'Standalone Holdings LLC',
            'country_code' => 'us',
            'entity_form' => 'LLC',
        ])->assertCreated()->json('data');

        $this->assertSame('US', $created['country_code'], 'the country code was not normalised');
        $this->assertSame('standalone', $created['source']);

        // The creator can see it on the next request. Without the grant the entity would reach no
        // company, no derived grant would cover it, and the person who made it could not open it.
        $this->actingAs($manager)->getJson('/api/v1/legal/entities/'.$created['id'])->assertOk();

        // And nobody else can.
        $other = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->actingAs($other)->getJson('/api/v1/legal/entities/'.$created['id'])->assertNotFound();
    }

    #[Test]
    public function a_planned_entity_may_not_carry_a_registration_number(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );

        // Refused with a message rather than a constraint violation: the database refuses it too,
        // and both say so because §5 forbids dummy identifiers and an owner needs to be told why.
        $this->actingAs($manager)->postJson('/api/v1/legal/entities', [
            'name' => 'Planned LLC',
            'country_code' => 'US',
            'kind' => LegalEntity::KIND_PLANNED,
            'registration_number' => 'WY-2027-0001',
        ])->assertStatus(422)
            ->assertJsonPath('problems', ['planned_entity_cannot_be_registered:registration_number']);
    }

    #[Test]
    public function linking_costs_reauthentication(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'Awaiting A Link', 'country_code' => 'KW']);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );
        $manager->legalEntities()->attach($entity->id);

        // 403 with `reauth_required`, deliberately not 401 — SEC-03's shape, which both clients
        // already know how to answer.
        $stale = $this->tokenFor($manager->fresh(), confirmed: false);

        $this->asToken($stale, 'POST', '/api/v1/legal/entities/'.$entity->id.'/companies', [
            'company_id' => $first->id,
        ])->assertStatus(403)->assertJsonPath('error', 'reauth_required');

        // And the same request with the window open goes through, so the refusal above is about
        // the window and not about the route being broken.
        $fresh = $this->tokenFor($manager->fresh());

        $this->asToken($fresh, 'POST', '/api/v1/legal/entities/'.$entity->id.'/companies', [
            'company_id' => $first->id,
        ])->assertCreated();
    }

    #[Test]
    public function a_link_to_a_company_the_caller_does_not_hold_is_refused_as_unknown(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $entity = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'Opportunist Holdings', 'country_code' => 'KW']);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );
        $manager->legalEntities()->attach($entity->id);

        $this->asToken(
            $this->tokenFor($manager->fresh()),
            'POST',
            '/api/v1/legal/entities/'.$entity->id.'/companies',
            ['company_id' => $second->id],
        )->assertNotFound()->assertJsonPath('problems', ['unknown:company']);

        $this->assertSame(0, LegalEntityCompany::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_proposal_grants_nothing_until_a_person_verifies_it(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'Two Step Holdings', 'country_code' => 'KW']);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );
        $manager->legalEntities()->attach($entity->id);

        $token = $this->tokenFor($manager->fresh());

        $link = $this->asToken($token, 'POST', '/api/v1/legal/entities/'.$entity->id.'/companies', [
            'company_id' => $first->id,
        ])->assertCreated()->json('data');

        $this->assertSame(LegalEntityCompany::PROPOSED, $link['link_state']);

        // Another reader holding the company but no direct grant still reaches nothing: a proposal
        // is a claim, and §5's derived access follows verified links only.
        //
        // Through a token, like every other request here. `actingAs()` sets the default guard's
        // user for the rest of the test, and a later `asToken()` was then still resolving THIS
        // reader — so the manager's own verify answered 404 against the bystander's scope. Mixing
        // the two authentication styles in one test is what caused it; the token is the one a
        // deployment actually uses.
        $bystander = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $this->asToken($this->tokenFor($bystander), 'GET', '/api/v1/legal/entities/'.$entity->id)
            ->assertNotFound();

        $verified = $this->asToken(
            $token, 'POST', '/api/v1/legal/entities/'.$entity->id.'/companies/'.$link['id'].'/verify',
        )->assertOk()->json('data');

        $this->assertSame(LegalEntityCompany::VERIFIED, $verified['link_state']);
        $this->assertNotNull($verified['verified_at']);

        // Now the derived grant reaches it, with no second grant issued.
        $this->asToken($this->tokenFor($bystander->fresh()), 'GET', '/api/v1/legal/entities/'.$entity->id)
            ->assertOk();

        // And verifying twice is a conflict, not a silent success.
        $this->asToken(
            $token, 'POST', '/api/v1/legal/entities/'.$entity->id.'/companies/'.$link['id'].'/verify',
        )->assertStatus(409)->assertJsonPath('details.0.en', trans('legal_entities.problems.not_proposed', [], 'en'));
    }

    /**
     * Taking a company off the dashboard says which books somebody wants to look at. What its legal
     * entity owes stands in law all the same, and no other choice of companies would show it.
     */
    #[Test]
    public function an_entity_whose_every_company_was_taken_off_the_dashboard_stays_in_the_list(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $shown = $this->linkedEntity($first, 'Company On The Dashboard');
        $hidden = $this->linkedEntity($second, 'Company Taken Off It');

        $owner = $this->userWith([], isOwner: true);
        $clerk = $this->userWith([Permissions::LEGAL_VIEW], [$first->id, $second->id]);
        $outsider = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $sees = fn (User $reader, string $query = ''): array => $this->actingAs($reader)
            ->getJson('/api/v1/legal/entities?'.$query)->assertOk()->json('data.*.id');

        // While both can be chosen, the one that is not chosen is one choice away.
        self::assertSame([$shown->id], $sees($owner, 'companies[]='.$first->id));
        self::assertSame([$hidden->id], $sees($clerk, 'companies[]='.$second->id));

        $second->forceFill(['is_selected' => false, 'deselected_at' => now()])->save();

        self::assertSame([$shown->id, $hidden->id], $sees($owner));
        self::assertSame([$shown->id, $hidden->id], $sees($clerk, 'companies[]='.$first->id));
        self::assertSame([$shown->id], $sees($outsider));
        $this->actingAs($clerk)->getJson('/api/v1/legal/entities/'.$hidden->id)->assertOk();
        $this->actingAs($outsider)->getJson('/api/v1/legal/entities/'.$hidden->id)->assertNotFound();
    }

    #[Test]
    public function a_company_already_claimed_by_another_entity_is_a_conflict(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $owner = $this->userWith([], [], true);
        $taken = $this->linkedEntity($first, 'Already Claimed');

        $other = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'Would Also Like It', 'country_code' => 'KW']);

        $this->asToken(
            $this->tokenFor($owner),
            'POST',
            '/api/v1/legal/entities/'.$other->id.'/companies',
            ['company_id' => $first->id],
        )->assertStatus(409)
            ->assertJsonPath('problems', ['company_belongs_to_another_legal_entity'])
            ->assertJsonPath('details.0.en', trans('legal_entities.problems.company_belongs_to_another_legal_entity', [], 'en'))
            ->assertJsonPath('details.0.ar', trans('legal_entities.problems.company_belongs_to_another_legal_entity', [], 'ar'));

        $this->assertSame($taken->id, (int) LegalEntityCompany::query()
            ->withoutLegalEntityScope()->live()->first()?->legal_entity_id);
    }

    #[Test]
    public function unlinking_keeps_the_row_as_history(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $owner = $this->userWith([], [], true);
        $entity = $this->linkedEntity($first);
        $link = LegalEntityCompany::query()->withoutLegalEntityScope()->first();

        $token = $this->tokenFor($owner);

        $this->asToken($token, 'DELETE', '/api/v1/legal/entities/'.$entity->id.'/companies/'.$link?->id, [
            'reason' => 'The mirror held the wrong company',
        ])->assertOk()->assertJsonPath('data.link_state', LegalEntityCompany::UNLINKED);

        // The row survives: §5 asks for audit history, and a deleted link is a company that was
        // once somebody else's legal entity with nothing left to say so.
        $this->assertSame(1, LegalEntityCompany::query()->withoutLegalEntityScope()->count());

        // Which also means the company is free to be claimed again.
        $again = LegalEntity::query()->withoutLegalEntityScope()
            ->create(['name' => 'The Right One', 'country_code' => 'KW']);

        $this->asToken($token, 'POST', '/api/v1/legal/entities/'.$again->id.'/companies', [
            'company_id' => $first->id,
        ])->assertCreated();

        $this->assertSame(2, LegalEntityCompany::query()->withoutLegalEntityScope()->count());
    }

    /**
     * One company of an entity opens the entity. It decides nothing about the others: a link that is
     * confirmed or ended gives the entity to everybody who reads that company, or takes it from them.
     */
    #[Test]
    public function whoever_holds_one_of_an_entitys_companies_neither_confirms_nor_takes_off_another(): void
    {
        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $third = Company::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 3, 'name' => 'Third Company',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 3,
        ]);
        $entity = $this->linkedEntity($first);
        $owner = $this->userWith([], [], true);
        $verified = $this->link($entity, $second, LegalEntityCompany::VERIFIED, $owner);
        $proposed = $this->link($entity, $third, LegalEntityCompany::PROPOSED, $owner);

        $keys = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES];
        $one = $this->userWith($keys, [$first->id]);
        $all = $this->userWith($keys, [$first->id, $second->id, $third->id]);
        $granted = $this->userWith($keys);
        $granted->legalEntities()->attach($entity->id);

        $at = '/api/v1/legal/entities/'.$entity->id;
        $ask = fn (User $as, string $method, string $which): TestResponse => $this->asToken($this->tokenFor($as->fresh()), $method, $at.'/companies/'.$which);
        $states = fn (): array => LegalEntityCompany::query()->withoutLegalEntityScope()->orderBy('id')->pluck('link_state')->all();
        $before = $states();

        foreach (['whoever holds another of its companies' => $one, 'whoever was given the entity and no company' => $granted] as $who => $as) {
            foreach ([['DELETE', ''], ['POST', '/verify']] as [$method, $act]) {
                $nobodys = $ask($as, $method, '2000000000'.$act)->assertNotFound()->getContent();

                foreach ([$verified, $proposed] as $link) {
                    $this->assertSame($nobodys, $ask($as, $method, $link->id.$act)->assertNotFound()->getContent(), $who.' is told that the link is there');
                }
            }
        }

        $this->assertSame($before, $states());

        // The page says that there are others and not which they are, so that no client offers these two acts there.
        $names = collect($this->asToken($this->tokenFor($one->fresh()), 'GET', $at)->assertOk()->json('data.company_links'))->pluck('company_name', 'company_id')->sortKeys()->all();
        $this->assertSame([$first->id => 'First Company', $second->id => null, $third->id => null], $names);

        $ask($all, 'POST', $proposed->id.'/verify')->assertOk()->assertJsonPath('data.link_state', LegalEntityCompany::VERIFIED);
        $ask($all, 'DELETE', (string) $verified->id)->assertOk()->assertJsonPath('data.link_state', LegalEntityCompany::UNLINKED);

        // A grant that was taken back takes this with it.
        $all->companyAccess()->where('company_id', $third->id)->delete();
        $ask($all, 'DELETE', (string) $proposed->id)->assertNotFound();

        // The owner takes off a company they closed as well. Nobody else could.
        $third->forceFill(['is_active' => false])->save();
        $ask($owner, 'DELETE', (string) $proposed->id)->assertOk()->assertJsonPath('data.link_state', LegalEntityCompany::UNLINKED);
    }

    #[Test]
    public function a_person_cannot_record_a_fact_as_the_ai(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );

        // §5's four provenances mean what they say. `ai_proposed` means "a model extracted this and
        // nobody has looked", so a human-initiated write claiming it would be a false statement
        // about where the fact came from — which is the whole thing the split exists to prevent.
        $this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$entity->id.'/facts', [
            'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
            'value' => ['label' => 'General trading'],
            'provenance' => LegalFactKey::AI_PROPOSED,
            'effective_from' => '2026-01-01',
        ])->assertStatus(422)
            ->assertJsonPath('problems', ['not_recordable_by_a_person:ai_proposed']);
    }

    #[Test]
    public function recording_a_fact_supersedes_the_one_it_replaces_rather_than_editing_it(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );

        $original = $this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$entity->id.'/facts', [
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'First Owner', 'percentage' => 100],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ])->assertCreated()->json('data');

        $replacement = $this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$entity->id.'/facts', [
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Second Owner', 'percentage' => 100],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-07-01',
            'supersedes' => $original['id'],
        ])->assertCreated()->json('data');

        $closed = LegalEntityFact::query()->withoutLegalEntityScope()->find($original['id']);

        // §8: "Prevent silent retroactive rewriting of prior filings or decisions." The old row is
        // still there, still says "First Owner", and now says when it stopped being true.
        $this->assertSame('First Owner', $closed?->value['name']);
        $this->assertSame((int) $replacement['id'], (int) $closed?->superseded_by_id);
        $this->assertSame('2026-06-30', $closed?->effective_to?->toDateString());

        $current = $this->actingAs($manager)->getJson('/api/v1/legal/entities/'.$entity->id)
            ->assertOk()->json('data.facts');

        $this->assertCount(1, $current, 'a superseded fact is not current');
        $this->assertSame('Second Owner', $current[0]['value']['name']);
    }

    #[Test]
    public function a_cap_table_that_does_not_add_up_is_reported_and_not_refused(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );

        // Nothing recorded: null, not zero. §9 — unknown is not the same as wrong.
        $this->assertNull(
            $this->actingAs($manager)->getJson('/api/v1/legal/entities/'.$entity->id)
                ->assertOk()->json('data.shareholding'),
        );

        foreach ([['A', 60], ['B', 30]] as [$name, $pct]) {
            $this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$entity->id.'/facts', [
                'fact_key' => LegalFactKey::SHAREHOLDER,
                'value' => ['name' => $name, 'percentage' => $pct],
                'provenance' => LegalFactKey::ASSERTED,
                'effective_from' => '2026-01-01',
            ])->assertCreated();
        }

        // Accepted, and reported as incomplete. A partial cap table is a legitimate state during
        // onboarding; refusing the second shareholder because the first does not sum to 100 would
        // make the table unenterable.
        $shareholding = $this->actingAs($manager)->getJson('/api/v1/legal/entities/'.$entity->id)
            ->assertOk()->json('data.shareholding');

        $this->assertSame('90.0000', $shareholding['total']);
        $this->assertSame('under_one_hundred', $shareholding['problem']);
    }

    #[Test]
    public function a_percentage_outside_nought_to_a_hundred_is_refused(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first);

        $manager = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES],
            [$first->id],
        );

        $this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$entity->id.'/facts', [
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Over Full', 'percentage' => 140],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ])->assertStatus(422)
            ->assertJsonPath('problems', ['out_of_range:percentage']);

        // A word is not a number that is too large, and neither is half a person.
        $said = fn (string $key, array $value): string => (string) $this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$entity->id.'/facts', [
            'fact_key' => $key, 'value' => $value, 'effective_from' => '2026-01-01',
        ])->assertStatus(422)->json('details.0.en');

        $this->assertSame('This is not a number.', $said(LegalFactKey::SHAREHOLDER, ['name' => 'Somebody', 'percentage' => 'a third']));
        $this->assertSame('This has to be a whole number.', $said(LegalFactKey::EMPLOYEE_COUNT, ['count' => 'about ten']));
        $this->assertSame('This has to be a whole number.', $said(LegalFactKey::EMPLOYEE_COUNT, ['count' => '10.5']));
    }

    #[Test]
    public function the_fact_key_catalogue_tells_a_client_which_keys_are_masked(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $body = $this->actingAs($reader)->getJson('/api/v1/legal/fact-keys')->assertOk()->json();

        $keys = collect($body['data'])->keyBy('key');

        $this->assertCount(count(LegalFactKey::all()), $body['data']);
        $this->assertTrue($keys[LegalFactKey::ULTIMATE_BENEFICIAL_OWNER]['sensitive']);
        $this->assertTrue($keys[LegalFactKey::BANK_ACCOUNT]['sensitive']);
        $this->assertFalse($keys[LegalFactKey::MARKET]['sensitive']);
        $this->assertSame(['name', 'percentage'], $keys[LegalFactKey::SHAREHOLDER]['required']);

        // A form asks for a record's own fields beside what every record is told, so no two share a name.
        $told = [
            'fact_key', 'value', 'effective_from', 'effective_to', 'provenance', 'source_note', 'evidence_document_id',
            'caused_by_act_id', 'supersedes', 'correction', 'reason', 'how_differs', 'held_since',
        ];
        $fields = collect($body['data'])->flatMap(static fn (array $kind): array => array_column($kind['fields'], 'key'));
        $this->assertSame([], $fields->intersect($told)->values()->all());

        // The client must be able to tell which provenances an engine will actually read, so that
        // a screen can mark a proposal as not counted rather than showing it beside a fact.
        $this->assertSame(LegalFactKey::AUTHORITATIVE, $body['meta']['authoritative']);
        $this->assertNotContains(LegalFactKey::AI_PROPOSED, $body['meta']['authoritative']);

        // Every place, registration and status a form offers has a name in both languages.
        foreach ([
            'establishment_kinds' => LegalEntityEstablishment::KINDS,
            'registration_kinds' => LegalRegistrationKind::KNOWN,
            'registration_statuses' => LegalEntityRegistration::STATUSES,
            'filing_frequencies' => array_keys(FilingCycle::MONTHS),
        ] as $list => $known) {
            $this->assertSame($known, array_column($body['meta'][$list], 'key'));

            foreach ($body['meta'][$list] as $row) {
                $this->assertDoesNotMatchRegularExpression('/^legal_entities\\./', $row['name'], $row['key'].' has no English name');
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $row['name_ar'], $row['key'].' has no Arabic name');
            }
        }

        // So has every kind of fact, every field of it and every choice of a field. An account's
        // number is not called an identity number.
        $named = $keys->flatMap(static fn (array $kind): array => [$kind, ...$kind['fields'], ...collect($kind['fields'])->flatMap(static fn (array $field): array => $field['choices'])->all()]);
        $this->assertSame([], $named->filter(static fn (array $row): bool => str_starts_with($row['name'], 'legal_entities.') || preg_match('/\p{Arabic}/u', $row['name_ar']) !== 1)->pluck('key')->all());
        $this->assertSame('Account number', collect($keys[LegalFactKey::BANK_ACCOUNT]['fields'])->firstWhere('key', 'identifier')['name']);

        foreach ($body['meta']['decided_by'] as $about => $kinds) {
            $this->assertNotSame([], $kinds, $about);
            $this->assertSame([], array_diff($kinds, GovernanceActKind::all()), $about);
        }
    }

    /** A verified link from a fresh entity to one company. */
    private function linkedEntity(Company $company, string $name = 'Linked Entity'): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) ($company->country_code ?: 'KW'),
        ]);

        $this->link($entity, $company, LegalEntityCompany::VERIFIED, $this->userWith([], [], true));

        return $entity;
    }

    private function link(LegalEntity $entity, Company $company, string $state, User $by): LegalEntityCompany
    {
        return LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $state,
            'verified_by' => $state === LegalEntityCompany::VERIFIED ? $by->id : null,
            'verified_at' => $state === LegalEntityCompany::VERIFIED ? now() : null,
        ]);
    }

    private function factOn(LegalEntity $entity, string $key, array $value): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);
    }

    /**
     * A bearer token for this user, with the re-authentication window already open.
     *
     * SEC-03 stamps `reauth_confirmed_at` on the **token row**, not on the user, and
     * `Reauthentication::isFresh(null)` is deliberately true — a request with no Sanctum token is
     * not a token whose window has lapsed. So a test that calls `actingAs()` and expects `reauth`
     * to refuse it is testing nothing: there is no token to be stale. Every request that has to go
     * through `reauth` is made with a real token here, the way `ReauthenticationTest` does.
     */
    private function tokenFor(User $user, bool $confirmed = true): string
    {
        $plain = $user->createToken('Test device', $user->permissionKeys() ?: ['*'])->plainTextToken;

        $row = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $row);

        $row->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }

    /**
     * Make a request as the holder of a token.
     *
     * `forgetGuards()` for the reason `ReauthenticationTest` records: one application serves every
     * request inside a test and Sanctum's guard caches the first user it resolves, so a second
     * token in the same test is silently ignored and the assertion passes for the wrong reason.
     *
     * @param  array<string, mixed>  $payload
     */
    private function asToken(string $token, string $method, string $uri, array $payload = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri, $payload);
    }
}
