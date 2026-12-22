<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\TaxLedger;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\LegalTaxProvision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RunsATaxLedger;
use Tests\TestCase;

/**
 * The tax provision — V4 §10, R10.18.
 *
 * A provision is the one figure in this module that nothing derives: the mirror does not hold it,
 * no approved rule computes it, no authority has agreed it. So the tests here are about the three
 * claims that makes necessary — that it is published as an estimate carrying its own basis, that an
 * approved figure is immutable, and that it touches nothing Odoo owns.
 *
 * What a provision shares with a credit and a period result is held for all three by
 * {@see TaxLedgerLifecycleTest}. What is only here is the total, which only provisions have.
 */
final class TaxProvisionTest extends TestCase
{
    use RefreshDatabase;
    use RunsATaxLedger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedATaxLedger();
    }

    #[Test]
    public function a_proposal_carries_nothing_until_somebody_approves_it(): void
    {
        $id = $this->propose(self::PROVISIONS);
        $served = $this->served(self::PROVISIONS);

        self::assertSame(LegalTaxProvision::PROPOSED, $served['entries'][$id]['status']);
        self::assertFalse($served['entries'][$id]['is_carried']);

        /*
         * The total is of what the accounts carry, and a figure nobody has approved is carried by
         * nobody. Publishing it in the total would put an unapproved estimate into a number a
         * reader takes for the business's position.
         */
        self::assertSame(0, $served['counts']['carried']);
        self::assertSame(1, $served['counts']['awaiting_decision']);
        self::assertSame('0.000', $served['carried_total']['value']);

        // And a nought here says what it is a nought of.
        self::assertSame(Metric::ESTIMATED, $served['carried_total']['state']);
        self::assertStringContainsString('not what is owed', $served['carried_total']['basis']);
    }

    #[Test]
    public function an_approved_provision_is_carried_and_published_as_an_estimate_with_its_basis(): void
    {
        $id = $this->carried(self::PROVISIONS);
        $row = $this->served(self::PROVISIONS)['entries'][$id];

        self::assertSame(LegalTaxProvision::APPROVED, $row['status']);
        self::assertTrue($row['is_carried']);

        // Never `OK`. Nothing here was read from a record or agreed by an authority, and a
        // provision rendered as a measurement is exactly the misreading §7 names.
        self::assertSame(Metric::ESTIMATED, $row['amount']['state']);
        self::assertSame('40000.000', $row['amount']['value']);
        self::assertStringContainsString('assessment', (string) $row['amount']['basis']);
        self::assertNotSame('', trim((string) $row['amount']['basis_ar']));

        self::assertSame('KWD', $row['currency']);
        self::assertSame('2025-01-01', $row['period']['from']);
        self::assertSame('2025-12-31', $row['period']['to']);
        self::assertSame(TaxType::VAT, $row['tax_type']);
    }

    #[Test]
    public function an_approved_provision_is_never_edited_but_superseded_and_both_stay_readable(): void
    {
        $old = $this->carried(self::PROVISIONS, '40000');
        $new = $this->carry(self::PROVISIONS, $this->revise(self::PROVISIONS, $old, '55000'));

        $rows = $this->served(self::PROVISIONS)['entries'];

        /*
         * The old row keeps its figure and its approval. A past set of accounts cited 40,000, and
         * editing the row would make that citation unverifiable; deleting it would make it a
         * figure nobody can find. So it is pointed at its replacement and left alone.
         */
        self::assertSame('40000.000', $rows[$old]['amount']['value']);
        self::assertSame(LegalTaxProvision::APPROVED, $rows[$old]['status']);
        self::assertFalse($rows[$old]['is_carried'], 'A superseded provision is history, not the figure carried.');
        self::assertSame($new, $rows[$old]['superseded_by_id']);

        self::assertSame(LegalTaxProvision::APPROVED, $rows[$new]['status']);
        self::assertSame('55000.000', $rows[$new]['amount']['value']);
    }

    /**
     * The two mistakes this table makes available, on one pair of rows.
     *
     * Adding both figures publishes 95,000 for a period that was only ever provided for once. And
     * dropping the old one when the new one is merely proposed publishes nothing at all, for a
     * liability the business approved and never took back.
     */
    #[Test]
    public function the_total_moves_from_one_figure_to_the_next_and_is_never_both_or_neither(): void
    {
        $old = $this->carried(self::PROVISIONS, '40000');
        self::assertSame('40000.000', $this->served(self::PROVISIONS)['carried_total']['value']);

        $new = $this->revise(self::PROVISIONS, $old, '55000');
        self::assertSame('40000.000', $this->served(self::PROVISIONS)['carried_total']['value']);

        $this->carry(self::PROVISIONS, $new);
        self::assertSame('55000.000', $this->served(self::PROVISIONS)['carried_total']['value']);
    }

    #[Test]
    public function provisions_for_different_periods_are_added(): void
    {
        $this->carried(self::PROVISIONS, '40000.125');
        $this->carried(self::PROVISIONS, '1000.250', ['period_from' => '2024-01-01', 'period_to' => '2024-12-31']);

        $total = $this->served(self::PROVISIONS)['carried_total'];

        self::assertSame('41000.375', $total['value']);
        self::assertSame('KWD', $total['currency']);
        self::assertSame(Metric::ESTIMATED, $total['state']);
    }

    /**
     * Two currencies have no total until somebody chooses a rate and a date. Adding the digits
     * would be a figure in no currency at all.
     */
    #[Test]
    public function provisions_in_two_currencies_have_no_total(): void
    {
        $this->carried(self::PROVISIONS, '40000');
        $this->carried(self::PROVISIONS, '1000', [
            'period_from' => '2024-01-01',
            'period_to' => '2024-12-31',
            'currency_code' => 'AED',
        ]);

        $served = $this->served(self::PROVISIONS);

        self::assertSame(2, $served['counts']['carried']);
        self::assertSame(Metric::UNAVAILABLE, $served['carried_total']['state']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $served['carried_total']['reason']);
        self::assertNull($served['carried_total']['value']);
    }

    /**
     * The entity declares no currency and its two companies keep books in different ones. Nought
     * dinars and nought of nobody-knows-what are different statements, so this one is not made.
     */
    #[Test]
    public function books_in_two_currencies_with_none_declared_have_no_total(): void
    {
        /** @var Company $dirhams */
        $dirhams = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $this->link($this->entity, $dirhams);

        DB::table('legal_entities')->where('id', $this->entity->id)->update(['functional_currency' => null]);

        $served = $this->served(self::PROVISIONS);

        self::assertNull($served['currency']);
        self::assertSame(Metric::UNAVAILABLE, $served['carried_total']['state']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $served['carried_total']['reason']);
    }

    #[Test]
    public function an_approval_granted_for_one_figure_cannot_be_spent_on_another(): void
    {
        $id = $this->propose(self::PROVISIONS);
        $approval = $this->grant($this->askForApproval(self::PROVISIONS, $id));

        /*
         * The figure moves after the approval is granted. Nothing in this platform offers that as
         * an action — there is no edit endpoint — so it is done here directly, because the absence
         * of a route is not a guarantee and this test is about what happens when the row changes.
         *
         * What catches it is the approval gate: `consume()` recomputes the digest of the payload
         * from the provision as it stands, and the payload carries its signature. The narrower
         * race, where the row moves after the gate has answered, is a different guard and has its
         * own test in `TaxLedgerLifecycleTest`.
         */
        LegalTaxProvision::query()->withoutGlobalScopes()->whereKey($id)->update(['amount' => '999999.000000']);

        $this->spend(self::PROVISIONS, $id, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', ['digest_mismatch']);

        self::assertSame(
            LegalTaxProvision::PROPOSED,
            $this->stored(self::PROVISIONS, $id)->status,
            'A figure that moved under its approval is not approved at the new amount.',
        );
    }

    /**
     * Two approved provisions for one entity, one jurisdiction, one tax and one period are an
     * unanswerable question about which figure the accounts carry.
     *
     * Refused by name before the approval is spent. That the database refuses it as well, where
     * nothing can go round it, is held in `TaxLedgerLifecycleTest`.
     */
    #[Test]
    public function a_second_provision_for_one_period_is_refused_and_its_approval_kept(): void
    {
        $second = $this->propose(self::PROVISIONS, '50000');
        $approval = $this->grant($this->askForApproval(self::PROVISIONS, $second));

        $this->carried(self::PROVISIONS, '40000');

        $this->spend(self::PROVISIONS, $second, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::PERIOD_ALREADY_CARRIED]);

        self::assertFalse($this->wasSpent($approval));
        self::assertSame('40000.000', $this->served(self::PROVISIONS)['carried_total']['value']);
    }

    #[Test]
    public function a_settled_provision_cannot_be_settled_again(): void
    {
        $id = $this->propose(self::PROVISIONS);
        $this->close(self::PROVISIONS, $id, 'withdraw')->assertOk();

        foreach (['withdraw', 'reject'] as $how) {
            $this->close(self::PROVISIONS, $id, $how)->assertStatus(422);
        }
    }

    #[Test]
    public function a_provision_touches_nothing_odoo_owns(): void
    {
        $this->carried(self::PROVISIONS);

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
            // Arabic is this platform's default locale. A basis that exists only in English is
            // withheld from the reader most likely to need it, so neither half is optional.
            $this->actingAs($this->staff('proposer'))
                ->postJson($this->registerUrl(self::PROVISIONS), $this->draft(self::PROVISIONS, with: [$missing => '']))
                ->assertStatus(422)
                ->assertJsonValidationErrors($missing);
        }
    }

    #[Test]
    public function a_negative_provision_is_refused_rather_than_published_as_a_refund(): void
    {
        $this->actingAs($this->staff('proposer'))
            ->postJson($this->registerUrl(self::PROVISIONS), $this->draft(self::PROVISIONS, '-1000'))
            ->assertStatus(422);
    }

    #[Test]
    public function a_reader_without_the_exposure_grant_sees_no_provisions_at_all(): void
    {
        $this->carried(self::PROVISIONS);

        // The same grant `TaxPosition` charges for `tax_estimated`: a provision is an unsettled
        // liability this business has put a number against, which is that disclosure exactly.
        $this->actingAs($this->staff('reader without the exposure grant'))
            ->getJson($this->registerUrl(self::PROVISIONS))
            ->assertForbidden();
    }

    /**
     * Two grants, which a business may give to two people or to one. This holds the first half;
     * that one person holding both may do both is held in `TaxLedgerLifecycleTest`, because the
     * operation's own catalogue entry says no second person is needed.
     */
    #[Test]
    public function the_grant_to_propose_is_not_the_grant_to_approve(): void
    {
        $id = $this->propose(self::PROVISIONS);
        $approval = $this->grant($this->askForApproval(self::PROVISIONS, $id));

        $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl(self::PROVISIONS, $id, 'approve'), ['approval_id' => $approval])
            ->assertForbidden();
    }
}
