<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\Gap;
use App\Domain\Legal\Profile\RecordKind;
use App\Models\Company;
use App\Models\ExpansionStudy;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * One view of an entity: each part with its own state, nothing averaged, and nothing shown to a
 * reader that the register behind it would have kept from them.
 */
final class EntityTwinTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
    }

    #[Test]
    public function the_seven_kinds_of_record_stay_seven_and_each_is_reached_from_the_entity(): void
    {
        $this->assertSame(
            ['legal_entity', 'erp_company', 'branch', 'establishment', 'warehouse', 'tax_registration', 'planned_scenario'],
            RecordKind::all(),
        );

        $clerk = $this->clerkOf($this->company);
        $clerk->legalEntities()->syncWithoutDetaching([$this->entity->id => ['granted_by' => $clerk->id]]);
        $stock = $this->warehouse($this->company, 11, 'Main stock');
        $spare = $this->warehouse($this->company, 12, 'Spare stock');
        $branch = $this->place('branch', 'Example Branch');
        $depot = $this->place('warehouse', 'Example Depot', ['warehouse_id' => $stock->id]);
        $vat = $this->registration('vat', 'EX-1');
        $this->registration('trade_licence', 'EX-2');
        ExpansionStudy::query()->create([
            'legal_entity_id' => $this->entity->id, 'title' => 'Example study', 'title_ar' => 'دراسة مثال', 'profile' => [],
            'jurisdiction_ids' => [$this->placeOnTheMap('AE')->id, $this->placeOnTheMap('KW', 'KW')->id],
            'definition_version' => 1, 'reporting_currency' => 'AED', 'created_by' => $clerk->id, 'recorded_at' => now(),
        ]);

        $records = $this->twin($clerk)['records'];

        $this->assertSame(RecordKind::all(), array_keys($records));
        $ids = array_map(static fn (array $rows): array => array_column($rows, 'id'), $records);
        $this->assertSame([(int) $this->entity->id], $ids['legal_entity']);
        $this->assertSame([(int) $this->company->id], $ids['erp_company']);
        $this->assertSame([(int) $branch->id], $ids['branch']);
        // A place used as a warehouse is a place, and what the ERP calls a warehouse is not one.
        $this->assertSame([(int) $depot->id], $ids['establishment']);
        $this->assertSame([(int) $stock->id, (int) $spare->id], $ids['warehouse']);
        $this->assertSame([(int) $depot->id, null], array_column($records['warehouse'], 'stands_for'));
        $this->assertSame([(int) $vat->id], $ids['tax_registration']);
        $this->assertSame(['study'], array_column($records['planned_scenario'], 'of'));
    }

    #[Test]
    public function what_is_studied_for_a_planned_company_is_reached_from_it_and_moves_no_company_that_exists(): void
    {
        $clerk = $this->clerkOf($this->company);
        $planned = $this->let($clerk, $this->entityOf(null, [
            'name' => 'Example Planned', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'entity_form' => 'Free zone company',
        ]));
        $places = [$this->placeOnTheMap('AE')->id, $this->placeOnTheMap('KW', 'KW')->id];
        $existing = static fn (): array => [
            DB::table('legal_entities')->orderBy('id')->get()->toJson(), DB::table('companies')->orderBy('id')->get()->toJson(),
            DB::table('legal_entity_facts')->count(), DB::table('legal_entity_registrations')->count(),
        ];
        $before = $existing();

        $study = $this->actingAs($clerk)->postJson('/api/v1/legal/expansion-studies?entities=all', [
            'title' => 'Example study', 'title_ar' => 'دراسة مثال', 'legal_entity_id' => $planned->id, 'reporting_currency' => 'KWD', 'jurisdiction_ids' => $places,
            'profile' => ['activities' => ['trading'], 'owner_nationalities' => ['KW'], 'intended_ownership_percent' => '100'],
        ])->assertCreated()->json('data');
        $this->assertSame($before, $existing());

        $twin = $this->getJson($this->entityUrl($planned, 'twin'))->assertOk()->json('data');
        $this->assertSame(['planned', 'Free zone company'], [$twin['entity']['kind'], $twin['entity']['entity_form']]);
        $this->assertSame([['study', $study['id']]], array_map(static fn (array $row): array => [$row['of'], $row['id']], $twin['records']['planned_scenario']));

        // Nobody has looked anything up, and each place says so for each question.
        $rows = $this->getJson("/api/v1/legal/expansion-studies/{$study['id']}/comparison?entities=all")->assertOk()->json('data.dimensions');
        $this->assertCount(16, $rows);

        foreach ($rows as $row) {
            foreach ($places as $place) {
                $this->assertSame([null, 'unavailable'], [$row['cells'][$place]['outcome'], $row['cells'][$place]['figure']['state'] ?? 'unavailable'], $row['dimension']);
            }
        }
    }

    #[Test]
    public function a_part_with_nothing_in_it_reads_unknown_and_nothing_adds_up_to_a_score(): void
    {
        $twin = $this->twin($this->clerkOf($this->company));

        foreach ($twin['sections'] as $section) {
            if (! in_array($section['key'], ['identity', 'money'], true)) {
                $this->assertSame(Gap::UNKNOWN, $section['state'], $section['key']);
                $this->assertSame(0, $section['on_record'], $section['key']);
                $this->assertGreaterThan(0, $section['not_recorded'], $section['key']);
            }

            $this->assertSame($section['asked'], $section['on_record'] + $section['to_check'] + $section['not_recorded'] + $section['withheld'] + $section['falls_short'], $section['key']);
        }

        $this->assertSame(Gap::UNKNOWN, $twin['obligations']['state']);
        $this->assertSame(Gap::UNKNOWN, $twin['evidence']['state']);
        $this->assertArrayNotHasKey('score', $twin['record']);
        $this->assertStringNotContainsString('percent', json_encode(array_keys($twin['record'])));
    }

    #[Test]
    public function a_reader_without_the_names_gets_the_same_shape_with_every_protected_value_covered(): void
    {
        $holder = $this->entityOf(null, ['name' => 'Secret Holding']);
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Secret Person', 'percentage' => '61.25', 'holder_entity_id' => $holder->id], '2024-01-01', ['source_note' => 'Secret Person told us']);
        $this->factOn($this->entity, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, ['name' => 'Secret Owner', 'nationality' => 'AE']);
        $this->factOn($this->entity, LegalFactKey::BANK_ACCOUNT, ['bank_name' => 'Secret Bank', 'iban_last4' => '9876', 'currency' => 'AED']);
        $this->factOn($this->entity, LegalFactKey::ASSIGNED_ADVISOR, ['name' => 'Secret Adviser', 'email' => 'secret@example.test']);
        $this->factOn($this->entity, LegalFactKey::SHARE_CAPITAL, ['amount' => '775533', 'currency' => 'AED']);
        $this->factOn($this->entity, LegalFactKey::DIRECTOR, ['name' => 'Secret Director']);

        $open = $this->twin($this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $this->company));
        $covered = $this->twin($this->readerOf($this->company));

        $this->assertSame(self::shapeOf($open['sections']), self::shapeOf($covered['sections']));
        $all = (string) json_encode($covered, JSON_UNESCAPED_UNICODE);

        foreach (['Secret', '61.25', '38.75', '9876', '775533', 'secret@example.test'] as $kept) {
            $this->assertStringNotContainsString($kept, $all, $kept);
        }

        $this->assertStringContainsString('Secret Person', (string) json_encode($open));
    }

    #[Test]
    public function turnover_and_tax_each_cost_what_they_cost_elsewhere(): void
    {
        $this->factOn($this->entity, LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1], '2020-01-01');
        $this->entity->forceFill(['functional_currency' => 'KWD'])->save();
        $this->sale('2026-03-10', '100.000', '5.000');

        $none = $this->twin($this->readerOf($this->company), 'as_of=2026-06-30')['position'];
        $this->assertSame(['not_permitted'], collect($none['figures'])->pluck('metric.reason')->unique()->all());
        $this->assertSame('not_permitted', $none['tax']['collected']['reason']);
        $this->assertStringNotContainsString('100.000', (string) json_encode($none));

        $books = $this->twin($this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], $this->company), 'as_of=2026-06-30')['position'];
        $this->assertSame(['2026-01-01', '100.000'], [$books['figures'][0]['from'], $books['figures'][0]['metric']['value']]);
        $this->assertSame('not_permitted', $books['tax']['collected']['reason']);

        // The tax permission narrows the finance one. By itself it opens nothing.
        $alone = $this->twin($this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], $this->company), 'as_of=2026-06-30')['position'];
        $this->assertSame('not_permitted', $alone['tax']['collected']['reason']);

        $tax = $this->twin($this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], $this->company), 'as_of=2026-06-30')['position'];
        $this->assertSame(['5.000', '0.000', '5.000'], [$tax['tax']['collected']['value'], $tax['tax']['paid']['value'], $tax['tax']['net']['value']]);
    }

    #[Test]
    public function without_a_recorded_year_the_year_to_date_is_unavailable_and_says_why(): void
    {
        $user = $this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], $this->company);
        $position = $this->twin($user)['position'];

        $this->assertSame('unavailable', $position['tax']['collected']['state']);
        $this->assertSame('financial_year_not_recorded', $position['tax']['collected']['reason']);
        $this->assertNull($position['tax']['from']);
        $this->assertSame('financial_year_not_recorded', $position['figures'][0]['metric']['reason']);
    }

    #[Test]
    public function an_entity_may_be_resident_in_two_places_in_one_period_and_both_are_shown(): void
    {
        $this->factOn($this->entity, LegalFactKey::TAX_RESIDENCY, ['country' => 'AE', 'basis' => 'Incorporated there'], '2024-01-01');
        $this->factOn($this->entity, LegalFactKey::TAX_RESIDENCY, ['country' => 'KW', 'basis' => 'Managed from there'], '2024-06-01', ['effective_to' => '2025-12-31']);
        $reader = $this->readerOf($this->company);

        $resident = fn (string $on): array => collect($this->section($this->twin($reader, 'as_of='.$on), 'tax')['facts'])
            ->where('fact_key', 'tax_residency')->pluck('value.country')->sort()->values()->all();

        $this->assertSame(['AE'], $resident('2024-05-31'));
        $this->assertSame(['AE', 'KW'], $resident('2025-12-31'));
        $this->assertSame(['AE'], $resident('2026-01-01'));
        $this->assertSame(['Incorporated there', 'Managed from there'], collect($this->section($this->twin($reader, 'as_of=2025-01-01'), 'tax')['facts'])->pluck('value.basis')->sort()->values()->all());
    }

    #[Test]
    public function an_expired_licence_says_expired_and_none_on_record_is_unknown(): void
    {
        $reader = $this->readerOf($this->company);
        $none = $this->section($this->twin($reader), 'licences');
        $this->assertSame([Gap::UNKNOWN, []], [$none['state'], $none['facts']]);

        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Trade licence', 'number' => 'EX-9', 'expires_on' => '2025-05-31'], '2024-06-01');
        $licences = $this->section($this->twin($reader), 'licences');

        $this->assertSame(Gap::CONFIRMED, $licences['state']);
        $this->assertSame(['on' => '2025-05-31', 'state' => 'expired'], $licences['facts'][0]['expiry']);
    }

    #[Test]
    public function a_beneficial_owner_nobody_has_named_is_unknown_and_never_none(): void
    {
        $ownership = $this->section($this->twin($this->clerkOf($this->company)), 'ownership');
        $finding = collect($ownership['findings'])->firstWhere('about', 'ultimate_beneficial_owner');

        $this->assertSame([Gap::UNKNOWN, 'Nobody has recorded this.', 'لم يدوّن أحد هذا.'], [$finding['state'], $finding['text'], $finding['text_ar']]);
    }

    #[Test]
    public function a_past_day_shows_who_the_company_was_and_where_it_stood(): void
    {
        $clerk = $this->clerkOf($this->company);
        $branch = $this->place('branch', 'Old Branch', ['opened_on' => '2023-01-01']);
        $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'establishments/'.$branch->id.'/close'), ['closed_on' => '2024-06-30'])->assertOk();
        $act = $this->recordedAct($this->entity, 'name_change', ['new_name' => 'Example Trading Renamed', 'previous_name' => 'Example Trading']);
        $this->proofOf($act);
        $this->actingAs($clerk)->patchJson($this->entityUrl($this->entity), [
            'name' => 'Example Trading Renamed', 'effective_on' => '2025-01-01', 'caused_by_act_id' => $act->id,
        ])->assertOk();

        $then = $this->twin($clerk, 'as_of=2024-03-01');
        $now = $this->twin($clerk);

        $this->assertSame('Example Trading', $then['entity']['name']);
        $this->assertSame('Example Trading Renamed', $now['entity']['name']);
        $this->assertCount(1, $then['records']['branch']);
        $this->assertSame([], $now['records']['branch']);
        $this->assertSame('Example Trading Renamed', $this->entity->refresh()->name, 'reading the past wrote over the present');
    }

    #[Test]
    public function duties_nobody_worked_out_are_unknown_and_the_place_without_rules_is_named(): void
    {
        $place = $this->placeOnTheMap('AE');
        $this->entity->forceFill(['jurisdiction_id' => $place->id])->save();
        $reader = $this->readerOf($this->company);

        $duties = $this->twin($reader)['obligations'];
        $this->assertSame([Gap::UNKNOWN, 0, ['AE']], [$duties['state'], $duties['on_record'], array_column($duties['places_without_rules'], 'code')]);

        LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'obligation_key' => 'example:duty', 'topic' => 'example',
            'recurrence' => 'one_off', 'period_key' => 'once', 'origin' => 'manual', 'manual_provenance' => 'Typed by hand', 'applicability' => 'yes',
            'compliance_status' => 'non_compliant', 'lifecycle_state' => 'draft', 'determined_at' => now(),
        ]);

        $duties = $this->twin($reader)['obligations'];
        $this->assertSame([Gap::CONFIRMED, 1, 1], [$duties['state'], $duties['on_record'], $duties['counts']['non_compliant']]);

        // Several places, one of them inside another country: each is asked about with what is above it.
        foreach ([$this->placeOnTheMap('AE-DU', 'AE', 'emirate', $place), $this->placeOnTheMap('KW', 'KW')] as $at) {
            LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $at->id, 'kind' => 'branch', 'name' => 'Example branch', 'opened_on' => '2024-01-01',
            ]);
        }
        $this->assertSame(['AE', 'AE-DU', 'KW'], array_column($this->twin($reader)['obligations']['places_without_rules'], 'code'));
    }

    #[Test]
    public function another_entitys_records_and_another_companys_stock_are_in_no_part_of_it(): void
    {
        $theirs = $this->entityOf($this->other, ['name' => 'Example Neighbour']);
        $this->factOn($theirs, LegalFactKey::MARKET, ['country' => 'US'], '2024-01-01', ['source_note' => 'Neighbour note']);
        $this->warehouse($this->other, 21, 'Neighbour stock');
        // Somebody who may open both, looking at one.
        $clerk = $this->clerkOf($this->company, $this->other);

        $all = (string) json_encode($this->twin($clerk));

        $this->assertStringNotContainsString('Neighbour', $all);
        $this->assertStringContainsString('Neighbour stock', (string) json_encode($this->actingAs($clerk)->getJson($this->entityUrl($theirs, 'twin'))->assertOk()->json('data')));
    }

    /** @return array<string, mixed> */
    private function twin(User $reader, string $query = ''): array
    {
        return $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'twin', $query))->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function section(array $twin, string $key): array
    {
        return collect($twin['sections'])->firstWhere('key', $key);
    }

    /** The keys all the way down, with every value left out. */
    private static function shapeOf(mixed $value): mixed
    {
        if (! is_array($value)) {
            return null;
        }

        $shape = [];

        foreach ($value as $key => $inner) {
            // The words for the ids a value names go with the value, and so does a finding's reason.
            if (in_array($key, ['names', 'findings', 'expiry'], true)) {
                continue;
            }

            $shape[$key] = self::shapeOf($inner);
        }

        return $shape;
    }

    private function place(string $kind, string $name, array $more = []): LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->withoutLegalEntityScope()->create($more + [
            'legal_entity_id' => $this->entity->id, 'kind' => $kind, 'name' => $name, 'country_code' => 'AE',
        ]);
    }

    private function registration(string $kind, string $number): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => $kind, 'number' => $number, 'status' => 'active',
        ]);
    }

    private function warehouse(Company $company, int $odooId, string $name): Warehouse
    {
        return Warehouse::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => $odooId, 'company_id' => $company->id,
            'name' => $name, 'code' => 'W'.$odooId,
        ]);
    }

    /** One posted sale with its line and the tax row Odoo kept for it. */
    private function sale(string $on, string $net, string $tax): void
    {
        $common = [
            'odoo_connection_id' => $this->company->odoo_connection_id, 'company_id' => $this->company->id,
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'move_type' => 'out_invoice', 'invoice_date' => $on,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
        $invoice = DB::table('invoices')->insertGetId($common + [
            'odoo_id' => 501, 'name' => 'INV/501', 'state' => 'posted', 'payment_state' => 'not_paid', 'date' => $on,
            'amount_untaxed' => $net, 'amount_tax' => $tax, 'amount_total' => $net, 'amount_residual' => '0',
        ]);
        DB::table('invoice_taxes')->insert($common + [
            'odoo_id' => 601, 'invoice_id' => $invoice, 'move_odoo_id' => 501, 'move_state' => 'posted', 'sign' => 1,
            'tax_amount' => $tax, 'tax_amount_company' => $tax, 'base_amount_company' => $net,
        ]);
        DB::table('invoice_items')->insert(array_diff_key($common, ['company_currency_code' => null]) + [
            'odoo_id' => 701, 'invoice_id' => $invoice, 'move_odoo_id' => 501, 'move_state' => 'posted', 'sign' => 1, 'name' => 'Example line',
            'quantity' => '1', 'price_unit' => $net, 'price_subtotal' => $net, 'price_total' => $net,
        ]);
    }
}
