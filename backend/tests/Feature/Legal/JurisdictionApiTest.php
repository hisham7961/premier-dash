<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Country Builder's eight endpoints, over HTTP.
 *
 * Three things are being held here that the registry's own tests cannot reach.
 *
 * The **gate**: reading the registry costs `legal.view` and changing it costs
 * `legal.manage_jurisdictions`, and the second is not implied by the first. §29 permits sharing
 * public legal knowledge "without company facts", which is why a reader gets the list at all.
 *
 * The **sentence**: a refusal has to be answerable. A 422 carries the problem keys; a 409 carries the
 * counts, because "this is in use" is not something an owner can act on and "one child jurisdiction
 * and two registrations" is.
 *
 * The **disclaimer**: §4's "No coverage means unknown, not 100% compliance" is a property of what the
 * screen says, not only of what the column holds. So the list carries the sentence, every row carries
 * `has_coverage` next to the status, and a payload that names `coverage_status` is refused with a
 * message that explains why rather than being quietly dropped.
 */
final class JurisdictionApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/legal/jurisdictions';

    // ── The gate ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function reading_the_registry_needs_legal_view_and_nothing_more(): void
    {
        $this->seedPermissions();

        $this->getJson(self::BASE)->assertUnauthorized();

        $outsider = $this->userWith([Permissions::FINANCE_VIEW]);
        $this->actingAs($outsider)->getJson(self::BASE)->assertForbidden();

        // A reader with `legal.view` alone and no management permission: §29's public legal
        // knowledge, which is the whole point of the registry being readable.
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);
        $this->actingAs($reader)->getJson(self::BASE)->assertOk();
    }

    #[Test]
    public function every_write_needs_the_country_builder_permission(): void
    {
        $jurisdiction = $this->jurisdiction();
        $authority = $this->authority($jurisdiction);
        $reader = $this->reader();

        $base = self::BASE.'/'.$jurisdiction->id;

        foreach ([
            'create a jurisdiction' => ['postJson', self::BASE, ['code' => 'KW']],
            'edit a jurisdiction' => ['patchJson', $base, ['name' => 'Renamed']],
            'remove a jurisdiction' => ['deleteJson', $base, []],
            'create an authority' => ['postJson', $base.'/authorities', ['code' => 'X']],
            'edit an authority' => ['patchJson', $base.'/authorities/'.$authority->id, ['name' => 'X']],
            'remove an authority' => ['deleteJson', $base.'/authorities/'.$authority->id, []],
        ] as $what => [$method, $uri, $payload]) {
            $this->actingAs($reader)->{$method}($uri, $payload)->assertForbidden($what);
        }

        // And nothing happened on any of those attempts.
        self::assertSame('United Arab Emirates', $jurisdiction->fresh()?->name);
        self::assertNotNull($authority->fresh());
        self::assertSame(1, Jurisdiction::query()->count());
    }

    // ── Reading ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_list_says_in_words_that_a_listed_country_is_not_a_covered_country(): void
    {
        $this->jurisdiction();

        $body = $this->actingAs($this->reader())->getJson(self::BASE)->assertOk()->json();

        self::assertSame(Jurisdiction::LEVELS, $body['meta']['levels']);
        self::assertSame(Jurisdiction::COVERAGE, $body['meta']['coverage_states']);
        self::assertSame(LegalAuthority::KINDS, $body['meta']['authority_kinds']);

        // The sentence itself, resolved and not a missing translation key. A registry that lists a
        // country reads as a country that is covered unless something on the screen says otherwise.
        self::assertNotSame('legal.jurisdiction_registry_is_not_coverage', $body['meta']['coverage_note']);
        self::assertNotEmpty($body['meta']['coverage_note']);

        // And per row, the question a reader deciding whether to trust a figure actually asks.
        self::assertSame('unknown', $body['data'][0]['coverage_status']);
        self::assertFalse($body['data'][0]['has_coverage']);
    }

    #[Test]
    public function has_coverage_is_not_a_synonym_for_a_status_that_is_not_unknown(): void
    {
        $researched = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $active = $this->jurisdiction(['code' => 'KW', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت']);

        // Set past the registry, which refuses `coverage_status` on purpose: this is M3's pack
        // writing it, simulated.
        $researched->forceFill(['coverage_status' => 'researched'])->save();
        $active->forceFill(['coverage_status' => 'active'])->save();

        $rows = collect($this->actingAs($this->reader())->getJson(self::BASE)->assertOk()->json('data'))
            ->keyBy('code');

        // "Researched" is a country somebody has read about. It is not a country whose figures can be
        // trusted, and §4 turns on that distinction being visible rather than inferred.
        self::assertSame('researched', $rows['AE']['coverage_status']);
        self::assertFalse($rows['AE']['has_coverage']);

        self::assertSame('active', $rows['KW']['coverage_status']);
        self::assertTrue($rows['KW']['has_coverage']);
    }

    #[Test]
    public function the_list_filters_by_country_level_and_parent(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $dubai = $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE',
            'parent_id' => $uae->id, 'name' => 'Dubai', 'name_ar' => 'دبي',
        ]);
        $this->jurisdiction([
            'code' => 'KW', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
        ]);

        $reader = $this->reader();

        $codes = fn (string $query): array => collect(
            $this->actingAs($reader)->getJson(self::BASE.$query)->assertOk()->json('data')
        )->pluck('code')->sort()->values()->all();

        self::assertSame(['AE', 'AE-DU', 'KW'], $codes(''));
        self::assertSame(['AE', 'AE-DU'], $codes('?country=ae'), 'the country filter is case-insensitive');
        self::assertSame(['AE-DU'], $codes('?level=emirate'));
        self::assertSame(['AE-DU'], $codes('?parent_id='.$uae->id));

        // The roots, which is how the Country Builder draws its first column.
        self::assertSame(['AE', 'KW'], $codes('?parent_id=none'));

        self::assertSame((int) $uae->id, $dubai->fresh()?->parent_id);
    }

    #[Test]
    public function one_jurisdiction_reads_with_its_lineage_children_authorities_and_dependents(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $dubai = $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE',
            'parent_id' => $uae->id, 'name' => 'Dubai', 'name_ar' => 'دبي',
        ]);
        $difc = $this->jurisdiction([
            'code' => 'AE-DIFC', 'level' => 'free_zone', 'country_code' => 'AE',
            'parent_id' => $dubai->id, 'name' => 'DIFC', 'name_ar' => 'مركز دبي المالي',
        ]);
        $this->authority($difc, ['code' => 'DFSA', 'kind' => 'regulator']);

        $body = $this->actingAs($this->reader())->getJson(self::BASE.'/'.$difc->id)->assertOk()->json('data');

        // Nearest first, this row included: a client renders "DIFC · Dubai · UAE" from one request.
        self::assertSame(['AE-DIFC', 'AE-DU', 'AE'], array_column($body['lineage'], 'code'));
        self::assertSame(['DFSA'], array_column($body['authorities'], 'code'));
        self::assertSame([], $body['children']);
        self::assertSame(1, $body['authorities_count']);
        self::assertSame('AE-DU', $body['parent']['code']);

        $parent = $this->actingAs($this->reader())->getJson(self::BASE.'/'.$dubai->id)->assertOk();
        self::assertSame(['AE-DIFC'], array_column($parent->json('data.children'), 'code'));
        self::assertSame(1, $parent->json('data.children_count'));
        self::assertSame(1, $parent->json('meta.dependents.children'));
    }

    #[Test]
    public function a_jurisdiction_that_does_not_exist_reads_as_404(): void
    {
        $reader = $this->reader();

        $this->actingAs($reader)->getJson(self::BASE.'/999999')->assertNotFound();

        $manager = $this->manager();
        $this->actingAs($manager)->patchJson(self::BASE.'/999999', ['name' => 'X'])->assertNotFound();
        $this->actingAs($manager)->deleteJson(self::BASE.'/999999')->assertNotFound();
        $this->actingAs($manager)->postJson(self::BASE.'/999999/authorities', [
            'code' => 'X', 'kind' => 'tax', 'name' => 'X', 'name_ar' => 'س',
        ])->assertNotFound();
    }

    // ── Writing ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function creating_a_jurisdiction_returns_it_and_records_who_did_it(): void
    {
        $manager = $this->manager();

        $body = $this->actingAs($manager)->postJson(self::BASE, [
            'code' => 'ae',
            'level' => 'country',
            'country_code' => 'ae',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'currency_code' => 'aed',
            'timezone' => 'Asia/Dubai',
            'fiscal_year_start_month' => 1,
            'fiscal_year_start_day' => 1,
        ])->assertCreated()->json('data');

        // Normalised on the way in, so a code typed in either case is the same registry entry.
        self::assertSame('AE', $body['code']);
        self::assertSame('AE', $body['country_code']);
        self::assertSame('AED', $body['currency_code']);
        self::assertSame('unknown', $body['coverage_status']);
        self::assertFalse($body['has_coverage']);

        $row = Jurisdiction::query()->whereKey($body['id'])->firstOrFail();
        self::assertSame((int) $manager->id, (int) $row->created_by);

        $audit = DB::table('audit_logs')->where('action', 'legal.jurisdiction.created')->first();
        self::assertNotNull($audit);
        self::assertSame((int) $manager->id, (int) $audit->user_id);
        self::assertSame('AE', json_decode((string) $audit->context, true)['code']);
    }

    #[Test]
    public function naming_coverage_status_is_refused_with_the_reason_and_not_ignored(): void
    {
        $manager = $this->manager();

        $refusal = $this->actingAs($manager)->postJson(self::BASE, [
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات',
            'coverage_status' => 'active',
        ])->assertStatus(422);

        self::assertContains('coverage_is_not_set_by_hand', $refusal->json('problems'));

        // Its own message, not the generic "rejected". A client that tried this has misunderstood
        // what the field is, and a generic refusal would leave it misunderstanding.
        self::assertNotSame(__('legal.jurisdiction_rejected'), $refusal->json('message'));
        self::assertSame(__('legal.jurisdiction_coverage_is_not_set_by_hand'), $refusal->json('message'));

        self::assertSame(0, Jurisdiction::query()->count());

        // And the same on an edit, where it would be a change to a figure already on a screen.
        $row = $this->jurisdiction();
        $this->actingAs($manager)
            ->patchJson(self::BASE.'/'.$row->id, ['coverage_status' => 'verified'])
            ->assertStatus(422);

        self::assertSame('unknown', $row->fresh()?->coverage_status);
    }

    #[Test]
    public function a_refusal_names_every_field_that_was_wrong_at_once(): void
    {
        $refusal = $this->actingAs($this->manager())->postJson(self::BASE, [
            'code' => 'AE DU',
            'level' => 'planet',
            'country_code' => 'AE',
            'name' => 'Somewhere',
            'name_ar' => 'مكان ما',
            'timezone' => 'Asia/Atlantis',
            'fiscal_year_start_month' => 2,
            'fiscal_year_start_day' => 30,
        ])->assertStatus(422);

        // One round trip, not four. A curator entering a country they researched should be told
        // everything that is wrong with it, not the first thing.
        $problems = $refusal->json('problems');
        self::assertContains('malformed:code', $problems);
        self::assertContains('unknown:level', $problems);
        self::assertContains('not_a_timezone:timezone', $problems);
        self::assertContains('not_a_date_every_year:fiscal_year_start_day', $problems);
    }

    #[Test]
    public function a_currency_code_that_is_not_three_letters_is_still_refused_over_http(): void
    {
        // The controller validates length only and lets `JurisdictionRegistry` state the shape, so
        // that there is one rule and one message. This is the case that would be lost if the registry
        // ever stopped checking: the endpoint's own rule no longer catches it.
        $manager = $this->manager();

        foreach (['a word' => 'dollars', 'two letters' => 'AE', 'four letters' => 'USDX'] as $what => $code) {
            $refusal = $this->actingAs($manager)->postJson(self::BASE, [
                'code' => 'AE',
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات',
                'currency_code' => $code,
            ])->assertStatus(422, $what);

            self::assertContains('not_a_currency_code:currency_code', $refusal->json('problems'), $what);
        }

        self::assertSame(0, Jurisdiction::query()->count());
    }

    #[Test]
    public function naming_a_parent_that_does_not_exist_reads_as_404_rather_than_422(): void
    {
        // The distinction is worth keeping: 422 means "what you sent is wrong", 404 means "the thing
        // you pointed at is gone", and a Country Builder that just reloaded a stale tree needs the
        // second to tell it to refetch.
        $refusal = $this->actingAs($this->manager())->postJson(self::BASE, [
            'code' => 'AE-DU',
            'level' => 'emirate',
            'country_code' => 'AE',
            'name' => 'Dubai',
            'name_ar' => 'دبي',
            'parent_id' => 999999,
        ])->assertNotFound();

        self::assertSame(['unknown:parent'], $refusal->json('problems'));
    }

    #[Test]
    public function editing_a_jurisdiction_changes_only_what_was_sent(): void
    {
        $row = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE', 'timezone' => 'Asia/Dubai']);
        $manager = $this->manager();

        $body = $this->actingAs($manager)
            ->patchJson(self::BASE.'/'.$row->id, ['notes' => 'Federal and emirate levels are separate.'])
            ->assertOk()->json('data');

        self::assertSame('Federal and emirate levels are separate.', $body['notes']);
        self::assertSame('AE', $body['code'], 'a partial payload is not a request to clear the rest');
        self::assertSame('United Arab Emirates', $body['name']);
        self::assertSame('Asia/Dubai', $body['timezone']);

        $audit = DB::table('audit_logs')->where('action', 'legal.jurisdiction.updated')->first();
        self::assertNotNull($audit);
        // The audit records which fields were named, which is the question asked of it later.
        self::assertSame(['notes'], json_decode((string) $audit->changes, true));
    }

    // ── Removal ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function removing_a_jurisdiction_in_use_answers_409_with_the_counts(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE',
            'parent_id' => $uae->id, 'name' => 'Dubai', 'name_ar' => 'دبي',
        ]);
        $this->authority($uae);

        LegalEntity::query()->withoutLegalEntityScope()->create([
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'name' => 'An entity registered here',
            'country_code' => 'AE',
            'jurisdiction_id' => $uae->id,
        ]);

        Approval::query()->create([
            'operation' => 'legal.source_version.accept',
            'scope_kind' => Approval::SCOPE_GLOBAL,
            'jurisdiction_id' => $uae->id,
            'payload' => ['anything' => 'at all'],
            'payload_digest' => str_repeat('b', 64),
            'status' => Approval::PENDING,
            'requested_by' => $this->manager()->id,
            'requested_at' => now(),
        ]);

        // Work about that entity, in a company the manager does reach. It names the entity, so it is
        // reached through the entity and not around it.
        [, $company] = $this->seedCompanies();
        DB::table('user_company_access')->insert(['user_id' => $this->manager()->id, 'company_id' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tasks')->insert([
            'kind' => Task::REGISTRATION_RENEWAL, 'scope_kind' => 'legal_entity', 'title' => 'Renew the licence', 'jurisdiction_id' => $uae->id,
            'company_id' => $company->id, 'legal_entity_id' => LegalEntity::query()->withoutLegalEntityScope()->sole()->id,
        ]);

        // Whoever does not reach the entity is refused all the same, and told that something is in
        // the way without being told how much another company has on file here.
        $outside = $this->actingAs($this->manager()->fresh())->deleteJson(self::BASE.'/'.$uae->id)->assertStatus(409);
        self::assertSame([], $outside->json('meta.dependents.records'));
        self::assertSame(0, $outside->json('meta.dependents.records_total'));
        self::assertTrue($outside->json('meta.others_you_cannot_open'));
        self::assertStringContainsString('belong to companies you cannot open', (string) $outside->json('message'));

        DB::table('user_legal_entity_access')->insert([
            'user_id' => $this->manager()->id,
            'legal_entity_id' => LegalEntity::query()->withoutLegalEntityScope()->sole()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $refusal = $this->actingAs($this->manager()->fresh())
            ->deleteJson(self::BASE.'/'.$uae->id)
            ->assertStatus(409);

        self::assertSame(['jurisdiction_is_in_use'], $refusal->json('problems'));
        self::assertFalse($refusal->json('meta.others_you_cannot_open'));

        // The counts, because this is the answer an owner can act on.
        $dependents = $refusal->json('meta.dependents');
        self::assertSame(1, $dependents['children']);
        self::assertSame(1, $dependents['authorities']);
        self::assertSame(1, $dependents['records']['legal_entities']);
        self::assertSame(1, $dependents['records']['tasks']);
        self::assertSame(1, $dependents['authorisations']['approvals']);

        self::assertDatabaseHas('jurisdictions', ['id' => $uae->id]);
        self::assertSame(0, DB::table('audit_logs')->where('action', 'legal.jurisdiction.removed')->count());
    }

    #[Test]
    public function removing_an_unused_jurisdiction_succeeds_and_is_recorded(): void
    {
        $row = $this->jurisdiction();

        $this->actingAs($this->manager())
            ->deleteJson(self::BASE.'/'.$row->id)
            ->assertOk()
            ->assertJsonPath('data.removed', true);

        self::assertDatabaseMissing('jurisdictions', ['id' => $row->id]);

        $audit = DB::table('audit_logs')->where('action', 'legal.jurisdiction.removed')->first();
        self::assertNotNull($audit, 'the row is gone, so the audit entry is the only record that it existed');
        self::assertSame('AE', json_decode((string) $audit->context, true)['code']);
    }

    // ── Authorities ──────────────────────────────────────────────────────────────────

    #[Test]
    public function an_authority_is_created_under_its_jurisdiction_and_nowhere_else(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $kuwait = $this->jurisdiction([
            'code' => 'KW', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
        ]);
        $manager = $this->manager();

        $body = $this->actingAs($manager)->postJson(self::BASE.'/'.$uae->id.'/authorities', [
            'code' => 'fta',
            'kind' => 'tax',
            'name' => 'Federal Tax Authority',
            'name_ar' => 'الهيئة الاتحادية للضرائب',
            'website' => 'https://tax.gov.ae/',
        ])->assertCreated()->json('data');

        self::assertSame('FTA', $body['code']);
        self::assertSame((int) $uae->id, $body['jurisdiction_id']);

        // The route's jurisdiction wins: an authority cannot be filed under a country the URL does
        // not name, whatever the body says.
        $elsewhere = $this->actingAs($manager)->postJson(self::BASE.'/'.$kuwait->id.'/authorities', [
            'code' => 'MOF',
            'kind' => 'ministry',
            'name' => 'Ministry of Finance',
            'name_ar' => 'وزارة المالية',
            'jurisdiction_id' => $uae->id,
        ])->assertCreated()->json('data');

        self::assertSame((int) $kuwait->id, $elsewhere['jurisdiction_id']);
    }

    #[Test]
    public function every_authority_is_listed_once_with_the_place_it_belongs_to(): void
    {
        $here = $this->jurisdiction(['code' => 'ZN', 'country_code' => 'ZN', 'name' => 'Synthetic North']);
        $there = $this->jurisdiction(['code' => 'ZS', 'country_code' => 'ZS', 'name' => 'Synthetic South']);
        $this->authority($there, ['code' => 'S1', 'name' => 'Southern Office']);
        $this->authority($here, ['code' => 'N1', 'name' => 'Northern Office']);

        $rows = $this->actingAs($this->reader())->getJson('/api/v1/legal/authorities')->assertOk()->json('data');

        self::assertSame(
            [['Northern Office', 'Synthetic North'], ['Southern Office', 'Synthetic South']],
            array_map(static fn (array $row): array => [$row['name'], $row['jurisdiction']['name']], $rows),
        );
        $this->actingAs($this->userWith([]))->getJson('/api/v1/legal/authorities')->assertForbidden();
    }

    #[Test]
    public function an_authority_of_another_jurisdiction_is_not_reachable_through_this_one(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $kuwait = $this->jurisdiction([
            'code' => 'KW', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
        ]);
        $theirs = $this->authority($kuwait);
        $manager = $this->manager();

        // Not a 403 and not a silent success: the pair is the identity, so a mismatch is a 404.
        $this->actingAs($manager)
            ->patchJson(self::BASE.'/'.$uae->id.'/authorities/'.$theirs->id, ['name' => 'Renamed'])
            ->assertNotFound();

        $this->actingAs($manager)
            ->deleteJson(self::BASE.'/'.$uae->id.'/authorities/'.$theirs->id)
            ->assertNotFound();

        self::assertSame('Federal Tax Authority', $theirs->fresh()?->name);
    }

    #[Test]
    public function removing_an_authority_that_issued_something_answers_409_with_the_counts(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $authority = $this->authority($uae);

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'name' => 'An entity',
            'country_code' => 'AE',
        ]);

        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $uae->id,
            'authority_id' => $authority->id,
            'kind' => 'tax',
            'number' => 'TRN-100',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $outside = $this->actingAs($this->manager())
            ->deleteJson(self::BASE.'/'.$uae->id.'/authorities/'.$authority->id)
            ->assertStatus(409);
        self::assertSame(0, $outside->json('meta.dependents.registrations'));
        self::assertTrue($outside->json('meta.others_you_cannot_open'));

        DB::table('user_legal_entity_access')->insert([
            'user_id' => $this->manager()->id,
            'legal_entity_id' => $entity->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $refusal = $this->actingAs($this->manager()->fresh())
            ->deleteJson(self::BASE.'/'.$uae->id.'/authorities/'.$authority->id)
            ->assertStatus(409);

        self::assertSame(['authority_is_in_use'], $refusal->json('problems'));
        self::assertFalse($refusal->json('meta.others_you_cannot_open'));
        self::assertSame(1, $refusal->json('meta.dependents.registrations'));
        self::assertSame(0, $refusal->json('meta.dependents.sources'));

        // The registration still names its issuer. Letting the delete through would have set it to
        // null, leaving a tax number nobody issued.
        self::assertSame(
            (int) $authority->id,
            (int) DB::table('legal_entity_registrations')->where('number', 'TRN-100')->value('authority_id'),
        );
    }

    #[Test]
    public function removing_an_unused_authority_succeeds_and_is_recorded(): void
    {
        $uae = $this->jurisdiction();
        $authority = $this->authority($uae);

        $this->actingAs($this->manager())
            ->deleteJson(self::BASE.'/'.$uae->id.'/authorities/'.$authority->id)
            ->assertOk()
            ->assertJsonPath('data.removed', true);

        self::assertDatabaseMissing('legal_authorities', ['id' => $authority->id]);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'legal.authority.removed')->count());
    }

    #[Test]
    public function an_authority_website_that_cannot_be_followed_is_refused_over_http_too(): void
    {
        $uae = $this->jurisdiction();

        $refusal = $this->actingAs($this->manager())->postJson(self::BASE.'/'.$uae->id.'/authorities', [
            'code' => 'INTERNAL',
            'kind' => 'tax',
            'name' => 'Something on the metadata service',
            'name_ar' => 'شيء ما',
            'website' => 'https://169.254.169.254/latest/meta-data/',
        ])->assertStatus(422);

        self::assertSame(['not_a_url:website'], $refusal->json('problems'));
        self::assertSame(0, LegalAuthority::query()->count());
    }

    #[Test]
    public function the_legal_http_layer_never_turns_a_jurisdiction_currency_into_a_money_figure(): void
    {
        // MCC-10: a currency code the server accepted without checking it exists produced a figure
        // labelled in an invented currency, and `CurrencyPrecision` fell back to two decimals, so a
        // dinar rendered to two places instead of three. `CurrencyMembershipTest` is the guard, and
        // `jurisdictions.currency_code` is deliberately outside it — a country's statutory currency is
        // a fact about that country whether or not this installation has synchronised it, and §6 names
        // Syria and Iraq as research targets.
        //
        // That exemption is only safe while the field stays a label and never becomes an input to a
        // rate, a conversion or a precision. `ModuleBoundaryTest` holds that for `app/Domain/Legal`,
        // which may import nothing but Access and Approvals. This holds it for the directory
        // `ModuleBoundaryTest` does not reach.
        //
        // The match is on the raw file, comments included, which is deliberate: it is cheap and it
        // cannot be slipped past by a dynamic call. The cost is that nothing in these files may spell
        // the Money module's namespace even in prose — a small price, and the first version of this
        // test caught exactly that in its own explanatory comment.
        $offenders = [];
        $directory = app_path('Http/Controllers/Api/V1/Legal');

        self::assertDirectoryExists($directory);

        foreach (glob($directory.'/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);

            foreach (['App\\Domain\\Money', 'CurrencyPrecision', 'CurrencyConverter', 'RateCalendar', 'MoneySum'] as $symbol) {
                if (str_contains($source, $symbol)) {
                    $offenders[] = basename($file).' mentions '.$symbol;
                }
            }
        }

        self::assertSame([], $offenders, 'a Legal endpoint reached for a money helper. If a statutory '
            .'amount now has to be computed, check the currency exists where that happens — '
            .'Currency::codeRules() — rather than relying on the registry having accepted a shape.');

        self::assertGreaterThan(1, count(glob($directory.'/*.php') ?: []), 'the walk found almost nothing');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    private ?User $reader = null;

    private ?User $manager = null;

    /** `legal.view` alone: §29's reader of public legal knowledge. */
    private function reader(): User
    {
        if ($this->reader === null) {
            $this->seedPermissions();
            $this->reader = $this->userWith([Permissions::LEGAL_VIEW]);
        }

        return $this->reader;
    }

    /** `legal.view` plus the Country Builder. */
    private function manager(): User
    {
        if ($this->manager === null) {
            $this->seedPermissions();
            $this->manager = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_JURISDICTIONS,
            ]);
        }

        return $this->manager;
    }

    private function jurisdiction(array $overrides = []): Jurisdiction
    {
        return Jurisdiction::query()->create($overrides + [
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            'is_active' => true,
        ]);
    }

    private function authority(Jurisdiction $jurisdiction, array $overrides = []): LegalAuthority
    {
        return LegalAuthority::query()->create($overrides + [
            'jurisdiction_id' => $jurisdiction->id,
            'code' => 'FTA',
            'kind' => 'tax',
            'name' => 'Federal Tax Authority',
            'name_ar' => 'الهيئة الاتحادية للضرائب',
        ]);
    }
}
