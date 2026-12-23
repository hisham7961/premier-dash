<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\PlaceRegister;
use App\Domain\Legal\Profile\RegistrationRegister;
use App\Models\Company;
use App\Models\FiscalPosition;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreesToTaxChanges;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Where a company is and who it is registered with, written down and read back as of a day.
 */
final class EntityPlacesAndRegistrationsTest extends TestCase
{
    use AgreesToTaxChanges;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private User $clerk;

    private Jurisdiction $country;

    private Jurisdiction $emirate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->clerk = $this->clerkOf($this->company);
        $this->country = $this->placeOnTheMap('AE');
        $this->emirate = $this->placeOnTheMap('AE-DU', 'AE', 'emirate', $this->country);
    }

    // ------------------------------------------------------------------ places

    #[Test]
    public function a_place_with_no_warehouse_in_the_erp_is_recorded_and_belongs_to_its_entity_alone(): void
    {
        $theirs = $this->entityOf($this->other, ['name' => 'Not Theirs To Open']);
        $place = $this->write('establishments', [
            'kind' => 'branch', 'name' => 'Example Branch', 'jurisdiction_id' => $this->emirate->id, 'opened_on' => '2024-03-01',
        ])->assertCreated()
            // Filled in from the emirate, which is in one country and no other.
            ->assertJsonPath('data.country_code', 'AE')
            ->assertJsonPath('data.warehouse_id', null)
            ->assertJsonPath('data.provenance', 'asserted')
            ->json('data.id');

        $stranger = $this->clerkOf($this->other);
        $this->actingAs($stranger)->getJson($this->entityUrl($this->entity, 'establishments'))->assertNotFound();
        $this->actingAs($stranger)->patchJson($this->entityUrl($theirs, 'establishments/'.$place), ['name' => 'Taken'])->assertNotFound();
        $this->actingAs($stranger)->postJson($this->entityUrl($theirs, 'establishments/'.$place.'/close'), ['closed_on' => '2024-04-01'])->assertNotFound();
        $this->assertSame('Example Branch', LegalEntityEstablishment::query()->withoutLegalEntityScope()->findOrFail($place)->name);
    }

    #[Test]
    public function a_warehouse_is_named_only_where_its_company_is_this_entity(): void
    {
        $mine = $this->warehouseOf($this->company, 'Example Store');
        $theirs = $this->warehouseOf($this->other, 'Another Store');
        $both = $this->clerkOf($this->company, $this->other);
        $body = ['kind' => 'warehouse', 'name' => 'Store', 'country_code' => 'AE'];

        // The writer does not hold the other company, so its warehouse does not exist for them.
        $this->write('establishments', $body + ['warehouse_id' => $theirs->id])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:warehouse_id']);
        // One who holds both is told what is wrong: that store is another company's.
        $this->actingAs($both)->postJson($this->entityUrl($this->entity, 'establishments'), $body + ['warehouse_id' => $theirs->id])
            ->assertStatus(422)->assertJsonPath('problems', ['belongs_to_another_company:warehouse_id']);
        $this->write('establishments', $body + ['warehouse_id' => $mine->id])
            ->assertCreated()->assertJsonPath('data.warehouse', 'Example Store');

        // A form offers this entity's stores and nobody else's, even to one who holds both companies.
        $offered = fn (User $reader): array => array_column($this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'establishments'))->assertOk()->json('meta.warehouses'), 'name');
        $this->assertSame(['Example Store'], $offered($both));
        $this->assertSame([], $offered($this->granted(['legal.view'], $this->entity)));

        // A reader given the entity and not the company learns that a warehouse is named, not which.
        $guest = $this->granted(['legal.view'], $this->entity);
        $seen = $this->actingAs($guest)->getJson($this->entityUrl($this->entity, 'establishments'))->assertOk();
        $this->assertTrue($seen->json('data.0.warehouse_withheld'));
        $this->assertNull($seen->json('data.0.warehouse_id'));
        $this->assertStringNotContainsString('Example Store', $seen->getContent());
        $log = $this->actingAs($guest)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk();
        $this->assertSame(LegalFactKey::MASK, $log->json('data.0.after.warehouse_id'));
    }

    #[Test]
    public function a_closed_place_leaves_todays_count_and_is_still_found_on_a_day_it_was_open(): void
    {
        $place = $this->write('establishments', ['kind' => 'branch', 'name' => 'Example Branch', 'country_code' => 'AE', 'opened_on' => '2024-03-01'])->json('data.id');
        $act = $this->recordedAct($this->entity, GovernanceActKind::ESTABLISHMENT_CHANGE, ['what_changed' => 'The branch closes.']);

        $this->write('establishments/'.$place, ['closed_on' => '2024-09-30'], 'PATCH')
            ->assertStatus(422)->assertJsonPath('problems', ['close_it_instead:closed_on']);
        $this->write('establishments/'.$place.'/close', ['closed_on' => '2024-02-01'])
            ->assertStatus(422)->assertJsonPath('problems', ['out_of_order:closed_on']);
        $this->write('establishments/'.$place.'/close', ['closed_on' => now()->addDays(3)->toDateString()])
            ->assertStatus(422)->assertJsonPath('problems', ['not_yet:closed_on']);
        $this->write('establishments/'.$place.'/close', ['closed_on' => '2024-09-30', 'caused_by_act_id' => $act->id])
            ->assertOk()->assertJsonPath('data.is_open', false);
        $this->write('establishments/'.$place.'/close', ['closed_on' => '2024-09-30'])
            ->assertStatus(422)->assertJsonPath('problems', ['already_closed:closed_on']);

        $count = fn (string $on): int => $this->actingAs($this->clerk)
            ->getJson($this->entityUrl($this->entity, 'establishments', 'as_of='.$on))->assertOk()->json('meta.open');

        $this->assertSame([0, 1, 1, 0], [$count('2024-02-29'), $count('2024-03-01'), $count('2024-09-30'), $count('2024-10-01')]);
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'establishments', 'history=1'))
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.closed', 1);

        // The decision is on the change, which is what makes the closing somebody's.
        $closing = LegalEntityChange::query()->withoutLegalEntityScope()->where('action', 'ended')->sole();
        $this->assertSame((int) $act->id, (int) $closing->caused_by_act_id);
    }

    #[Test]
    public function a_place_reads_as_it_was_described_on_the_day_asked_about(): void
    {
        $sharjah = $this->placeOnTheMap('AE-SH', 'AE', 'emirate', $this->country);
        $place = $this->write('establishments', ['kind' => 'office', 'name' => 'Old Office', 'jurisdiction_id' => $this->emirate->id, 'opened_on' => '2023-01-01'])->json('data.id');

        $this->write('establishments/'.$place, ['jurisdiction_id' => $sharjah->id, 'name' => 'New Office', 'effective_on' => '2024-06-01'], 'PATCH')->assertOk();
        // A name that was mistyped was mistyped on every day.
        $this->write('establishments/'.$place, ['name' => 'Main Office', 'effective_on' => '2024-08-01', 'correction' => true, 'reason' => 'Mistyped.'], 'PATCH')->assertOk();

        $this->actingIn($this->clerk);
        $on = static fn (string $day): LegalEntityEstablishment => PlaceRegister::openOn((int) LegalEntity::query()->sole()->id, $day)[0];

        $this->assertSame((int) $this->emirate->id, (int) $on('2024-05-31')->jurisdiction_id);
        $this->assertSame('Old Office', $on('2024-05-31')->name);
        $this->assertSame((int) $sharjah->id, (int) $on('2024-06-01')->jurisdiction_id);
        $this->assertSame('Main Office', $on('2024-06-01')->name);
        $this->assertSame('Main Office', LegalEntityEstablishment::query()->sole()->name, 'reading the past saved over the present');
    }

    // ------------------------------------------------------------------ registrations

    #[Test]
    public function two_vat_registrations_in_two_countries_and_one_that_ends_inside_a_period(): void
    {
        $kuwait = $this->placeOnTheMap('KW', 'KW');
        $here = $this->registered(['number' => '100200300', 'jurisdiction_id' => $this->country->id, 'effective_from' => '2023-01-01'])->json('data.id');
        $this->registered(['number' => 'KW-77', 'jurisdiction_id' => $kuwait->id, 'effective_from' => '2023-07-01']);

        $this->write('registrations/'.$here, ['status' => 'deregistered', 'effective_on' => '2024-05-15'], 'PATCH')
            ->assertStatus(422)->assertJsonPath('problems', ['missing:effective_to']);
        $this->changedTo($here, ['status' => 'deregistered', 'effective_to' => '2024-05-15', 'effective_on' => '2024-05-15']);

        $this->assertSame(['100200300'], $this->numbersOn('2023-06-30'));
        $this->assertSame(['100200300', 'KW-77'], $this->numbersOn('2024-05-15'));
        $this->assertSame(['KW-77'], $this->numbersOn('2024-05-16'));

        // On a day before it ended it was active, and reads so.
        $this->actingIn($this->clerk);
        $this->assertSame('active', RegistrationRegister::inForceOn((int) $this->entity->id, '2024-05-14')[0]->status);
    }

    #[Test]
    public function a_cycle_nobody_has_read_is_unknown_and_a_pending_application_covers_no_day(): void
    {
        $this->registered(['number' => '1', 'effective_from' => '2023-01-01'])
            ->assertJsonPath('data.filing_period_days', null)->assertJsonPath('data.filing_cycle', 'unknown');
        $this->registered(['kind' => 'customs', 'filing_period_days' => 61])->assertJsonPath('data.filing_cycle', 'known');

        foreach (['0', '-1', '1097', '30.5', 'yearly'] as $cycle) {
            $this->register(['kind' => 'excise', 'filing_period_days' => $cycle])
                ->assertStatus(422)->assertJsonPath('problems', ['out_of_range:filing_period_days']);
        }

        // Left unsaid, it is an application and nobody's registration yet.
        $this->write('registrations', ['kind' => 'corporate_tax', 'jurisdiction_id' => $this->country->id, 'effective_from' => '2023-01-01'])
            ->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertSame(['1', null], $this->numbersOn('2024-01-01'));
    }

    #[Test]
    public function one_number_belongs_to_one_company_unless_both_file_as_a_group(): void
    {
        $theirs = $this->entityOf($this->other, ['name' => 'Not Theirs To Open']);
        $this->actingAs($this->clerkOf($this->other))->postJson($this->entityUrl($theirs, 'registrations'), [
            'kind' => 'vat', 'status' => 'active', 'number' => 'TRN 100-200', 'jurisdiction_id' => $this->country->id, 'group_registration' => true,
        ])->assertAccepted();
        $this->agreeToTheRegistration();

        // Punctuation makes no new number, and the refusal does not say whose it is.
        $refused = $this->register(['number' => 'trn100200'])->assertStatus(422)->assertJsonPath('problems', ['held_by_another_entity:number']);
        $this->assertStringNotContainsString('Not Theirs To Open', $refused->getContent());

        // The same string from another country's authority is another number.
        $this->registered(['number' => 'TRN100200', 'jurisdiction_id' => $this->placeOnTheMap('KW', 'KW')->id]);
        $this->registered(['number' => 'TRN100200', 'group_registration' => true])->assertJsonPath('data.group_registration', true);
        $this->register(['number' => 'TRN100200', 'group_registration' => true])
            ->assertStatus(422)->assertJsonPath('problems', ['already_recorded:number']);
    }

    #[Test]
    public function an_authority_has_to_have_some_say_in_the_place(): void
    {
        $federal = $this->authorityIn($this->country);
        $zone = $this->placeOnTheMap('AE-DU-Z1', 'AE', 'free_zone', $this->emirate);
        $local = $this->authorityIn($zone, 'ZONE');
        $foreign = $this->authorityIn($kuwait = $this->placeOnTheMap('KW', 'KW'), 'KWT');

        $id = $this->registered(['number' => '1', 'jurisdiction_id' => $this->emirate->id, 'authority_id' => $federal->id])->json('data.id');
        $this->register(['number' => '2', 'kind' => 'commercial_licence', 'jurisdiction_id' => $this->country->id, 'authority_id' => $local->id])->assertCreated();
        $this->register(['number' => '3', 'jurisdiction_id' => $this->country->id, 'authority_id' => $foreign->id])
            ->assertStatus(422)->assertJsonPath('problems', ['not_an_authority_there:authority_id']);

        // Written under the wrong country: the authority it had does not come along unnoticed.
        $move = fn (array $given): TestResponse => $this->actingAs($this->clerk)->patchJson(
            $this->entityUrl($this->entity, 'registrations/'.$id),
            ['jurisdiction_id' => $kuwait->id, 'correction' => true, 'reason' => 'It is in Kuwait', 'effective_on' => '2024-01-01', ...$given],
        );
        $move([])->assertStatus(422)->assertJsonPath('problems', ['not_an_authority_there:authority_id']);
        $move(['authority_id' => null])->assertAccepted();
        $this->agreedAndRead($id)->assertJsonPath('data.jurisdiction_id', $kuwait->id)->assertJsonPath('data.authority_id', null);
        $move(['authority_id' => $foreign->id])->assertAccepted();
        $this->agreedAndRead($id)->assertJsonPath('data.authority_id', $foreign->id);
    }

    #[Test]
    public function a_place_named_beside_a_country_is_in_that_country(): void
    {
        $this->placeOnTheMap('KW', 'KW');
        $sells = fn (string $country, string $place): TestResponse => $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::MARKET, 'value' => ['country' => $country, 'jurisdiction_code' => $place], 'effective_from' => '2024-01-01',
        ]);

        $sells('KW', (string) $this->emirate->code)
            ->assertStatus(422)->assertJsonPath('problems', ['not_in_that_country:jurisdiction_code']);
        $this->assertDatabaseMissing('legal_entity_facts', ['legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::MARKET]);

        $sells('AE', (string) $this->emirate->code)->assertCreated();
        $sells('KW', 'KW')->assertCreated();
    }

    #[Test]
    public function the_erps_own_number_is_shown_beside_what_was_recorded_and_changes_nothing(): void
    {
        $position = FiscalPosition::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 5, 'company_id' => $this->company->id,
            'name' => 'Example position', 'foreign_vat' => 'AE 100200301',
        ]);
        $id = $this->registered(['number' => 'AE100200300', 'fiscal_position_id' => $position->id])
            ->assertJsonPath('data.mirror.number', 'AE 100200301')->assertJsonPath('data.mirror.agrees', false)->json('data.id');

        $this->assertSame('AE100200300', LegalEntityRegistration::query()->withoutLegalEntityScope()->findOrFail($id)->number);
        $this->assertSame('AE 100200301', $position->refresh()->foreign_vat);

        // Somebody given the entity and not the company is told there is a record they may not open.
        $this->actingAs($this->granted(['legal.view', 'tax.view_registrations'], $this->entity))
            ->getJson($this->entityUrl($this->entity, 'registrations/'.$id))->assertOk()
            ->assertJsonPath('data.mirror', ['withheld' => true, 'number' => null, 'agrees' => null, 'position' => null]);
    }

    /** One entity of two companies, and somebody who holds both while their lists show the other one. */
    #[Test]
    public function an_erp_record_is_named_to_whoever_holds_its_company_whichever_one_they_are_looking_at(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->other->id, 'odoo_connection_id' => $this->other->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->clerk->id, 'verified_at' => now(),
        ]);
        $store = $this->warehouseOf($this->company, 'Example Store');
        $position = FiscalPosition::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 5, 'company_id' => $this->company->id,
            'name' => 'Example position', 'foreign_vat' => 'AE 100200301',
        ]);
        $both = $this->clerkOf($this->company, $this->other);
        $lookingElsewhere = fn (string $path): string => '/api/v1/legal/entities/'.$this->entity->id.'/'.$path.'?companies='.$this->other->id;

        $this->actingAs($both)->postJson($lookingElsewhere('establishments'), [
            'kind' => 'warehouse', 'name' => 'Store', 'country_code' => 'AE', 'warehouse_id' => $store->id,
        ])->assertCreated()->assertJsonPath('data.warehouse', 'Example Store');
        $this->actingAs($both)->postJson($lookingElsewhere('registrations'), [
            'kind' => 'vat', 'status' => 'active', 'jurisdiction_id' => $this->country->id, 'number' => 'AE100200301', 'fiscal_position_id' => $position->id,
        ])->assertAccepted();
        $this->agreeToTheRegistration();
        $this->actingAs($both)->getJson($lookingElsewhere('registrations'))->assertOk()
            ->assertJsonPath('data.0.mirror.withheld', false)->assertJsonPath('data.0.mirror.number', 'AE 100200301');

        $seen = $this->actingAs($both)->getJson($lookingElsewhere('establishments'))->assertOk();
        $this->assertSame([false, 'Example Store'], [$seen->json('data.0.warehouse_withheld'), $seen->json('data.0.warehouse')]);
        $this->assertSame(['Example Store'], array_column($seen->json('meta.warehouses'), 'name'));

        // Somebody who holds the other company alone is told that a warehouse is named, and not which.
        $theirs = $this->actingAs($this->clerkOf($this->other))->getJson($lookingElsewhere('establishments'))->assertOk();
        $this->assertTrue($theirs->json('data.0.warehouse_withheld'));
        $this->assertSame([], $theirs->json('meta.warehouses'));
        $this->assertStringNotContainsString('Example Store', $theirs->getContent());
    }

    #[Test]
    public function a_registration_that_changed_keeps_its_id_and_what_it_said_before(): void
    {
        $paper = $this->paperOf($this->entity);
        $id = $this->registered(['number' => '1', 'effective_from' => '2023-01-01', 'evidence_document_id' => $paper->id])
            ->assertJsonPath('data.evidence.id', $paper->id)->json('data.id');

        $this->changedTo($id, ['status' => 'suspended', 'effective_on' => '2024-02-01', 'source_note' => 'Letter of suspension'])
            ->assertJsonPath('data.id', $id)
            // The certificate bore out an active registration and does not bear out a suspended one.
            ->assertJsonPath('data.evidence', null);
        $this->write('registrations/'.$id, ['kind' => 'customs'], 'PATCH')->assertStatus(422)->assertJsonPath('problems', ['another_registration:kind']);

        $history = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'registrations/'.$id))->assertOk()->json('data.history');
        $this->assertSame(['changed', 'recorded'], array_column($history, 'action'));
        $this->assertSame([['status' => 'active'], ['status' => 'suspended']], [$history[0]['before'], $history[0]['after']]);
        $this->assertSame($paper->id, $history[1]['evidence']['id']);

        // Another company's paper is no paper of this one's.
        $theirs = $this->paperOf($this->entityOf($this->other));
        $this->write('registrations/'.$id, ['status' => 'active', 'evidence_document_id' => $theirs->id], 'PATCH')
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:evidence_document_id']);
    }

    #[Test]
    public function a_reader_writes_nothing(): void
    {
        $reader = $this->readerOf($this->company);
        $id = $this->registered(['number' => '1'])->json('data.id');

        foreach ([['POST', 'establishments'], ['POST', 'registrations'], ['PATCH', 'registrations/'.$id], ['POST', 'registrations/'.$id.'/verify'], ['POST', 'facts'], ['PATCH', '']] as [$method, $path]) {
            $this->actingAs($reader)->json($method, $this->entityUrl($this->entity, $path), ['kind' => 'vat'])->assertForbidden();
        }
    }

    /** @param  array<string, mixed>  $more */
    private function register(array $more): TestResponse
    {
        return $this->write('registrations', $more + ['kind' => 'vat', 'status' => 'active', 'jurisdiction_id' => $this->country->id]);
    }

    /**
     * One of a tax that stands: asked for here, agreed to by somebody else, and read back.
     *
     * @param  array<string, mixed>  $more
     */
    private function registered(array $more): TestResponse
    {
        $this->register($more)->assertAccepted();
        $this->agreeToTheRegistration();

        return $this->readBack((int) LegalEntityRegistration::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->max('id'));
    }

    /** @param  array<string, mixed>  $body */
    private function changedTo(int $id, array $body): TestResponse
    {
        $this->write('registrations/'.$id, $body, 'PATCH')->assertAccepted();

        return $this->agreedAndRead($id);
    }

    private function agreedAndRead(int $id): TestResponse
    {
        $this->agreeToTheRegistration();

        return $this->readBack($id);
    }

    private function readBack(int $id): TestResponse
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'registrations/'.$id))->assertOk();
    }

    /** @param  array<string, mixed>  $body */
    private function write(string $path, array $body, string $method = 'POST'): TestResponse
    {
        return $this->actingAs($this->clerk)->json($method, $this->entityUrl($this->entity, $path), $body);
    }

    /** @return list<?string> */
    private function numbersOn(string $day): array
    {
        return array_column($this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'registrations', 'as_of='.$day))->assertOk()->json('data'), 'number');
    }

    private function warehouseOf(Company $company, string $name): Warehouse
    {
        return Warehouse::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => random_int(100, 99999), 'company_id' => $company->id,
            'name' => $name, 'code' => strtoupper(substr(md5($name), 0, 4)),
        ]);
    }
}
