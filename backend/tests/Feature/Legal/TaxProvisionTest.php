<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalTaxProvision;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The tax provision — V4 §10, R10.18.
 *
 * A provision is the one figure in this module that nothing derives: the mirror does not hold it,
 * no approved rule computes it, no authority has agreed it. So the tests here are about the three
 * claims that makes necessary — that it is published as an estimate carrying its own basis, that an
 * approved figure is immutable, and that it touches nothing Odoo owns.
 */
final class TaxProvisionTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Jurisdiction $jurisdiction;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->company = $company;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Provision Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id,
            'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
    }

    #[Test]
    public function a_proposal_carries_nothing_until_somebody_approves_it(): void
    {
        $this->actingAs($this->proposer())->postJson($this->url(), $this->draft())->assertCreated();

        $body = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json();

        self::assertSame(LegalTaxProvision::PROPOSED, $body['data']['provisions'][0]['status']);
        self::assertFalse($body['data']['provisions'][0]['is_carried']);

        /*
         * The total is of what the accounts carry, and a figure nobody has approved is carried by
         * nobody. Publishing it in the total would put an unapproved estimate into a number a
         * reader takes for the business's position.
         */
        self::assertSame(0, $body['data']['counts']['carried']);
        self::assertSame(1, $body['data']['counts']['awaiting_decision']);
        self::assertSame('0.000000', $body['data']['carried_total']['value']);
    }

    #[Test]
    public function an_approved_provision_is_carried_and_published_as_an_estimate_with_its_basis(): void
    {
        $provision = $this->approved();

        $row = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data.provisions.0');

        self::assertSame(LegalTaxProvision::APPROVED, $row['status']);
        self::assertTrue($row['is_carried']);

        // Never `OK`. Nothing here was read from a record or agreed by an authority, and a
        // provision rendered as a measurement is exactly the misreading §7 names.
        self::assertSame(Metric::ESTIMATED, $row['amount']['state']);
        self::assertSame('40000.000000', $row['amount']['value']);
        self::assertStringContainsString('assessment', (string) $row['amount']['basis']);
        self::assertNotSame('', trim((string) $row['amount']['basis_ar']));

        self::assertSame('KWD', $row['currency']);
        self::assertSame('2026-01-01', $row['period']['from']);
        self::assertSame('2026-12-31', $row['period']['to']);
        self::assertSame(TaxType::VAT, $row['tax_type']);
        self::assertSame((int) $provision->id, $row['id']);
    }

    #[Test]
    public function an_approved_provision_is_never_edited_but_superseded_and_both_stay_readable(): void
    {
        $provision = $this->approved();

        $this->actingAs($this->proposer())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/supersede', $this->draft(amount: '55000'))
            ->assertCreated();

        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data.provisions');

        $old = collect($rows)->firstWhere('id', (int) $provision->id);
        $new = collect($rows)->firstWhere('id', '!=', (int) $provision->id);

        /*
         * The old row keeps its figure and its approval. A past set of accounts cited 40,000, and
         * editing the row would make that citation unverifiable; deleting it would make it a
         * figure nobody can find. So it is pointed at its replacement and left alone.
         */
        self::assertSame('40000.000000', $old['amount']['value']);
        self::assertSame(LegalTaxProvision::APPROVED, $old['status']);
        self::assertFalse($old['is_carried'], 'A superseded provision is history, not the figure carried.');
        self::assertSame($new['id'], $old['superseded_by_id']);

        // The replacement is a proposal, because a revised estimate is as much a claim as the first.
        self::assertSame(LegalTaxProvision::PROPOSED, $new['status']);
        self::assertSame('55000.000000', $new['amount']['value']);
    }

    #[Test]
    public function a_superseded_provision_is_not_added_to_its_own_replacement(): void
    {
        $provision = $this->approved();

        $this->actingAs($this->proposer())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/supersede', $this->draft(amount: '55000'))
            ->assertCreated();

        $body = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json();

        // The easiest mistake this table makes available: 40,000 + 55,000 = 95,000 for one period.
        // Only one row is carried, and the replacement is not approved yet, so nothing is.
        self::assertSame(0, $body['data']['counts']['carried']);
        self::assertSame(1, $body['data']['counts']['superseded']);
        self::assertSame('0.000000', $body['data']['carried_total']['value']);
    }

    #[Test]
    public function an_approval_granted_for_one_figure_cannot_be_spent_on_another(): void
    {
        $provision = $this->proposed();
        $approvalId = $this->approvalFor($provision);
        $this->decide($approvalId);

        /*
         * The figure moves after the approval is granted. Nothing in this platform offers that as
         * an action — there is no edit endpoint — so it is done here directly, because the absence
         * of a route is not a guarantee and this test is about what happens when the row changes.
         *
         * What catches it is the approval gate: `consume()` recomputes the payload digest from the
         * provision as it stands, and the payload carries the amount, so a changed figure no longer
         * matches the approval that was granted. Verified by negative check 243 — taking the amount
         * out of the payload makes this test fail, which is the proof that the payload is the
         * guard. The conditional UPDATE in `approve()` also pins the digest, but negative check 242
         * showed that removing it changes nothing here: it guards the narrower race where the row
         * moves between the consume and the write, which this test does not reach.
         */
        LegalTaxProvision::query()->whereKey($provision->id)->update(['amount' => '999999.000000']);

        $body = $this->actingAs($this->decider())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/approve', ['approval_id' => $approvalId])
            ->assertStatus(422)
            ->json();

        self::assertNotEmpty($body['problems']);
        self::assertSame(
            LegalTaxProvision::PROPOSED,
            (string) LegalTaxProvision::query()->withoutLegalEntityScope()->find($provision->id)?->status,
            'A figure that moved under its approval is not approved at the new amount.',
        );
    }

    #[Test]
    public function a_second_approved_provision_for_one_period_is_refused_where_it_cannot_be_bypassed(): void
    {
        $this->approved();

        $second = $this->proposed();
        $approvalId = $this->approvalFor($second);
        $this->decide($approvalId);

        // The partial unique index, not a service check. Two approved provisions for one entity,
        // one jurisdiction, one tax type and one period are an unanswerable question about which
        // figure the accounts carry, and the place to refuse it is the place nothing bypasses.
        $this->expectException(QueryException::class);

        $this->withoutExceptionHandling()
            ->actingAs($this->decider())
            ->postJson('/api/v1/legal/tax-provisions/'.$second->id.'/approve', ['approval_id' => $approvalId]);
    }

    #[Test]
    public function a_settled_provision_cannot_be_settled_again(): void
    {
        $provision = $this->proposed();

        $this->actingAs($this->proposer())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/withdraw', ['note' => 'Replaced by a revised estimate.'])
            ->assertOk();

        foreach (['withdraw', 'reject'] as $verb) {
            $actor = $verb === 'reject' ? $this->decider() : $this->proposer();

            $this->actingAs($actor)
                ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/'.$verb, ['note' => 'Trying this a second time.'])
                ->assertStatus(422);
        }
    }

    #[Test]
    public function a_provision_touches_nothing_odoo_owns(): void
    {
        $this->approved();

        /*
         * Two claims, and the second is the stronger one.
         *
         * Nothing was written to the mirror during a whole propose-and-approve cycle; and the
         * table is structurally incapable of holding a mirror row, because it carries neither an
         * `odoo_id` nor an `odoo_connection_id`. A row with no Odoo identity cannot be pushed back
         * to Odoo by any writer, careful or careless.
         */
        foreach (['invoices', 'invoice_items', 'invoice_taxes', 'sales_orders', 'sales_order_items'] as $mirrored) {
            self::assertSame(0, DB::table($mirrored)->count(), $mirrored.' was written to.');
        }

        foreach (['odoo_id', 'odoo_connection_id'] as $column) {
            self::assertFalse(
                Schema::hasColumn('legal_tax_provisions', $column),
                'A provision must not be able to carry an Odoo identity.',
            );
        }
    }

    #[Test]
    public function a_basis_in_one_language_only_is_refused(): void
    {
        foreach (['basis', 'basis_ar'] as $missing) {
            $draft = $this->draft();
            $draft[$missing] = '';

            // Arabic is this platform's default locale. A basis that exists only in English is
            // withheld from the reader most likely to need it, so neither half is optional.
            $this->actingAs($this->proposer())->postJson($this->url(), $draft)->assertStatus(422);
        }
    }

    #[Test]
    public function a_negative_provision_is_refused_rather_than_published_as_a_refund(): void
    {
        $this->actingAs($this->proposer())
            ->postJson($this->url(), $this->draft(amount: '-1000'))
            ->assertStatus(422);
    }

    #[Test]
    public function a_reader_without_the_exposure_grant_sees_no_provisions_at_all(): void
    {
        $this->approved();

        // The same grant `TaxPosition` charges for `tax_estimated`: a provision is an unsettled
        // liability this business has put a number against, which is that disclosure exactly.
        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]))
            ->getJson($this->url())
            ->assertForbidden();
    }

    #[Test]
    public function a_proposer_cannot_approve_their_own_figure(): void
    {
        $provision = $this->proposed();
        $approvalId = $this->approvalFor($provision);
        $this->decide($approvalId);

        // Granted, and still unusable by the person who asked for it: the route costs
        // `legal.approve_actions` and a proposer holds `legal.manage_obligations`.
        $this->actingAs($this->proposer())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/approve', ['approval_id' => $approvalId])
            ->assertForbidden();
    }

    // ------------------------------------------------------------------ fixture

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/tax-provisions';
    }

    /** @return array<string, string|int> */
    private function draft(string $amount = '40000'): array
    {
        return [
            'jurisdiction_id' => (int) $this->jurisdiction->id,
            'tax_type' => TaxType::VAT,
            'period_from' => '2026-01-01',
            'period_to' => '2026-12-31',
            'amount' => $amount,
            'currency_code' => 'KWD',
            'basis' => 'The adviser\'s assessment of the disputed input credit for the year.',
            'basis_ar' => 'تقدير المستشار للخصم المتنازع عليه عن السنة.',
        ];
    }

    private function proposed(string $amount = '40000'): LegalTaxProvision
    {
        $id = $this->actingAs($this->proposer())
            ->postJson($this->url(), $this->draft($amount))
            ->assertCreated()
            ->json('created_id');

        /** @var LegalTaxProvision $row */
        $row = LegalTaxProvision::query()->withoutLegalEntityScope()->findOrFail($id);

        return $row;
    }

    private function approvalFor(LegalTaxProvision $provision): int
    {
        return (int) $this->actingAs($this->proposer())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/approval')
            ->assertCreated()
            ->json('data.approval_id');
    }

    private function approved(string $amount = '40000'): LegalTaxProvision
    {
        $provision = $this->proposed($amount);
        $approvalId = $this->approvalFor($provision);
        $this->decide($approvalId);

        $this->actingAs($this->decider())
            ->postJson('/api/v1/legal/tax-provisions/'.$provision->id.'/approve', ['approval_id' => $approvalId])
            ->assertOk();

        return $provision;
    }

    /**
     * Grant the approval, which is a separate act from spending it.
     *
     * `ApprovalGate` is the only writer of `approvals`, so the decision goes through the gate and
     * not through a fixture that writes the row directly — a test that forged an approved row
     * would be testing a state this platform cannot reach. The qualification is required because
     * this operation's catalogue entry sets `qualified_reviewer`: a provision is an accounting
     * judgement about an unsettled liability, and §33 keeps the qualification on those.
     */
    private function decide(int $approvalId, string $qualification = 'chartered accountant'): void
    {
        $decider = $this->decider();
        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($approvalId);

        $this->actingAs($decider);
        app(LegalEntityContext::class)->resolve($decider->fresh());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            $approvalId,
            $decider,
            (string) $approval->payload_digest,
            qualification: $qualification,
        );

        self::assertSame([], $problems, 'the decision was refused: '.implode(', ', $problems));
        self::assertNotNull($decided);
    }

    private function proposer(): User
    {
        return $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_MANAGE_OBLIGATIONS],
            [(int) $this->company->id],
        );
    }

    private function decider(): User
    {
        return $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_APPROVE_ACTIONS],
            [(int) $this->company->id],
        );
    }

    private function reader(): User
    {
        return $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE],
            [(int) $this->company->id],
        );
    }
}
