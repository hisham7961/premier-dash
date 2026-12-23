<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalTaxLiabilityEvent;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    /** A form sends back what it was given. That says nothing new, and to put another in its place does. */
    #[Test]
    public function what_a_record_names_already_goes_back_with_it_and_no_other_takes_its_place(): void
    {
        [$paper, $another] = [(int) $this->filedPaper('Kestrel', $this->holdsBoth)->id, (int) $this->filedPaper('Falcon', $this->holdsBoth)->id];
        $doors = $this->doors();
        $made = fn (string $door): int => (int) $this->send($this->holdsBoth, 'POST', $doors[$door][0], $doors[$door][2]($paper))->assertCreated()->json('data.id');

        $list = static fn (int $number): array => ['checklist' => $doors['what a bank was sent'][2]($number)['checklist']];
        $opening = 'bank-openings/'.$made('what a bank was sent');
        $this->send($this->holdsTheFirst, 'PATCH', $opening, $list($paper) + ['purpose' => 'Payroll'])->assertOk()
            // They are told that the list names a paper, and not which.
            ->assertJsonPath('data.checklist.0.document.title', null)->assertJsonPath('data.checklist.0.document.title_masked', true);
        $this->send($this->holdsTheFirst, 'PATCH', $opening, $list($another))->assertUnprocessable()->assertJsonPath('problems', ['unknown:checklist']);

        $entry = 'compliance-records/'.$made('an entry of a register');
        $body = $doors['an entry of a register'][2];
        $this->send($this->holdsTheFirst, 'PATCH', $entry, ['label' => 'Corrected'] + $body($paper))->assertOk()->assertJsonPath('data.label', 'Corrected');
        $this->send($this->holdsTheFirst, 'PATCH', $entry, $body($another))->assertUnprocessable()->assertJsonPath('problems', ['unknown:legal_document_id']);

        $party = ['replaces_id' => $made('a related party')];
        $body = $doors['a related party'][2];
        $this->send($this->holdsTheFirst, 'POST', 'related-parties', $party + $body($another))->assertUnprocessable()
            ->assertJsonPath('problems', ['the_document_is_not_in_this_entity_s_file']);
        $this->send($this->holdsTheFirst, 'POST', 'related-parties', $party + $body($paper))->assertCreated();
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
        // Everything but the key to privileged papers, which are not there for whoever lacks it.
        $withoutTheKey = $this->userWith(
            array_values(array_diff(array_keys(Permissions::catalogue()), [Permissions::LEGAL_VIEW_PRIVILEGED])),
            [(int) $this->first->id, (int) $this->second->id],
        );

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

    /** @return array<string, array{0: string, 1: string, 2: Closure(int): array<string, mixed>}> where it is sent, what is named there, and all that is sent */
    private function doors(): array
    {
        $place = ['jurisdiction_id' => $this->place->id];
        $november = $place + [
            'company_id' => $this->first->id, 'tax' => TaxType::VAT, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => '10.00', 'currency' => 'KWD',
        ];
        $change = ['kind' => LegalTaxLiabilityEvent::PENALTY, 'reason' => self::REASON];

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
            'an entry of a register' => ['compliance-records', 'paper', static fn (int $number): array => [
                'kind' => 'contract', 'label' => 'Fixture lease', 'retain_until' => '2036-12-31', 'legal_document_id' => $number,
                'fields' => ['contract_type' => 'lease', 'parties' => ['Fixture Landlord'], 'value' => ['amount' => '90000', 'currency' => 'AED'], 'governing_law' => 'Fixture law'],
            ]],
        ];
    }
}
