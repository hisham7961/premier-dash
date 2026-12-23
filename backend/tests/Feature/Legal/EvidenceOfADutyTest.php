<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiAttachment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\LegalDocumentLink;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * What proves a duty is named by the thing itself, and only where it is this company's and the
 * reader's to open: a paper on its file, a payment or a bill in its books.
 */
final class EvidenceOfADutyTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    private int $duty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();

        $duty = new LegalObligation;
        $duty->forceFill([
            'legal_entity_id' => $this->cedar->id, 'jurisdiction_id' => $this->cedarFollowsALaw(),
            'obligation_key' => 'synthetic:return', 'topic' => 'licensing', 'recurrence' => 'one_off', 'period_key' => 'once', 'trigger_key' => 'test',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'A synthetic duty', 'applicability' => 'yes', 'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING, 'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
            'recorded_by' => $this->clerk()->id,
        ])->save();
        $this->duty = (int) $duty->id;
    }

    #[Test]
    public function a_paper_on_file_is_chosen_as_evidence_checked_against_its_hash_and_linked_to_the_duty(): void
    {
        $paper = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'The licence', 'title_ar' => 'الرخصة']);
        $path = (string) AiAttachment::query()->sole()->path;
        $sealed = (string) Storage::disk('local')->get($path);

        Storage::disk('local')->put($path, 'something else');
        $this->record(['kind' => 'document', 'legal_document_id' => $paper['id']])->assertStatus(422)->assertJsonPath('refusals.0.code', 'integrity:seal_broken');
        self::assertSame(0, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());

        Storage::disk('local')->put($path, $sealed);
        $this->record(['kind' => 'document', 'legal_document_id' => $paper['id']])->assertCreated();

        $piece = $this->pieces()[0];
        self::assertSame(['id' => $paper['id'], 'title' => 'The licence', 'withheld' => false], array_intersect_key($piece['document'], array_flip(['id', 'title', 'withheld'])));
        self::assertTrue($piece['reference_is_a_number'], 'nobody typed a reference, so the paper is named by its number');
        self::assertSame($paper['sha256'], $piece['sha256']);
        self::assertNull($piece['valid_until'], 'an end that was only read in the file is no end until a person confirms it');
        self::assertSame(1, LegalDocumentLink::query()->withoutLegalEntityScope()->where('legal_obligation_id', $this->duty)->count());
        self::assertSame(LegalObligation::UNDER_REVIEW, LegalObligation::query()->withoutLegalEntityScope()->findOrFail($this->duty)->compliance_status, 'nobody accepted it yet');
    }

    #[Test]
    public function a_paper_of_another_company_is_no_evidence_here(): void
    {
        $theirs = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS], $this->harbour, $this->harbourBooks);
        $paper = $this->actingAs($theirs)->postJson($this->documentsUrl($this->harbour), ['file' => $this->paper($this->licencePaper(), 'licence.pdf')])->assertCreated()->json('data');

        $this->record(['kind' => 'document', 'legal_document_id' => $paper['id']])->assertStatus(422)->assertJsonPath('problems', ['document_not_found']);
        self::assertSame(0, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_payment_is_named_only_from_the_books_of_the_dutys_own_companies_and_by_whoever_may_open_it(): void
    {
        $paid = $this->payment($this->cedarBooks);
        $elsewhere = $this->payment($this->harbourBooks, 9002);
        $books = $this->bookkeeper();
        $books->companies()->syncWithoutDetaching([$this->harbourBooks->id]);

        $offered = $this->actingAs($books->fresh())->getJson($this->at('transactions?q=example'))->assertOk();
        self::assertSame([$paid->id], $offered->json('data.*.id'), 'a payment of a company this entity does not run is not offered');
        self::assertNull($offered->json('meta.left_out'));

        $this->record(['transaction' => ['what' => 'payment', 'id' => $elsewhere->id]], $books)->assertStatus(422)->assertJsonPath('problems', ['transaction_not_found']);
        $this->record(['kind' => 'attestation', 'transaction' => ['what' => 'payment', 'id' => $paid->id]], $books)->assertStatus(422)->assertJsonPath('problems', ['only_a_transaction_names_an_entry']);
        $this->record(['transaction' => ['what' => 'payment', 'id' => $paid->id]], $books)->assertCreated();

        // Without the permission for what was paid out it is neither offered nor taken from a guess.
        $clerk = $this->clerk();
        $this->actingAs($clerk)->getJson($this->at('transactions'))->assertOk()->assertJsonPath('data', [])
            ->assertJsonPath('meta.left_out.en', 'It needs the permission “View finance”.');
        $this->record(['transaction' => ['what' => 'payment', 'id' => $paid->id]], $clerk)->assertStatus(422)->assertJsonPath('problems', ['transaction_not_found']);
    }

    #[Test]
    public function whoever_may_not_see_what_was_paid_is_told_that_an_entry_is_named_and_nothing_of_it(): void
    {
        $paid = $this->payment($this->cedarBooks);
        $books = $this->bookkeeper();
        $this->record(['transaction' => ['what' => 'payment', 'id' => $paid->id]], $books)->assertCreated();

        $seen = $this->pieces($books)[0]['transaction'];
        self::assertSame([$paid->id, 'Example Tax Office', '1250.500', false, 'stands'], [$seen['id'], $seen['party'], $seen['amount']['amount'], $seen['withheld'], $seen['standing']]);

        $told = $this->pieces($this->clerk())[0]['transaction'];
        self::assertSame(['what' => 'payment', 'withheld' => true], array_filter($told, static fn (mixed $value): bool => $value !== null));
    }

    #[Test]
    public function an_entry_the_books_cancelled_or_no_longer_have_is_said_to_be_so(): void
    {
        $bill = Invoice::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $this->cedarBooks->odoo_connection_id, 'odoo_id' => 9001, 'company_id' => $this->cedarBooks->id, 'name' => 'BILL/EXAMPLE/1',
            'move_type' => 'in_invoice', 'state' => 'posted', 'payment_state' => 'paid', 'partner_name' => 'Example Tax Office', 'invoice_date' => '2027-01-10', 'date' => '2027-01-10',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'rate_to_company' => '1', 'amount_untaxed' => '10', 'amount_tax' => '0', 'amount_total' => '10',
            'amount_residual' => '0', 'amount_untaxed_signed' => '-10', 'amount_total_signed' => '-10', 'amount_residual_signed' => '0', 'synced_at' => now(),
        ]);
        $books = $this->bookkeeper();
        $this->record(['transaction' => ['what' => 'invoice', 'id' => $bill->id]], $books)->assertCreated();

        $bill->forceFill(['state' => 'cancel'])->save();
        self::assertSame('set_aside', $this->pieces($books)[0]['transaction']['standing']);

        $bill->forceFill(['removed_at' => now()])->save();
        self::assertSame('gone', $this->pieces($books)[0]['transaction']['standing']);
    }

    #[Test]
    public function what_was_accepted_cannot_be_pointed_at_another_entry_afterwards(): void
    {
        $books = $this->bookkeeper();
        $this->record(['transaction' => ['what' => 'payment', 'id' => $this->payment($this->cedarBooks)->id]], $books)->assertCreated();
        $piece = LegalObligationEvidence::query()->withoutLegalEntityScope()->sole();
        $this->actingAs($this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]))->postJson($this->at('evidence/'.$piece->id.'/accept'))->assertOk();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/has been decided/');
        DB::table('legal_obligation_evidence')->where('id', $piece->id)->update(['payment_id' => $this->payment($this->cedarBooks, 9002)->id]);
    }

    /** Somebody who records evidence and may open everything in the books. */
    private function bookkeeper(): User
    {
        return $this->person([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES,
        ]);
    }

    private function payment(Company $of, int $odooId = 9001): Payment
    {
        return Payment::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $odooId, 'company_id' => $of->id, 'name' => 'PAY/EXAMPLE/'.$odooId,
            'payment_type' => 'outbound', 'partner_type' => 'supplier', 'partner_name' => 'Example Tax Office', 'state' => 'paid', 'date' => '2027-01-15',
            'amount' => '1250.500', 'currency_code' => 'KWD', 'amount_company' => '1250.500', 'company_currency_code' => 'KWD', 'rate_to_company' => '1', 'synced_at' => now(),
        ]);
    }

    private function at(string $rest = ''): string
    {
        return '/api/v1/legal/obligations/'.$this->duty.($rest === '' ? '' : '/'.$rest);
    }

    /** @param  array<string, mixed>  $said */
    private function record(array $said, ?User $by = null): TestResponse
    {
        return $this->actingAs(($by ?? $this->clerk())->fresh())->postJson($this->at('evidence'), $said + ['kind' => 'transaction', 'shows' => 'fulfilment', 'provenance' => 'observed']);
    }

    /** @return list<array<string, mixed>> */
    private function pieces(?User $reader = null): array
    {
        return $this->actingAs(($reader ?? $this->clerk())->fresh())->getJson($this->at())->assertOk()->json('data.evidence');
    }
}
