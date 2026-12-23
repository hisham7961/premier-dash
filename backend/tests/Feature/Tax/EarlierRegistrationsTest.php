<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreesToTaxChanges;
use Tests\TestCase;

/**
 * A company said not to be registered any more had a registration, and may still owe under it.
 */
final class EarlierRegistrationsTest extends TestCase
{
    use AgreesToTaxChanges;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->owner = $this->userWithEverything([(int) $this->company->id]);
    }

    #[Test]
    public function what_was_said_before_is_kept_with_who_said_it(): void
    {
        $this->say(['registration_state' => CompanyTaxSetting::REGISTERED, 'registered_from' => '2020-01-01', 'registration_number' => 'SYN-100']);
        // Something else is changed, and the registration stays one registration.
        $this->say(['registration_state' => CompanyTaxSetting::REGISTERED, 'registered_from' => '2020-01-01', 'registration_number' => 'SYN-100', 'reports_visible' => false]);
        self::assertSame([], $this->told()['earlier_registrations']);
        self::assertSame('active_registration', $this->told()['registration_kind']['key']);

        $this->say(['registration_state' => CompanyTaxSetting::NOT_REGISTERED]);
        $told = $this->told();

        self::assertNull($told['registration_kind']);
        self::assertSame([['inactive_registration', '2020-01-01', 'SYN-100', $this->owner->name]], array_map(
            static fn (array $one): array => [$one['kind']['key'], $one['from'], $one['number'], $one['stated_by']], $told['earlier_registrations'],
        ));

        $kept = static fn () => DB::table('company_tax_setting_versions');

        foreach ([
            'changed' => static fn () => $kept()->update(['registration_number' => 'SYN-200']),
            'turned round' => static fn () => $kept()->update(['registration_state' => 'not_registered']),
            'deleted' => static fn () => $kept()->delete(),
        ] as $what => $change) {
            try {
                DB::transaction($change);
                self::fail('What was said before was '.$what.'.');
            } catch (QueryException) {
                self::assertSame('SYN-100', $kept()->orderBy('id')->value('registration_number'));
            }
        }
    }

    /** The shelf of tax reports is hidden where the owner said so, and never while a tax is on record. */
    #[Test]
    public function tax_reports_are_offered_as_long_as_tax_is_on_record(): void
    {
        $shelf = fn (): ?array => collect($this->actingAs($this->owner)->getJson('/api/v1/reports?companies='.$this->company->id)->assertOk()->json('data'))->firstWhere('id', 'tax');
        self::assertNotNull($shelf());

        $this->say(['registration_state' => CompanyTaxSetting::NOT_REGISTERED, 'reports_visible' => false]);
        self::assertNull($shelf());

        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 88_001, 'move_odoo_id' => 88_000, 'company_id' => $this->company->id,
            'invoice_id' => DB::table('invoices')->insertGetId([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 88_000, 'company_id' => $this->company->id, 'name' => 'INV/88000',
                'move_type' => 'out_invoice', 'state' => 'posted', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'invoice_date' => '2026-01-05', 'date' => '2026-01-05', 'created_at' => now(), 'updated_at' => now(),
            ]),
            'tax_amount_company' => '12.5', 'tax_amount' => '12.5', 'base_amount_company' => '250', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'move_type' => 'out_invoice', 'move_state' => 'posted', 'invoice_date' => '2026-01-05', 'sign' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertNotSame('', (string) $shelf()['note']);
        self::assertNotSame('', (string) $shelf()['note_ar']);
        self::assertTrue($this->told()['on_record']['in_the_books']);
    }

    #[Test]
    public function whoever_does_not_hold_the_company_reads_none_of_it(): void
    {
        $this->say(['registration_state' => CompanyTaxSetting::REGISTERED, 'registered_from' => '2020-01-01', 'registration_number' => 'SYN-100']);
        $this->say(['registration_state' => CompanyTaxSetting::NOT_REGISTERED]);
        $stranger = $this->userWithEverything([(int) $this->other->id]);

        $answer = $this->actingAs($stranger)->getJson('/api/v1/tax/settings?companies=all')->assertOk();

        self::assertSame([(int) $this->other->id], array_column($answer->json('data'), 'company_id'));
        self::assertStringNotContainsString('SYN-100', (string) $answer->getContent());
    }

    /** @param  array<string, mixed>  $what */
    private function say(array $what): void
    {
        $this->changedAndAgreed($this->owner, '/api/v1/tax/settings/'.$this->company->id, [
            'reports_visible' => true, 'registered_from' => null, 'registration_number' => null, ...$what,
        ]);
    }

    /** @return array<string, mixed> */
    private function told(): array
    {
        return collect($this->actingAs($this->owner)->getJson('/api/v1/tax/settings?companies='.$this->company->id)->assertOk()->json('data'))
            ->firstWhere('company_id', $this->company->id);
    }
}
