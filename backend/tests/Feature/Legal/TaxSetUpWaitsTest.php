<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Tax\TaxCategory;
use App\Domain\Tax\TaxClassification;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * A change to how a company is set up for tax is nothing until somebody else agrees to it.
 *
 * Six things are changed this way, each asked for where it is kept: the settings of a company, the
 * line of the return a tax goes on, a registration, its number, the entity's tax number, and whether
 * the register of tax is used at all. Each is held to the same four promises.
 */
final class TaxSetUpWaitsTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private Company $company;

    private LegalEntity $entity;

    private int $country;

    private int $tax;

    private int $registration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->furnish();
    }

    private function furnish(): void
    {
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company, ['tax_identification_number' => 'TAX-OLD']);
        $this->country = (int) Jurisdiction::query()->create(['code' => 'XA', 'level' => 'country', 'country_code' => 'XA', 'name' => 'Example country', 'name_ar' => 'بلد تجريبي'])->id;
        $this->tax = (int) DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 401, 'company_id' => $this->company->id, 'name' => 'Example tax', 'type_tax_use' => 'sale',
            'amount_type' => 'percent', 'amount' => '5.0000', 'classification' => TaxClassification::RATED, 'active' => true, 'sequence' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->registration = (int) DB::table('legal_entity_registrations')->insertGetId([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->country, 'kind' => 'vat', 'number' => 'VAT-OLD', 'status' => 'active', 'provenance' => 'asserted',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, array{0: string}> */
    public static function whatWaits(): array
    {
        return [
            'the settings of a company' => ['settings'],
            'the line of the return a tax goes on' => ['line'],
            'a new registration' => ['registration'],
            'the number of a registration' => ['number'],
            'the tax number of an entity' => ['tax_number'],
            'the register of tax' => ['register'],
        ];
    }

    #[Test]
    #[DataProvider('whatWaits')]
    public function it_takes_effect_when_somebody_else_who_may_approve_it_agrees(string $what): void
    {
        [,,, $read, $was, $willBe, $operation] = $this->change($what);
        $asker = $this->everythingBut();

        $this->asked($what, $asker)->assertAccepted();
        self::assertSame($was, $read(), 'it was changed when it was asked for');
        $waiting = $this->waiting($operation);

        // The one who asked holds the permission too, and it is not theirs to answer.
        $this->decided($waiting, $asker)->assertUnprocessable()->assertJsonPath('problems.0', 'needs_a_second_person');
        // Every other permission there is does not replace this one, and whoever lacks it is told which it is.
        $without = $this->everythingBut(P::TAX_APPROVE_SETTINGS);
        $this->decided($waiting, $without)->assertForbidden();
        self::assertStringContainsString('Approve changes to tax settings', (string) $this->callAs($without, 'GET', $this->doorOf($waiting))->json('data.why_not_yours.en'));
        self::assertSame($was, $read());
        self::assertTrue($waiting->fresh()->isPending());

        $second = $this->everythingBut();
        $this->decided($waiting, $second)->assertOk();
        self::assertSame($willBe, $read());
        self::assertNotNull($waiting->fresh()->consumed_at);

        // The trail names both: who asked for it, and who agreed.
        self::assertTrue(AuditLog::query()->where('user_id', $second->id)->get()->contains(
            static fn (AuditLog $one): bool => ($one->context['asked_by'] ?? null) === (int) $asker->id,
        ));
    }

    #[Test]
    #[DataProvider('whatWaits')]
    public function a_no_leaves_it_as_it_was(string $what): void
    {
        [,,, $read, $was,, $operation] = $this->change($what);
        $this->asked($what, $this->everythingBut())->assertAccepted();
        $waiting = $this->waiting($operation);

        $this->decided($waiting, $this->everythingBut(), yes: false)->assertOk();

        self::assertSame([$was, Approval::REJECTED], [$read(), $waiting->fresh()->status]);
        // It can be asked for again.
        $this->asked($what, $this->everythingBut())->assertAccepted();
    }

    /** What is agreed to is what was read. A second change of the same thing waits for the first to be answered. */
    #[Test]
    #[DataProvider('whatWaits')]
    public function a_yes_is_to_what_was_asked_and_to_nothing_that_moved_since(string $what): void
    {
        [,,, $read,,, $operation, $move] = $this->change($what);
        $asker = $this->everythingBut();
        $this->asked($what, $asker)->assertAccepted();
        $this->asked($what, $asker)->assertUnprocessable()->assertJsonPath('problems', [WaitingChange::ALREADY_WAITING]);

        $waiting = $this->waiting($operation);
        $this->decided($waiting, $this->everythingBut(), digest: str_repeat('a', 64))->assertUnprocessable()->assertJsonPath('problems.0', 'digest_mismatch');

        $move();
        $moved = $read();
        // A registration that did not exist has not moved. By now it is there, and that is what is said.
        $this->decided($waiting, $this->everythingBut())->assertUnprocessable()
            ->assertJsonPath('problems', [$what === 'registration' ? 'already_recorded:number' : WaitingChange::MOVED_SINCE]);
        self::assertSame($moved, $read());
    }

    /** A business of one person needs somebody else for this, and nothing is written meanwhile. */
    #[Test]
    #[DataProvider('whatWaits')]
    public function an_owner_who_asks_does_not_agree_to_it_either(string $what): void
    {
        [,,, $read, $was,, $operation] = $this->change($what);
        $owner = $this->userWith([], isOwner: true);

        $this->asked($what, $owner)->assertAccepted();
        $this->decided($this->waiting($operation), $owner)->assertUnprocessable()->assertJsonPath('problems.0', 'needs_a_second_person');
        self::assertSame($was, $read());

        // They take it back, and agree to it once somebody else asks for it.
        $this->withdrawn($this->waiting($operation), $owner)->assertOk();
        $this->asked($what, $this->everythingBut(P::TAX_APPROVE_SETTINGS))->assertAccepted();
        $this->decided($this->waiting($operation), $owner)->assertOk();
        self::assertNotSame($was, $read());
    }

    // ------------------------------------------------------------------ helpers

    /**
     * How one of them is asked for, what it reads as before and after, and how it could move meanwhile.
     *
     * @return array{0: string, 1: string, 2: array<string, mixed>, 3: Closure(): mixed, 4: mixed, 5: mixed, 6: string, 7: Closure(): mixed}
     */
    private function change(string $what): array
    {
        $entity = 'legal/entities/'.$this->entity->id;
        $settings = fn (): string => (string) CompanyTaxSetting::forCompany((int) $this->company->id)->registration_state;
        $line = fn (): ?string => DB::table('tax_category_assignments')->where('tax_id', $this->tax)->value('category');
        $numbers = fn (): array => DB::table('legal_entity_registrations')->where('legal_entity_id', $this->entity->id)->orderBy('id')->pluck('number')->all();
        $taxNumber = fn (): ?string => DB::table('legal_entities')->where('id', $this->entity->id)->value('tax_identification_number');
        $register = fn (): ?bool => CapabilitySwitches::decidedAt(CapabilityRegister::TAX_LEDGER, (int) $this->entity->id, null);
        $registration = static fn (int $id): Closure => static fn () => DB::table('legal_entity_registrations')->where('id', $id)->update(['number' => 'VAT-MEANWHILE']);

        return match ($what) {
            'settings' => ['PUT', 'tax/settings/'.$this->company->id, [
                'tax_enabled' => true, 'scheme' => 'other', 'reports_visible' => true, 'registration_state' => 'not_registered', 'filing_period' => 'quarter',
            ], $settings, 'unknown', 'not_registered', ApprovalOperation::TAX_SETTINGS_CHANGE,
                fn () => CompanyTaxSetting::query()->withoutGlobalScopes()->updateOrCreate(['company_id' => $this->company->id], ['registration_state' => 'registered'])],
            'line' => ['PUT', 'tax/taxes/'.$this->tax.'/category', ['category' => TaxCategory::REDUCED], $line, null, TaxCategory::REDUCED, ApprovalOperation::TAX_SETTINGS_CHANGE,
                fn () => DB::table('tax_category_assignments')->insert([
                    'company_id' => $this->company->id, 'tax_id' => $this->tax, 'category' => TaxCategory::STANDARD, 'created_at' => now(), 'updated_at' => now(),
                ])],
            'registration' => ['POST', $entity.'/registrations', ['kind' => 'gst', 'jurisdiction_id' => $this->country, 'number' => 'GST-NEW', 'status' => 'active'],
                $numbers, ['VAT-OLD'], ['VAT-OLD', 'GST-NEW'], ApprovalOperation::TAX_REGISTRATION_CHANGE,
                fn () => DB::table('legal_entity_registrations')->insert([
                    'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->country, 'kind' => 'gst', 'number' => 'GST-NEW', 'status' => 'active', 'provenance' => 'asserted',
                    'created_at' => now(), 'updated_at' => now(),
                ])],
            'number' => ['PATCH', $entity.'/registrations/'.$this->registration, ['kind' => 'vat', 'jurisdiction_id' => $this->country, 'number' => 'VAT-NEW', 'status' => 'active', 'reason' => 'The authority renumbered it'],
                $numbers, ['VAT-OLD'], ['VAT-NEW'], ApprovalOperation::TAX_REGISTRATION_CHANGE, $registration($this->registration)],
            'tax_number' => ['PATCH', $entity, ['tax_identification_number' => 'TAX-NEW', 'correction' => true, 'reason' => 'It was read from the wrong line'], $taxNumber, 'TAX-OLD', 'TAX-NEW', ApprovalOperation::TAX_REGISTRATION_CHANGE,
                fn () => DB::table('legal_entities')->where('id', $this->entity->id)->update(['tax_identification_number' => 'TAX-MEANWHILE'])],
            'register' => ['PUT', 'legal/modules/'.CapabilityRegister::TAX_LEDGER, ['on' => false, 'legal_entity_id' => $this->entity->id, 'reason' => 'An outside firm keeps it'],
                $register, null, false, ApprovalOperation::TAX_REGISTER_SWITCH,
                fn () => app(CapabilitySwitches::class)->decide(CapabilityRegister::TAX_LEDGER, true, $this->userWith([], isOwner: true), (int) $this->entity->id, null, null)],
        };
    }

    private function asked(string $what, User $by): TestResponse
    {
        [$method, $address, $body] = $this->change($what);

        return $this->callAs($by, $method, '/api/v1/'.$address, $body);
    }

    private function decided(Approval $waiting, User $by, bool $yes = true, ?string $digest = null): TestResponse
    {
        return $this->callAs($by, 'POST', $this->doorOf($waiting).($yes ? '/approval' : '/refusal'), [
            'seen_digest' => $digest ?? $waiting->payload_digest, 'note' => 'Read beside the letter of the authority',
        ]);
    }

    private function withdrawn(Approval $waiting, User $by): TestResponse
    {
        return $this->callAs($by, 'POST', $this->doorOf($waiting).'/withdrawal', ['note' => 'Asked for by mistake']);
    }

    /** The settings are answered for on the side of finance, which not everybody of the legal centre opens. */
    private function doorOf(Approval $waiting): string
    {
        return '/api/v1/'.($waiting->operation === ApprovalOperation::TAX_SETTINGS_CHANGE ? 'tax/changes/' : 'legal/approvals/').$waiting->id;
    }

    private function waiting(string $operation): Approval
    {
        return Approval::query()->withoutGlobalScopes()->forOperation($operation)->where('status', Approval::PENDING)->sole();
    }

    private function everythingBut(string ...$permissions): User
    {
        return $this->userWith(array_values(array_diff(P::all(), $permissions)), [(int) $this->company->id]);
    }
}
