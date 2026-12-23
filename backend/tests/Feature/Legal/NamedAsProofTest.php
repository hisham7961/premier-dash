<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Tax\TaxType;
use App\Http\Middleware\ProofIsOpenToWhoeverNamesIt;
use App\Models\Company;
use App\Models\LegalLifecycleCase;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\ProductComplianceRecord;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesUnderTwoCompanies;
use Tests\TestCase;

/**
 * A paper or a letter named by its number in what somebody sends.
 *
 * The page of it is closed to whoever does not hold every company it was filed under. Its number is
 * easy to guess, and a record that took it would say that it is there, and rest on something the person
 * has never seen. So every door that takes such a number asks what the page asks, and answers in the
 * words for a number that never was.
 */
final class NamedAsProofTest extends TestCase
{
    use FilesUnderTwoCompanies;
    use RefreshDatabase;

    /** A number that belongs to nothing. */
    private const NOBODYS = 999999;

    private const REASON = 'Written in the letter of the invented authority.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepBooksInTwoCompanies();
    }

    #[Test]
    public function what_somebody_could_not_open_is_refused_as_a_number_that_never_was(): void
    {
        $closed = ['paper' => (int) $this->filedPaper('Kestrel', $this->holdsBoth)->id, 'letter' => (int) $this->filedLetter('Osprey', $this->holdsBoth)->id];

        foreach ($this->doors() as $door => [$address, $what, $body]) {
            [$told, $nobodys] = array_map(
                fn (int $number): TestResponse => $this->send($this->holdsTheFirst, 'POST', $address, $body($number))->assertUnprocessable(),
                [$closed[$what], self::NOBODYS],
            );

            self::assertNotSame([], $told->json('problems'), $door);
            self::assertSame($nobodys->json(), $told->json(), "{$door} says that there is such a {$what}");
            // It is the number that was refused, and nothing else of what they sent.
            self::assertContains($this->send($this->holdsBoth, 'POST', $address, $body($closed[$what]))->status(), [201, 202], "{$door} refuses whoever can open it");
        }
    }

    /**
     * It is filed under every company of the entity, so somebody can file a paper they may not open
     * again. It is still theirs to rest something on.
     */
    #[Test]
    public function whoever_filed_it_may_name_it(): void
    {
        $filed = ['paper' => (int) $this->filedPaper('Merlin', $this->holdsTheFirst)->id, 'letter' => (int) $this->filedLetter('Buzzard', $this->holdsTheFirst)->id];

        foreach ($this->doors() as $door => [$address, $what, $body]) {
            self::assertContains($this->send($this->holdsTheFirst, 'POST', $address, $body($filed[$what]))->status(), [201, 202], "{$door} refuses whoever filed it");
        }
    }

    /**
     * A form sends back what it was given. That says nothing new, and to put another in its place does.
     *
     * These are the forms that the question before every form leaves to their registers, each of them.
     */
    #[Test]
    public function what_a_record_names_already_goes_back_with_it_and_no_other_takes_its_place(): void
    {
        $filed = fn (string $word): array => [
            'paper' => (int) $this->filedPaper($word, $this->holdsBoth)->id, 'letter' => (int) $this->filedLetter($word, $this->holdsBoth)->id,
        ];
        [$named, $another] = [$filed('Kestrel'), $filed('Falcon')];
        $forms = $this->formsOfWhatNames($named);
        self::assertEqualsCanonicalizing(ProofIsOpenToWhoeverNamesIt::THE_REGISTER_ASKS, array_keys($forms));

        foreach ($forms as $form => [$method, $address, $what, $body]) {
            self::assertSame($form, Route::getRoutes()->match(Request::create($address, $method))->getName());
            $sent = fn (int $number): TestResponse => $this->callAs($this->holdsTheFirst->fresh(), $method, $address, $body($number));

            self::assertSame(
                $sent(self::NOBODYS)->assertUnprocessable()->json(),
                $sent($another[$what])->assertUnprocessable()->json(),
                "{$form} says that there is such a {$what}",
            );

            $kept = $sent($named[$what]);
            self::assertContains($kept->status(), [200, 201], "{$form} refuses what its record names");
            self::assertStringNotContainsString('Kestrel', (string) $kept->getContent(), "{$form} tells what it says");
        }
    }

    /**
     * The proof of a decision is asked for by one person and entered by another, from what was
     * approved. Whoever asks names the paper. Whoever enters it names nothing.
     */
    #[Test]
    public function the_paper_of_a_proof_is_asked_about_when_the_proof_is_asked_for(): void
    {
        $act = (int) $this->recordedAct($this->entity, GovernanceActKind::NAME_CHANGE, ['previous_name' => 'A', 'new_name' => 'B'])->id;
        $at = "governance-acts/{$act}/registrations/";
        $proof = [
            'outcome' => 'registered', 'external_party' => 'Example Registrar', 'requirement' => 'required', 'filed_on' => '2026-05-10',
            'registered_on' => '2026-05-20', 'authority_reference' => 'EX-REG-1', 'instrument_kind' => 'registry_extract',
        ];
        $paper = (int) $this->filedPaper('Kestrel', $this->holdsBoth)->id;
        $advice = (int) $this->filedPaper('Merlin', $this->holdsBoth, [
            'privileged_at' => now(), 'privileged_by' => $this->holdsBoth->id, 'privilege_reason' => 'Advice in an invented dispute',
        ])->id;
        // Privileged papers are not there for whoever lacks the key to them.
        $withoutTheKey = $this->holdsAllBut(Permissions::LEGAL_VIEW_PRIVILEGED, $this->first, $this->second);

        foreach ([[$this->holdsTheFirst, $paper], [$this->holdsTheFirst, self::NOBODYS], [$withoutTheKey, $advice], [$withoutTheKey, self::NOBODYS]] as [$who, $number]) {
            $this->send($who, 'POST', $at.'attestation', $proof + ['evidence_document_id' => $number])
                ->assertUnprocessable()->assertJsonPath('problems', ['unknown:evidence_document_id']);
        }

        $asked = (int) $this->send($this->holdsBoth, 'POST', $at.'attestation', $proof + ['evidence_document_id' => $paper])->assertAccepted()->json('data.approval_id');
        $this->agreeTo($asked, $this->entity);

        $entered = $this->send($this->holdsTheFirst, 'POST', $at.'attest', ['approval_id' => $asked])->assertCreated();
        self::assertStringNotContainsString('Kestrel', (string) $entered->getContent());
        $this->assertDatabaseHas('legal_governance_act_registrations', ['legal_governance_act_id' => $act, 'evidence_document_id' => $paper]);
    }

    /**
     * Whoever may not read of harm may not answer a letter about it either, and is told why. Said of a
     * letter they could not open, that would tell them what it is about.
     */
    #[Test]
    public function an_answer_to_a_letter_they_could_not_open_is_not_told_what_it_is_about(): void
    {
        $product = (int) DB::table('products')->insertGetId(['odoo_connection_id' => $this->second->odoo_connection_id, 'odoo_id' => 1, 'name' => 'Synthetic cream']);
        $report = (int) DB::table('product_adverse_events')->insertGetId([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->second->id, 'product_id' => $product, 'reference' => 'EX-1', 'reported_on' => '2026-12-01',
            'source' => 'consumer', 'severity' => 'serious',
        ]);
        $letter = (int) $this->filedLetter('Osprey', $this->holdsBoth, ['product_adverse_event_id' => $report])->id;
        $answer = static fn (int $number): array => [
            'direction' => CorrespondenceVocabulary::OUTGOING, 'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST, 'subject' => 'Our records', 'replies_to_id' => $number,
        ];

        [$told, $nobodys] = array_map(fn (int $number): TestResponse => $this->send(
            $this->holdsAllBut(Permissions::LEGAL_VIEW_ADVERSE_EVENTS, $this->first), 'POST', 'correspondence', $answer($number),
        )->assertUnprocessable()->assertJsonPath('problems', ['unknown:replies_to']), [$letter, self::NOBODYS]);
        self::assertSame($nobodys->json(), $told->json());

        $this->send($this->holdsAllBut(Permissions::LEGAL_VIEW_ADVERSE_EVENTS, $this->first, $this->second), 'POST', 'correspondence', $answer($letter))->assertForbidden();
        $this->send($this->holdsBoth, 'POST', 'correspondence', $answer($letter))->assertCreated();
    }

    /**
     * One record for each form that sends its paper or its letters back, made by whoever can open them.
     *
     * @param  array{paper: int, letter: int}  $named
     * @return array<string, array{0: string, 1: string, 2: string, 3: Closure(int): array<string, mixed>}>
     */
    private function formsOfWhatNames(array $named): array
    {
        $doors = $this->doors();
        $legal = '/api/v1/legal/';
        $at = fn (string $address): string => $this->entityUrl($this->entity, $address);
        $made = fn (string $address, array $body): int => (int) $this->callAs($this->holdsBoth->fresh(), 'POST', $address, $body)->assertCreated()->json('data.id');
        $record = fn (string $door): int => $made($at($doors[$door][0]), $doors[$door][2]($named[$doors[$door][1]]));

        $decision = static fn (int $number): array => [
            'title' => 'A new name', 'kind' => GovernanceActKind::NAME_CHANGE, 'decision_mode' => 'meeting',
            'particulars' => ['previous_name' => 'A', 'new_name' => 'B', 'document_ids' => [$number]],
        ];
        $finished = static fn (int $number): array => ['outcome' => 'done', 'evidence_document_id' => $number];
        $study = static fn (int $number): array => ['benchmark_document_id' => $number];
        $closing = $this->send($this->holdsBoth, 'POST', 'lifecycle/cases', [
            'kind' => LegalLifecycleCase::DISSOLUTION, 'steps' => ['creditor_clearance', 'deregistration', 'final_deregistration'],
        ])->assertCreated()->json('data.stages.0.id');
        $this->send($this->holdsBoth, 'POST', "lifecycle/stages/{$closing}/outcome", $finished($named['paper']))->assertOk();

        $party = $record('a related party');
        $product = (int) DB::table('products')->insertGetId(['odoo_connection_id' => $this->first->odoo_connection_id, 'odoo_id' => 501, 'name' => 'Synthetic cream']);
        $file = $made("{$legal}products/{$product}/files", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->first->id, 'jurisdiction_id' => $this->place->id, 'role' => 'importer',
        ]);
        $made("{$legal}product-files/{$file}/documents", [
            'kind' => 'market_registration', 'status' => 'submitted', 'number' => 'EX-1', 'submitted_on' => '2026-11-01', 'legal_document_id' => $named['paper'],
        ]);

        return [
            'api.v1.legal.entities.compliance-records.update' => ['PATCH', $at('compliance-records/'.$record('an entry of a register')), 'paper',
                static fn (int $number): array => ['label' => 'Corrected'] + $doors['an entry of a register'][2]($number)],
            'api.v1.legal.entities.compliance-records.supersede' => ['POST', $at('compliance-records/'.$record('an entry of a register').'/versions'), 'paper',
                static fn (int $number): array => ['fields' => ['starts_on' => '2027-01-01'], 'legal_document_id' => $number]],
            'api.v1.legal.entities.governance-acts.update' => ['PATCH', $at('governance-acts/'.$made($at('governance-acts'), $decision($named['paper']))), 'paper', $decision],
            'api.v1.legal.entities.lifecycle.bank-openings.update' => ['PATCH', $at('bank-openings/'.$record('what a bank was sent')), 'paper',
                static fn (int $number): array => ['checklist' => $doors['what a bank was sent'][2]($number)['checklist'], 'purpose' => 'Payroll']],
            'api.v1.legal.entities.lifecycle.settle' => ['POST', $at("lifecycle/stages/{$closing}/outcome"), 'paper',
                static fn (int $number): array => $finished($number) + ['correction' => true, 'note' => 'The day was wrong.']],
            'api.v1.legal.entities.related-parties.store' => ['POST', $at('related-parties'), 'paper',
                static fn (int $number): array => ['replaces_id' => $party] + $doors['a related party'][2]($number)],
            'api.v1.legal.entities.transfer-pricing.update' => ['PATCH', $at('transfer-pricing/'.$made($at('transfer-pricing'), [
                'related_party_id' => $made($at('related-parties'), ['name' => 'Example Sister'] + $doors['a related party'][2]($named['paper'])),
                'category' => 'goods', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            ] + $study($named['paper']))), 'paper', $study],
            'api.v1.legal.product-files.documents.update' => ['PATCH', "{$legal}product-files/{$file}/documents/".ProductComplianceRecord::query()->withoutGlobalScopes()
                ->where('product_compliance_profile_id', $file)->sole()->id, 'paper', static fn (int $number): array => ['number' => 'EX-2', 'legal_document_id' => $number]],
            'api.v1.legal.tax-refund-claims.steps.store' => ['POST', "{$legal}tax-refund-claims/".$record('a tax asked back').'/steps', 'letter',
                static fn (int $number): array => ['state' => 'claimed', 'happened_on' => '2026-12-08', 'correspondence_id' => $number]],
        ];
    }

    private function holdsAllBut(string $permission, Company ...$companies): User
    {
        return $this->userWith(
            array_values(array_diff(array_keys(Permissions::catalogue()), [$permission])),
            array_map(static fn (Company $one): int => (int) $one->id, array_values($companies)),
        );
    }

    /** @return array<string, array{0: string, 1: string, 2: Closure(int): array<string, mixed>}> where it is sent, what is named there, and all that is sent */
    private function doors(): array
    {
        $place = ['jurisdiction_id' => $this->place->id];
        $november = $place + [
            'company_id' => $this->first->id, 'tax' => TaxType::VAT, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => '10.00', 'currency' => 'KWD',
        ];
        $change = ['kind' => LegalTaxLiabilityEvent::PENALTY, 'reason' => self::REASON];
        $owner = (int) $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Example Owner', 'percentage' => '100'])->id;
        $dividend = (int) $this->recordedAct($this->entity, GovernanceActKind::DIVIDEND_DECLARATION, [
            'total_amount' => '1000.00', 'currency' => 'KWD', 'record_date' => '2026-11-01', 'payment_date' => '2026-12-01',
        ], ['decided_on' => '2026-10-20'])->id;

        return [
            'a duty written by hand' => ['obligations', 'paper', static fn (int $number): array => $place + [
                'topic' => 'licensing', 'title' => 'Renew an invented permit', 'basis' => 'The permit.', 'due_on' => '2027-03-01', 'legal_document_id' => $number,
            ]],
            'what a bank was sent' => ['bank-openings', 'paper', static fn (int $number): array => $place + [
                'bank_name' => 'Example Bank', 'requested_on' => '2026-12-01', 'checklist' => [['what' => 'Letter', 'document_id' => $number]],
            ]],
            'a registration' => ['registrations', 'paper', static fn (int $number): array => $place + [
                'kind' => 'customs', 'status' => 'active', 'number' => 'EX-1', 'evidence_document_id' => $number,
            ]],
            'a tax that was paid' => ['tax-payments', 'paper', static fn (int $number): array => $november + ['paid_on' => '2026-12-08', 'reference' => 'EX-1', 'document_id' => $number]],
            'the paper of what changed a tax' => ['tax-liability-events', 'paper', static fn (int $number): array => $november + $change + ['happened_on' => '2026-12-08', 'document_id' => $number]],
            'the letter of what changed a tax' => ['tax-liability-events', 'letter', static fn (int $number): array => $november + $change + ['happened_on' => '2026-12-07', 'correspondence_id' => $number]],
            'a tax asked back' => ['tax-refund-claims', 'letter', static fn (int $number): array => $november + ['basis' => self::REASON, 'correspondence_id' => $number]],
            'a related party' => ['related-parties', 'paper', static fn (int $number): array => [
                'name' => 'Example Holding', 'basis' => 'control', 'effective_from' => '2026-01-01', 'legal_document_id' => $number,
            ]],
            'what an owner was paid' => ["governance-acts/{$dividend}/dividend-payments", 'paper', static fn (int $number): array => [
                'holding_id' => $owner, 'paid_on' => '2026-12-01', 'amount' => '10', 'reference' => 'EX-PAY-1', 'evidence_document_id' => $number,
            ]],
            'an entry of a register' => ['compliance-records', 'paper', static fn (int $number): array => [
                'kind' => 'contract', 'label' => 'Fixture lease', 'retain_until' => '2036-12-31', 'legal_document_id' => $number,
                'fields' => ['contract_type' => 'lease', 'parties' => ['Fixture Landlord'], 'value' => ['amount' => '90000', 'currency' => 'AED'], 'governing_law' => 'Fixture law'],
            ]],
            // The last, because it closes the version it names.
            'a newer version of a paper' => ['documents', 'paper', static fn (int $number): array => $place + [
                'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Renewed licence', 'supersedes_id' => $number,
            ]],
        ];
    }
}
