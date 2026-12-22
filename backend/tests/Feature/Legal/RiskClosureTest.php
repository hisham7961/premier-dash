<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsARiskRegister;
use Tests\TestCase;

/** A risk is closed by one person on the agreement of another, against the evidence that person saw. */
final class RiskClosureTest extends TestCase
{
    use KeepsARiskRegister;
    use RefreshDatabase;

    #[Test]
    public function a_missing_document_is_named_before_anybody_is_asked(): void
    {
        $risk = $this->recorded(['required_closure_documents' => ['filing_receipt', 'correspondence']]);
        $this->attach($risk, LegalRiskEvidence::FILING_RECEIPT);

        $refused = $this->ask($risk)->assertStatus(422);

        self::assertSame(['missing_document:correspondence'], $refused->json('problems'));
        self::assertStringContainsString('attach: the correspondence', (string) $refused->json('details.0.en'));
        self::assertSame(0, Approval::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function the_approval_keeps_who_agreed_when_and_to_what_evidence(): void
    {
        $risk = $this->recorded();
        $this->attach($risk, LegalRiskEvidence::FILING_RECEIPT);

        $asked = $this->ask($risk)->assertCreated();
        self::assertSame(['waiting', false], [$asked->json('data.state'), $asked->json('data.may_decide')]);

        $this->travelTo('2026-12-22 09:30:00');
        $this->decide($asked)->assertOk();

        $closed = $this->close($risk, $asked)->assertOk();
        self::assertSame(['accepted', true, 'closed'], [
            $closed->json('data.remediation_state'), $closed->json('data.is_closed'), $closed->json('data.state'),
        ]);

        $approval = Approval::query()->withoutGlobalScopes()->sole();
        $kept = $risk->fresh();

        self::assertSame($this->director()->id, $approval->decided_by);
        self::assertSame('2026-12-22 09:30:00', $approval->decided_at?->format('Y-m-d H:i:s'));
        self::assertSame($kept?->closure_evidence_digest, $approval->payload['evidence']['digest']);
        self::assertSame(1, $approval->payload['evidence']['count']);
        self::assertSame([(int) $approval->id, $this->officer()->id], [$kept?->closure_approval_id, $kept?->closed_by]);

        // Spent: the same agreement does not close it twice, or anything else.
        $this->close($risk, $asked)->assertStatus(422);
        self::assertSame('Settled with the authority.', $kept?->closure_note);
    }

    #[Test]
    public function evidence_that_moved_after_the_agreement_stops_the_closure(): void
    {
        $risk = $this->recorded();
        $this->attach($risk, LegalRiskEvidence::FILING_RECEIPT);

        $asked = $this->ask($risk)->assertCreated();
        $this->decide($asked)->assertOk();
        $this->attach($risk, LegalRiskEvidence::CORRESPONDENCE);

        $conflict = $this->close($risk, $asked)->assertStatus(409);

        self::assertSame('evidence_moved', $conflict->json('error'));
        self::assertSame([1, 2], [$conflict->json('approved.count'), $conflict->json('now.count')]);
        self::assertNotSame($conflict->json('approved.digest'), $conflict->json('now.digest'));
        self::assertNull($risk->fresh()?->closed_at);
        self::assertNull(Approval::query()->withoutGlobalScopes()->sole()->consumed_at);

        // The page says so before anybody presses anything, and asking again is the way on.
        self::assertSame('evidence', $this->standing($risk)['moved']);
        $again = $this->ask($risk)->assertCreated();
        $this->decide($again)->assertOk();
        $this->close($risk, $again)->assertOk();
    }

    #[Test]
    public function a_risk_that_became_more_serious_is_agreed_to_again(): void
    {
        $risk = $this->recorded();
        $asked = $this->ask($risk)->assertCreated();
        $this->decide($asked)->assertOk();

        // As another act of the register would leave it.
        $this->travel(1)->minutes();
        $risk->fresh()?->forceFill(['severity' => RiskVocabulary::CRITICAL])->save();

        self::assertSame('risk_moved', $this->close($risk, $asked)->assertStatus(409)->json('error'));
        self::assertNull($risk->fresh()?->closed_at);
    }

    #[Test]
    public function nobody_agrees_to_a_closure_they_asked_for(): void
    {
        $risk = $this->recorded();
        $both = $this->person('both', [Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_APPROVE_ACTIONS]);

        $asked = $this->ask($risk, by: $both)->assertCreated();
        self::assertFalse($asked->json('data.may_decide'));

        $refused = $this->decide($asked, by: $both);
        self::assertNotSame(200, $refused->status());
        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->sole()->status);

        // Nor is it closed while the answer is awaited, nor on a refusal.
        $this->close($risk, $asked)->assertStatus(422);
        $this->actingAs($this->director())->postJson('/api/v1/legal/approvals/'.$asked->json('data.approval_id').'/refusal', [
            'seen_digest' => $asked->json('data.payload_digest'), 'note' => 'The receipt is for the wrong quarter.',
        ])->assertOk();

        $this->close($risk, $asked)->assertStatus(422);
        self::assertSame(['refused', 'The receipt is for the wrong quarter.'], [$this->standing($risk)['state'], $this->standing($risk)['decision_note']]);
    }

    #[Test]
    public function an_agreement_closes_the_risk_it_was_given_for_and_no_other(): void
    {
        $asked = $this->ask($this->recorded())->assertCreated();
        $this->decide($asked)->assertOk();

        $other = $this->recorded(['title' => 'Another return filed late']);

        $this->close($other, $asked)->assertStatus(422);
        self::assertNull($other->fresh()?->closed_at);
    }

    #[Test]
    public function the_database_will_not_hold_a_closure_nobody_agreed_to(): void
    {
        $risk = $this->recorded();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('legal_risks_a_closure_is_approved');

        DB::table('legal_risks')->where('id', $risk->id)->update([
            'remediation_state' => 'accepted', 'closed_by' => $this->officer()->id, 'closed_at' => now(),
            'closure_note' => 'Written straight in.',
        ]);
    }

    #[Test]
    public function a_critical_confirmed_breach_is_shown_whatever_is_filtered(): void
    {
        $breach = $this->confirmedCritical('Operating on a lapsed licence');
        $this->recorded(['title' => 'A small thing', 'severity' => RiskVocabulary::LOW]);

        // Critical and only possible: serious, and not a breach anybody confirmed.
        $this->recorded(['title' => 'Perhaps', 'severity' => RiskVocabulary::CRITICAL]);

        $narrowed = $this->actingAs($this->officer())
            ->getJson('/api/v1/legal/entities/'.$this->company()->id.'/risks?severity=low&open=1')->assertOk();

        self::assertSame(['A small thing'], array_column($narrowed->json('data'), 'title'));
        self::assertSame([[$breach->id, true]], array_map(
            static fn (array $row): array => [$row['id'], $row['left_out_by_the_filters']],
            $narrowed->json('meta.always_shown'),
        ));

        $all = $this->actingAs($this->officer())->getJson('/api/v1/legal/entities/'.$this->company()->id.'/risks')->assertOk();
        self::assertSame([false], array_column($all->json('meta.always_shown'), 'left_out_by_the_filters'));
    }

    #[Test]
    public function a_critical_breach_of_another_company_in_view_is_counted_and_a_strangers_is_not(): void
    {
        $sister = $this->anotherCompany('Northgate Clinics', 'عيادات نورثجيت');
        $stranger = $this->anotherCompany('Someone Else', 'غيرهم');
        $reader = $this->person('reader', [], $this->company(), $sister);

        foreach ([$sister, $stranger] as $entity) {
            $this->officerReaches($entity);
            $this->confirmedCritical('Trading without a licence', $entity);
        }

        $seen = $this->actingAs($reader)->getJson('/api/v1/legal/entities/'.$this->company()->id.'/risks')->assertOk();

        self::assertSame(
            [['legal_entity_id' => (int) $sister->id, 'legal_entity' => 'Northgate Clinics', 'legal_entity_ar' => 'عيادات نورثجيت', 'count' => 1]],
            $seen->json('meta.critical_elsewhere'),
        );
        self::assertStringNotContainsString('Someone Else', (string) $seen->content());
    }

    private function officerReaches(LegalEntity $entity): void
    {
        UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $this->officer()->id, 'legal_entity_id' => $entity->id]);
    }

    private function confirmedCritical(string $title, ?LegalEntity $entity = null): LegalRisk
    {
        $risk = $this->recorded(['title' => $title, 'severity' => RiskVocabulary::CRITICAL], $entity);
        $this->attach($risk, LegalRiskEvidence::CORRESPONDENCE);

        [$settled, $problems] = app(RiskRegister::class)->promote($risk->fresh() ?? $risk, RiskVocabulary::ESTABLISHED, $this->officer());
        self::assertSame([], $problems);

        /** @var LegalRisk $settled */
        return $settled;
    }

    private function attach(LegalRisk $risk, string $kind): void
    {
        app(LegalEntityContext::class)->resolve($this->officer()->fresh());

        [, $problems] = app(RiskRegister::class)->attachEvidence($risk->fresh() ?? $risk, [
            'kind' => $kind, 'reference' => 'REF-'.$kind, 'provenance' => 'the authority portal',
            'content_digest' => hash('sha256', $kind),
        ], $this->officer());

        self::assertSame([], $problems);
    }

    private function ask(LegalRisk $risk, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->officer())->postJson($this->riskUrl($risk, '/closure-approval'), [
            'close_as' => RiskVocabulary::ACCEPTED, 'note' => 'Settled with the authority.',
        ]);
    }

    private function decide(TestResponse $asked, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->director())->postJson('/api/v1/legal/approvals/'.$asked->json('data.approval_id').'/approval', [
            'seen_digest' => $asked->json('data.payload_digest'),
        ]);
    }

    private function close(LegalRisk $risk, TestResponse $asked): TestResponse
    {
        return $this->actingAs($this->officer())->postJson($this->riskUrl($risk, '/closure'), ['approval_id' => $asked->json('data.approval_id')]);
    }

    /** @return array<string, mixed> */
    private function standing(LegalRisk $risk): array
    {
        return $this->actingAs($this->officer())->getJson($this->riskUrl($risk))->assertOk()->json('data.closure');
    }
}
