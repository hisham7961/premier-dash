<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Tax\TaxConsistency;
use App\Models\CompanyTaxSetting;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreesToTaxChanges;
use Tests\Support\TradesAcrossBorders;
use Tests\TestCase;

/**
 * Where an entity is registered for which tax, and what Odoo posted that a registration does not explain.
 *
 * Every number here is invented.
 */
final class TaxRegistrationsTest extends TestCase
{
    use AgreesToTaxChanges;
    use RefreshDatabase;
    use TradesAcrossBorders;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startTrading();

        $this->accountant = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_VIEW_REGISTRATIONS,
        ], [(int) $this->company->id]);
    }

    #[Test]
    public function one_entity_registered_in_two_countries_keeps_two_numbers(): void
    {
        $this->registered($this->here, 'SYN-111');
        $this->registered($this->there, 'SYN-222', from: '2026-06-01');

        $rows = $this->read()['registrations'];

        self::assertSame(
            [['KW', 'vat', 'SYN-111', 'in_force'], ['AE', 'vat', 'SYN-222', 'in_force']],
            array_map(static fn (array $row): array => [$row['jurisdiction']['code'], $row['domain'], $row['number'], $row['stands']], $rows),
        );
        self::assertSame('ضريبة القيمة المضافة', $rows[0]['label_ar']);
    }

    #[Test]
    public function one_country_holds_a_registration_for_each_tax(): void
    {
        $this->registered($this->here, 'SYN-111');
        $this->registered($this->here, 'SYN-112', kind: 'corporate_tax');
        $this->registered($this->here, 'SYN-113', kind: 'commercial_licence');

        self::assertSame(['corporate_income', 'vat'], array_column($this->read()['registrations'], 'domain'), 'A licence is no tax.');
    }

    #[Test]
    public function two_registrations_for_one_tax_in_one_country_cannot_share_a_day(): void
    {
        $this->registered($this->here, 'SYN-111', from: '2024-01-01', to: '2025-12-31', status: 'active');
        $this->registered($this->here, 'SYN-112', from: '2026-01-01');

        $third = new LegalEntityRegistration([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->here->id, 'kind' => 'vat', 'number' => 'SYN-113',
            'status' => 'active', 'effective_from' => '2025-12-31',
        ]);
        $this->reachedBy($this->accountant);

        self::assertSame('SYN-111', TaxRegistrations::overlapping($third)?->number);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('legal_entity_registrations_one_per_tax_and_day');
        $third->save();
    }

    #[Test]
    public function whoever_records_the_second_one_is_told_before_the_database_has_to(): void
    {
        $adviser = $this->userWith(self::KEEPS_TAX_REGISTRATIONS, [(int) $this->company->id]);
        $write = fn (array $more) => $this->ask($adviser, 'POST', "entities/{$this->entity->id}/registrations", [
            'kind' => 'vat', 'status' => 'active', 'jurisdiction_id' => $this->here->id, 'source_note' => 'Synthetic certificate', ...$more,
        ]);
        $agreed = function (TestResponse $asked): int {
            $asked->assertAccepted();
            $this->agreeToTheRegistration();

            return (int) LegalEntityRegistration::query()->withoutLegalEntityScope()->max('id');
        };
        $first = $agreed($write(['number' => 'SYN-111', 'registered_on' => '2024-01-01', 'effective_to' => '2027-03-31']));

        $refused = $write(['number' => 'SYN-112', 'effective_from' => '2027-03-31'])->assertUnprocessable()->json();
        self::assertSame(['same_tax_on_the_same_days:effective_from'], $refused['problems']);
        self::assertMatchesRegularExpression('/^\p{Arabic}/u', $refused['details'][0]['ar']);

        // Before the first began, after it ended, or for another tax, there is room.
        $agreed($write(['number' => 'SYN-113', 'effective_from' => '2020-01-01', 'effective_to' => '2023-12-31', 'status' => 'deregistered']));
        $agreed($write(['number' => 'SYN-114', 'effective_from' => '2027-04-01']));
        $agreed($write(['number' => 'SYN-115', 'kind' => 'corporate_tax', 'effective_from' => '2024-01-01']));
        self::assertSame(['SYN-111', 'SYN-113', 'SYN-114', 'SYN-115'], LegalEntityRegistration::query()->withoutLegalEntityScope()->orderBy('id')->pluck('number')->all());

        $this->ask($adviser, 'PATCH', "entities/{$this->entity->id}/registrations/{$first}", ['effective_to' => '2027-04-01', 'source_note' => 'Synthetic letter'])
            ->assertUnprocessable()->assertJsonPath('problems', ['same_tax_on_the_same_days:effective_from']);
        $agreed($this->ask($adviser, 'PATCH', "entities/{$this->entity->id}/registrations/{$first}", ['effective_to' => '2027-03-30', 'source_note' => 'Synthetic letter']));
        self::assertSame('2027-03-30', LegalEntityRegistration::query()->withoutLegalEntityScope()->findOrFail($first)->effective_to?->toDateString());
    }

    #[Test]
    public function a_registration_stands_as_it_stood_on_the_day_and_not_as_it_stands_now(): void
    {
        $adviser = $this->userWith(self::KEEPS_TAX_REGISTRATIONS, [(int) $this->company->id]);
        $this->ask($adviser, 'POST', "entities/{$this->entity->id}/registrations", [
            'kind' => 'vat', 'status' => 'active', 'jurisdiction_id' => $this->here->id, 'number' => 'SYN-111',
            'effective_from' => '2024-01-01', 'source_note' => 'Synthetic certificate',
        ])->assertAccepted();
        self::assertSame([], $this->read()['registrations'], 'Asked for, and not there before somebody else agrees.');
        $this->agreeToTheRegistration();
        $id = $this->read()['registrations'][0]['id'];

        $this->ask($adviser, 'PATCH', "entities/{$this->entity->id}/registrations/{$id}", [
            'status' => 'deregistered', 'effective_to' => '2026-08-31', 'effective_on' => '2026-08-31', 'source_note' => 'Synthetic notice',
        ])->assertAccepted();
        $this->agreeToTheRegistration();

        $at = fn (string $day): array => array_intersect_key($this->read(on: $day)['registrations'][0], ['status' => 1, 'stands' => 1]);

        self::assertSame(['status' => 'active', 'stands' => 'in_force'], $at('2026-05-01'));
        self::assertSame(['status' => 'deregistered', 'stands' => 'in_force'], $at('2026-08-31'), 'The last day is inside it.');
        self::assertSame(['status' => 'deregistered', 'stands' => 'ended'], $at('2026-09-01'));
    }

    #[Test]
    public function the_fiscal_position_somebody_named_is_the_one_that_is_asked(): void
    {
        $this->fiscalPosition('AE', 'SYN-222');
        $named = $this->fiscalPosition('AE', 'SYN-333');
        $this->registered($this->there, 'SYN-222');

        self::assertSame(TaxRegistrations::BORNE_OUT, $this->read()['registrations'][0]['evidence']['state']);

        LegalEntityRegistration::query()->withoutLegalEntityScope()->update(['fiscal_position_id' => $named]);

        self::assertSame(TaxRegistrations::ANOTHER_IS_HELD, $this->read()['registrations'][0]['evidence']['state']);
    }

    #[Test]
    public function a_registration_that_was_taken_off_leaves_room_for_the_next(): void
    {
        $this->registered($this->here, 'SYN-111', status: 'deregistered');
        $this->registered($this->here, 'SYN-112');

        self::assertSame(['not_active', 'in_force'], array_column($this->read()['registrations'], 'stands'));
    }

    #[Test]
    public function where_a_registration_stands_is_asked_of_the_day(): void
    {
        $this->registered($this->here, 'SYN-111', from: '2026-03-01', to: '2026-08-31');

        foreach (['2026-02-28' => 'not_yet', '2026-03-01' => 'in_force', '2026-08-31' => 'in_force', '2026-09-01' => 'ended'] as $day => $stands) {
            self::assertSame($stands, $this->read(on: $day)['registrations'][0]['stands'], $day);
        }
    }

    #[Test]
    public function whether_a_company_was_registered_is_what_its_owner_recorded_and_never_worked_out_from_here(): void
    {
        $this->registered($this->here, 'SYN-111', from: '2020-01-01');

        self::assertSame(
            [CompanyTaxSetting::UNKNOWN, null], [$this->read()['companies'][0]['state'], $this->read()['companies'][0]['registered']],
            'A registration on the legal record is not the owner saying so of the company.',
        );

        CompanyTaxSetting::query()->create([
            'company_id' => $this->company->id, 'registration_state' => CompanyTaxSetting::REGISTERED, 'registered_from' => '2026-05-01',
        ]);

        self::assertFalse($this->read(on: '2026-04-30')['companies'][0]['registered']);
        self::assertTrue($this->read(on: '2026-05-01')['companies'][0]['registered']);
        self::assertSame(
            CompanyTaxSetting::forCompany((int) $this->company->id)->registeredOn('2026-05-01'),
            $this->read(on: '2026-05-01')['companies'][0]['registered'],
        );
    }

    #[Test]
    public function a_number_is_borne_out_by_the_company_at_home_and_by_a_fiscal_position_abroad(): void
    {
        $this->company->forceFill(['vat' => 'syn 111'])->saveQuietly();
        $this->fiscalPosition('AE', 'SYN.222');
        $this->registered($this->here, 'SYN-111');
        $this->registered($this->there, 'SYN-222');

        [$home, $abroad] = array_column($this->read()['registrations'], 'evidence');

        self::assertSame([TaxRegistrations::BORNE_OUT, 'company'], [$home['state'], $home['held_by'][0]['where']]);
        self::assertSame([TaxRegistrations::BORNE_OUT, 'fiscal_position'], [$abroad['state'], $abroad['held_by'][0]['where']]);
    }

    #[Test]
    public function a_number_odoo_does_not_hold_there_is_said_and_neither_is_changed(): void
    {
        $this->fiscalPosition('AE', 'SYN-999');
        $this->registered($this->there, 'SYN-222');
        $this->registered($this->here, 'SYN-111');

        [$home, $abroad] = array_column($this->read()['registrations'], 'evidence');

        self::assertSame(TaxRegistrations::NONE_IS_HELD, $home['state']);
        self::assertSame(TaxRegistrations::ANOTHER_IS_HELD, $abroad['state']);
        self::assertSame([], $abroad['held_by']);
        self::assertSame('SYN-999', DB::table('fiscal_positions')->value('foreign_vat'));

        // The other number is not quoted: it may be another registration's, and it is Odoo's to show.
        self::assertStringNotContainsString('SYN-999', json_encode($this->read(), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function tax_of_a_country_with_no_registration_there_is_found(): void
    {
        $this->registered($this->here, 'SYN-111');
        $this->taxCharged('AE', '12.500', '2026-11-10');
        $this->taxCharged('KW', '5', '2026-11-10');

        $finding = $this->finding(TaxConsistency::RECORDED_WHERE_NOT_REGISTERED);

        self::assertSame(['AE', 1, '12.500000'], [$finding['evidence']['country'], $finding['evidence']['lines'], $finding['evidence']['amount']]);
        self::assertSame('KWD', $finding['evidence']['currency']);
        self::assertStringContainsString('AE', $finding['detail_ar']);
        self::assertStringContainsString('1 tax line(s) of AE', $finding['detail']);
        self::assertSame([TaxConsistency::RECORDED_WHERE_NOT_REGISTERED], $this->codes(), 'The tax at home is under its registration and is no finding.');
    }

    #[Test]
    public function the_country_of_a_tax_is_read_from_its_group_where_the_tax_names_none(): void
    {
        $this->taxCharged('AE', '7', '2026-11-10', byGroup: true);

        self::assertSame('AE', $this->finding(TaxConsistency::RECORDED_WHERE_NOT_REGISTERED)['evidence']['country']);
    }

    #[Test]
    public function tax_charged_outside_the_dates_of_the_registration_there_is_found_whenever_it_was(): void
    {
        $this->registered($this->there, 'SYN-222', from: '2026-03-01', to: '2026-10-31');
        $this->taxCharged('AE', '1', '2024-06-01');
        $this->taxCharged('AE', '2', '2026-03-01');
        $this->taxCharged('AE', '4', '2026-10-31');
        $this->taxCharged('AE', '8', '2026-11-01');

        $finding = $this->finding(TaxConsistency::RECORDED_OUTSIDE_REGISTRATION_THERE);

        self::assertSame([2, '9.000000'], [$finding['evidence']['lines'], $finding['evidence']['amount']], 'The first and the last day of a registration are inside it.');
        self::assertStringContainsString('2026-03-01 - 2026-10-31', $finding['detail_ar']);
        self::assertSame([TaxConsistency::RECORDED_OUTSIDE_REGISTRATION_THERE], $this->codes());
    }

    #[Test]
    public function a_registration_with_nothing_charged_under_it_is_found_and_a_tax_that_names_no_country_silences_it(): void
    {
        $this->registered($this->there, 'SYN-222');

        self::assertSame('AE', $this->finding(TaxConsistency::NONE_RECORDED_WHERE_REGISTERED)['evidence']['country']);

        $this->taxCharged(null, '3', '2026-11-10');

        self::assertSame([], $this->codes(), 'The line may be that country\'s, so nothing is said of its absence.');
    }

    #[Test]
    public function a_pending_registration_covers_nothing_and_a_credit_note_is_taken_away(): void
    {
        $this->registered($this->there, 'SYN-222', status: 'pending');
        $this->taxCharged('AE', '10', '2026-11-10');
        $this->taxCharged('AE', '4', '2026-11-11', sign: -1);

        $finding = $this->finding(TaxConsistency::RECORDED_WHERE_NOT_REGISTERED);

        self::assertSame([2, '6.000000'], [$finding['evidence']['lines'], $finding['evidence']['amount']]);
    }

    #[Test]
    public function what_the_settings_already_say_of_home_is_not_said_twice(): void
    {
        CompanyTaxSetting::query()->create(['company_id' => $this->company->id, 'registration_state' => CompanyTaxSetting::NOT_REGISTERED]);
        $this->taxCharged('KW', '10', '2026-11-10');

        $codes = $this->onTheTaxScreen($this->accountant);

        self::assertContains(TaxConsistency::RECORDED_WHILE_NOT_REGISTERED, $codes);
        self::assertNotContains(TaxConsistency::RECORDED_WHERE_NOT_REGISTERED, $codes);
    }

    #[Test]
    public function the_tax_screen_carries_the_same_findings_for_a_reader_who_may_open_legal_records(): void
    {
        $this->taxCharged('AE', '10', '2026-11-10');
        $withoutLegal = $this->userWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_VIEW_REGISTRATIONS], [(int) $this->company->id]);

        self::assertContains(TaxConsistency::RECORDED_WHERE_NOT_REGISTERED, $this->onTheTaxScreen($this->accountant));
        self::assertNotContains(TaxConsistency::RECORDED_WHERE_NOT_REGISTERED, $this->onTheTaxScreen($withoutLegal));
    }

    #[Test]
    public function what_odoo_posted_is_withheld_from_a_reader_without_the_tax_grant(): void
    {
        $this->registered($this->here, 'SYN-111');
        $this->taxCharged('AE', '10', '2026-11-10');
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS], [(int) $this->company->id]);
        $body = $this->ask($reader, 'GET', $this->path())->assertOk();

        self::assertNull($body->json('data.findings'));
        self::assertFalse($body->json('meta.may_read_recorded'));
        self::assertCount(1, $body->json('data.registrations'));

        // And the registrations themselves have a key of their own: the legal centre alone opens neither.
        $this->ask($this->reader, 'GET', $this->path())->assertForbidden();
    }

    #[Test]
    public function a_country_that_was_chosen_leaves_out_what_was_found_in_another(): void
    {
        $this->registered($this->here, 'SYN-111');
        $this->taxCharged('AE', '12.500', '2026-11-10');
        $chosen = fn (Jurisdiction $place): array => $this->ask($this->accountant, 'GET', $this->path().'?jurisdiction_id='.$place->id)->assertOk()->json('data');
        $countries = static fn (array $read): array => array_column(array_column($read['findings'], 'evidence'), 'country');

        self::assertEqualsCanonicalizing(['AE', 'KW'], $countries($this->read()));
        self::assertSame(['KW'], $countries($chosen($this->here)));
        self::assertSame(['AE'], $countries($chosen($this->there)));
        self::assertSame([1, 0], [count($chosen($this->here)['companies']), count($chosen($this->there)['companies'])], 'A company is asked about in its own country.');
    }

    #[Test]
    public function another_companys_tax_is_no_finding_of_this_entity(): void
    {
        $this->taxCharged('AE', '10', '2026-11-10', company: (int) $this->otherCompany->id);

        self::assertSame([], $this->codes());
    }

    #[Test]
    public function the_two_lists_of_taxes_on_sales_are_one(): void
    {
        self::assertSame(TaxType::ON_SALES, TaxConsistency::ON_SALES);
        self::assertSame([], array_diff(TaxConsistency::ON_SALES, TaxDomain::REGISTRABLE));
    }

    /** @return array<string, mixed> */
    private function read(?string $on = null): array
    {
        return $this->ask($this->accountant, 'GET', $this->path($on))->assertOk()->json('data');
    }

    private function path(?string $on = null): string
    {
        return "entities/{$this->entity->id}/tax-registrations".($on === null ? '' : '?as_of='.$on);
    }

    /** @return list<string> */
    private function codes(): array
    {
        return array_column($this->read()['findings'], 'code');
    }

    /** @return list<string> */
    private function onTheTaxScreen(User $as): array
    {
        $this->app['auth']->forgetGuards();

        return array_column($this->actingAs($as, 'sanctum')->getJson('/api/v1/tax/consistency?range=last_365_days')->assertOk()->json('data'), 'code');
    }

    /** @return array<string, mixed> */
    private function finding(string $code): array
    {
        return collect($this->read()['findings'])->firstWhere('code', $code) ?? self::fail('No finding of '.$code.' among '.implode(', ', $this->codes()));
    }

    private function registered(Jurisdiction $where, string $number, ?string $from = '2020-01-01', ?string $to = null, string $kind = 'vat', string $status = 'active', ?LegalEntity $of = null): void
    {
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => ($of ?? $this->entity)->id, 'jurisdiction_id' => $where->id, 'kind' => $kind, 'number' => $number,
            'status' => $status, 'effective_from' => $from, 'effective_to' => $to,
        ]);
    }

    private function reachedBy(User $reader): void
    {
        app(LegalEntityContext::class)->resolveAll($reader);
    }

    private function fiscalPosition(string $country, string $number): int
    {
        return DB::table('fiscal_positions')->insertGetId([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->nextMoveId, 'company_id' => $this->company->id,
            'name' => 'Synthetic position', 'country_code' => $country, 'foreign_vat' => $number, 'active' => true,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A posted sale with one tax line on it, of a tax that belongs to a country or says nothing of one. */
    private function taxCharged(?string $country, string $amount, string $on, bool $byGroup = false, int $sign = 1, ?int $company = null): void
    {
        $of = $company === null ? $this->company : $this->otherCompany;
        $invoice = $this->document(null, $on, $sign < 0 ? 'out_refund' : 'out_invoice', ['amount_tax' => $amount], $of);
        $id = ++$this->nextMoveId;
        $stamps = ['synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $group = DB::table('tax_groups')->insertGetId([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'Synthetic group', 'country_code' => $byGroup ? $country : null, ...$stamps,
        ]);
        $tax = DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'Synthetic tax',
            'type_tax_use' => 'sale', 'amount_type' => 'percent', 'amount' => '5', 'active' => true, 'tax_group_id' => $group,
            'country_code' => $byGroup ? null : $country, ...$stamps,
        ]);

        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'invoice_id' => $invoice,
            'move_odoo_id' => DB::table('invoices')->where('id', $invoice)->value('odoo_id'), 'company_id' => $of->id,
            'tax_id' => $tax, 'tax_odoo_id' => $id, 'tax_group_id' => $group, 'base_amount_company' => '100', 'tax_amount_company' => $amount,
            'currency_code' => $of->currency_code, 'company_currency_code' => $of->currency_code, 'move_type' => $sign < 0 ? 'out_refund' : 'out_invoice',
            'move_state' => 'posted', 'invoice_date' => $on, 'sign' => $sign, ...$stamps,
        ]);
    }
}
