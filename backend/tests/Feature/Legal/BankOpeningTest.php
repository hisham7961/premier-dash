<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalBankOpening;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Asking a bank for an account. Only an answer that opens one puts an account on the record, and
 * which bank was asked and what it said are protected as the account is.
 */
final class BankOpeningTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const BANK = 'Example Harbour Bank';

    private const REASON = 'The committee wanted another year of accounts';

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private Jurisdiction $place;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->place = $this->placeOnTheMap('AE');
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_request_goes_from_asked_to_opened_and_leaves_an_account_only_its_readers_can_read(): void
    {
        $paper = $this->paperOf($this->entity, 'bank_document', 'Account letter');
        $act = $this->recordedAct($this->entity, GovernanceActKind::BANK_ACCOUNT_OPENING, ['bank_name' => self::BANK]);
        $opening = $this->ask([
            'currency' => 'aed', 'purpose' => 'Collections', 'caused_by_act_id' => $act->id,
            'checklist' => [['what' => 'Board resolution', 'document_id' => $paper->id, 'sent_on' => '2026-02-02'], ['what' => 'Shareholder register']],
        ])->assertCreated()->json('data');

        $this->assertSame(['requested', 'AED', 1, self::BANK], [$opening['status'], $opening['currency'], $opening['still_to_send'], $opening['bank_name']]);
        $this->assertSame((int) $paper->id, $opening['checklist'][0]['document']['id']);

        $this->answer($opening['id'], ['status' => 'in_review', 'on' => '2026-02-10'])->assertOk()->assertJsonPath('data.review_started_on', '2026-02-10');
        $this->assertSame(0, $this->accounts());

        $opened = $this->answer($opening['id'], [
            'status' => 'opened', 'on' => '2026-03-01', 'evidence_document_id' => $paper->id, 'account' => ['iban_last4' => '4321', 'status' => 'active'],
        ])->assertOk()->json('data');

        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->where('fact_key', LegalFactKey::BANK_ACCOUNT)->sole();
        // Its bank and its currency are those of the request, and nobody types them twice.
        $this->assertSame([self::BANK, 'AED', '4321', '2026-03-01', (int) $act->id], [
            $fact->value['bank_name'], $fact->value['currency'], $fact->value['iban_last4'], $fact->effective_from->toDateString(), (int) $fact->caused_by_act_id,
        ]);
        $this->assertSame((int) $fact->id, $opened['account_fact_id']);

        $reader = $this->readerOf($this->company);
        $facts = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'facts', 'fact_key='.LegalFactKey::BANK_ACCOUNT))->assertOk();
        foreach ([self::BANK, '4321'] as $kept) {
            $this->assertStringNotContainsString($kept, (string) $facts->getContent());
        }
        $this->assertSame([LegalFactKey::BANK_ACCOUNT], array_column($facts->json('data'), 'fact_key'));
    }

    #[Test]
    public function a_refusal_keeps_its_reason_and_leaves_no_account(): void
    {
        $opening = $this->ask()->json('data');

        $this->answer($opening['id'], ['status' => 'refused'])->assertUnprocessable()->assertJsonPath('problems', ['missing:reason']);
        $this->answer($opening['id'], ['status' => 'refused', 'reason' => self::REASON, 'on' => '2026-03-01'])
            ->assertOk()->assertJsonPath('data.decision_reason', self::REASON)->assertJsonPath('data.account_fact_id', null);

        $this->assertSame(0, $this->accounts());
        $this->assertDatabaseHas('legal_bank_openings', ['id' => $opening['id'], 'status' => 'refused', 'decision_reason' => self::REASON]);

        // The answer is final. Asking again is another request.
        $this->answer($opening['id'], ['status' => 'opened', 'account' => []])->assertUnprocessable()->assertJsonPath('problems', ['the_bank_has_answered:status']);
        $this->change($opening['id'], ['bank_name' => 'Another bank'])->assertUnprocessable()->assertJsonPath('problems', ['the_bank_has_answered:status']);
        $this->ask()->assertCreated();
    }

    #[Test]
    public function an_account_that_cannot_be_recorded_leaves_the_request_where_it_was(): void
    {
        $opening = $this->ask()->json('data');

        $this->answer($opening['id'], ['status' => 'opened', 'account' => ['iban_last4' => 'the whole number']])
            ->assertUnprocessable()->assertJsonPath('problems', ['not_four_characters:iban_last4']);

        $this->assertDatabaseHas('legal_bank_openings', ['id' => $opening['id'], 'status' => 'requested', 'decided_on' => null]);
        $this->assertSame(0, $this->accounts());
    }

    #[Test]
    public function which_bank_was_asked_and_what_it_said_are_protected_everywhere_they_could_be_read(): void
    {
        $opening = $this->ask(['purpose' => 'Payroll', 'checklist' => [['what' => 'Letter from the owner']]])->json('data');
        $this->answer($opening['id'], ['status' => 'refused', 'reason' => self::REASON, 'on' => '2026-03-01'])->assertOk();
        $reader = $this->readerOf($this->company);

        $full = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'lifecycle'))->json('data.bank_openings.0');
        $answer = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'lifecycle'))->assertOk();
        $masked = $answer->json('data.bank_openings.0');

        $this->assertSame(array_keys($full), array_keys($masked));
        $this->assertSame([LegalFactKey::MASK, LegalFactKey::MASK, LegalFactKey::MASK, LegalFactKey::MASK, true], [
            $masked['bank_name'], $masked['purpose'], $masked['decision_reason'], $masked['checklist'][0]['what'], $masked['masked'],
        ]);
        // Where it stands is not a secret.
        $this->assertSame(['refused', '2026-03-01', 1], [$masked['status'], $masked['decided_on'], $masked['still_to_send']]);

        $history = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk();
        $this->assertSame(['refused', true], [$history->json('data.0.after.status'), $history->json('data.0.source_note_masked')]);

        foreach ([$answer->getContent(), $history->getContent(), (string) json_encode(AuditLog::query()->get()->toArray())] as $text) {
            foreach ([self::BANK, 'Payroll', self::REASON, 'Letter from the owner'] as $kept) {
                $this->assertStringNotContainsString($kept, (string) $text);
            }
        }
    }

    #[Test]
    public function a_request_says_which_bank_and_where_and_its_days_follow_each_other(): void
    {
        $theirs = $this->paperOf($this->entityOf($this->other), 'bank_document');

        $this->ask(['bank_name' => ' ', 'jurisdiction_id' => null, 'requested_on' => '2099-01-01', 'currency' => 'dirham'])
            ->assertUnprocessable()->assertJsonPath('problems', ['missing:bank_name', 'missing:jurisdiction_id', 'malformed:currency', 'not_yet:requested_on']);
        $this->ask(['checklist' => [['what' => '']]])->assertUnprocessable()->assertJsonPath('problems', ['a_row_is_not_whole:checklist']);
        $this->ask(['checklist' => [['what' => 'Letter', 'document_id' => $theirs->id]]])->assertUnprocessable()->assertJsonPath('problems', ['unknown:checklist']);

        $opening = $this->ask(['requested_on' => '2026-02-01'])->json('data');
        $this->answer($opening['id'], ['status' => 'in_review', 'on' => '2026-01-31'])->assertUnprocessable()->assertJsonPath('problems', ['out_of_order:on']);
        $this->answer($opening['id'], ['status' => 'in_review', 'on' => '2026-02-05', 'reason' => 'They asked for more'])
            ->assertUnprocessable()->assertJsonPath('problems', ['nothing_is_decided_yet:reason']);
        $this->answer($opening['id'], ['status' => 'in_review', 'on' => '2026-02-05'])->assertOk();
        $this->answer($opening['id'], ['status' => 'requested'])->assertUnprocessable()->assertJsonPath('problems', ['not_the_next_state:status']);
        $this->answer($opening['id'], ['status' => 'withdrawn', 'on' => '2026-02-04', 'reason' => 'No longer needed'])->assertUnprocessable()->assertJsonPath('problems', ['out_of_order:on']);

        $changed = $this->change($opening['id'], ['bank_name' => 'Example Hill Bank', 'checklist' => [['what' => 'Letter', 'sent_on' => '2026-02-06']]])->assertOk();
        $this->assertSame(['Example Hill Bank', 0, 'in_review'], [$changed->json('data.bank_name'), $changed->json('data.still_to_send'), $changed->json('data.status')]);
    }

    /** What is hidden from somebody is not written by them either. */
    #[Test]
    public function whoever_may_not_see_which_bank_it_is_writes_nothing_about_it(): void
    {
        $opening = $this->ask()->json('data');
        $blind = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], $this->company);
        $at = $this->entityUrl($this->entity, 'bank-openings');

        $this->actingAs($blind)->postJson($at, ['bank_name' => 'Example Hill Bank', 'jurisdiction_id' => $this->place->id])->assertForbidden();
        $this->actingAs($blind)->patchJson($this->entityUrl($this->entity, 'bank-openings/'.$opening['id']), ['bank_name' => 'Example Hill Bank'])->assertForbidden();
        $this->actingAs($blind)->postJson($this->entityUrl($this->entity, 'bank-openings/'.$opening['id'].'/answer'), ['status' => 'refused', 'reason' => 'No'])->assertForbidden();

        $this->assertSame(['requested'], LegalBankOpening::query()->withoutLegalEntityScope()->pluck('status')->all());
    }

    #[Test]
    public function another_company_s_request_is_not_found(): void
    {
        $opening = $this->ask()->json('data');
        $stranger = $this->clerkOf($this->other);
        $theirs = $this->entityOf($this->other);
        $at = fn (LegalEntity $entity, string $path = '', array $body = []): TestResponse => $this->actingAs($stranger)
            ->postJson($this->entityUrl($entity, 'bank-openings'.$path), $body);

        $at($this->entity, '', ['bank_name' => 'X', 'jurisdiction_id' => $this->place->id])->assertNotFound();
        $at($this->entity, '/'.$opening['id'].'/answer', ['status' => 'refused', 'reason' => 'No'])->assertNotFound();
        $at($theirs, '/'.$opening['id'].'/answer', ['status' => 'refused', 'reason' => 'No'])->assertNotFound();

        $this->assertSame(['requested'], LegalBankOpening::query()->withoutLegalEntityScope()->pluck('status')->all());
    }

    /** @param  array<string, mixed>  $with */
    private function ask(array $with = []): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'bank-openings'), $with + [
            'bank_name' => self::BANK, 'jurisdiction_id' => $this->place->id, 'requested_on' => '2026-02-01',
        ]);
    }

    /** @param  array<string, mixed>  $body */
    private function answer(int $opening, array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'bank-openings/'.$opening.'/answer'), $body);
    }

    /** @param  array<string, mixed>  $body */
    private function change(int $opening, array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity, 'bank-openings/'.$opening), $body);
    }

    private function accounts(): int
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->where('fact_key', LegalFactKey::BANK_ACCOUNT)->count();
    }
}
