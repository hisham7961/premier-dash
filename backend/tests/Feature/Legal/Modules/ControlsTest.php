<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\ComplianceControlException;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** Internal controls over HTTP: defined, tested against evidence, and put right by somebody else. */
final class ControlsTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
    }

    #[Test]
    public function a_control_says_which_of_its_parts_are_missing(): void
    {
        $made = $this->define(['objective' => null, 'required_evidence' => [], 'owner_user_id' => null]);
        $made->assertJsonPath('data.complete', false);
        self::assertEqualsCanonicalizing(['objective', 'addresses_a_risk_or_obligation', 'owner', 'required_evidence'], $made->json('data.missing'));

        // It is not counted as working, however well it is spoken of.
        $page = $this->getJson($this->url('internal-controls'))->assertOk();
        self::assertSame('unavailable', $page->json('meta.coverage.state'));
        self::assertNull($page->json('meta.coverage.value'));

        $this->postJson($this->url('internal-controls'), ['control_key' => 'IC-1', 'title' => 'Again'])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'already_used:control_key');
    }

    #[Test]
    public function a_test_examined_something_and_a_failure_opens_a_thing_to_put_right(): void
    {
        $control = $this->define()->json('data.id');

        $this->tested($control, ['result' => 'effective'])->assertUnprocessable()->assertJsonPath('problems.0', 'required:examined');
        $this->tested($control, ['result' => 'effective', 'examined' => ['Bank letters'], 'period_end' => '2026-06-30'])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'in_the_future:period_end');
        $this->tested($control, ['result' => 'ineffective', 'examined' => ['Bank letters']])->assertUnprocessable()->assertJsonPath('problems.0', 'required:severity');

        $worked = $this->tested($control, ['result' => 'effective', 'document_ids' => [$this->documentOnFile()->id]])->assertCreated();
        $worked->assertJsonCount(0, 'data.exceptions');
        self::assertSame('Fixture paper', $worked->json('data.tests.0.examined.0.document.title'));

        $failed = $this->tested($control, ['result' => 'ineffective', 'examined' => ['Bank letters'], 'severity' => 'medium'])->assertCreated();
        $failed->assertJsonCount(1, 'data.exceptions')->assertJsonPath('data.exceptions.0.state', 'open')->assertJsonPath('data.exceptions.0.may_close', false);

        // A test nobody could carry out is on record as that, and opens nothing.
        $this->tested($control, ['result' => 'not_evaluated'])->assertCreated()->assertJsonCount(1, 'data.exceptions');
        self::assertSame(1, $this->waitingIn('internal_controls')['waiting']['faults']);
    }

    #[Test]
    public function it_is_closed_with_proof_by_somebody_who_did_not_run_the_test(): void
    {
        $failure = (int) $this->tested($this->define()->json('data.id'), ['result' => 'ineffective', 'examined' => ['Bank letters'], 'severity' => 'high'])->json('data.exceptions.0.id');
        $proof = $this->documentOnFile('New bank mandate');
        $second = $this->person('second', ['legal.view', 'legal.manage_obligations', 'legal.manage_documents']);

        $this->close($failure, $proof->id, $this->manager())->assertUnprocessable()->assertJsonPath('problems.0', 'tester_cannot_close');
        $this->actingAs($second)->postJson($this->url("internal-controls/exceptions/{$failure}/closure"), [])->assertUnprocessable();

        // Proof from another entity is no proof here.
        $elsewhere = $this->documentOnFile('Theirs', $this->entityIn($this->country(), 'Second Fixture LLC'));
        $this->close($failure, $elsewhere->id, $second)->assertUnprocessable()->assertJsonPath('details.0.field', 'remediation_document_id')->assertJsonPath('problems.0', 'unknown:remediation_document_id');

        $closed = $this->close($failure, $proof->id, $second)->assertOk();
        $closed->assertJsonPath('data.exceptions.0.state', 'closed')->assertJsonPath('data.exceptions.0.closed_by', $second->name);
        $closed->assertJsonPath('data.exceptions.0.proof.document.id', $proof->id);
        self::assertSame(0, $this->waitingIn('internal_controls')['waiting']['faults']);
        $this->close($failure, $proof->id, $second)->assertUnprocessable()->assertJsonPath('problems.0', 'already_closed');
    }

    #[Test]
    public function an_unfinished_failure_and_the_next_test_are_on_the_due_list(): void
    {
        $this->travelTo('2026-01-31 09:00:00');
        $control = $this->define(['test_frequency' => 'monthly'])->json('data.id');
        $failure = (int) $this->tested($control, ['result' => 'ineffective', 'examined' => ['x'], 'severity' => 'high', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31'])->json('data.exceptions.0.id');
        $this->patchJson($this->url('internal-controls/exceptions/'.$failure), ['remediation_plan' => 'Change the mandate', 'target_date' => '2026-02-10'])->assertOk();

        $due = fn (): array => array_map(
            static fn (array $row): array => [$row['subject'], $row['due_on'], $row['days_left']],
            $this->actingAs($this->reader())->getJson($this->url('compliance-due-items'))->assertOk()->json('data'),
        );

        // A month after the 31st of January is the last day of February.
        self::assertSame([['control_exception', '2026-02-10', 10], ['control_test', '2026-02-28', 28]], $due());

        $this->travelTo('2026-02-12 09:00:00');
        self::assertSame(['control_exception', '2026-02-10', -2], $due()[0]);

        $second = $this->person('second', ['legal.view', 'legal.manage_obligations']);
        $this->close($failure, $this->documentOnFile()->id, $second)->assertOk();
        self::assertSame(['control_test'], array_column($due(), 0));
    }

    #[Test]
    public function a_reader_sees_that_a_paper_was_examined_and_not_what_it_is_when_it_is_confidential(): void
    {
        $paper = $this->documentOnFile('Named person statement', kind: DocumentCategory::SHAREHOLDER_DOCUMENT);
        $control = $this->define()->json('data.id');
        $this->tested($control, ['result' => 'effective', 'document_ids' => [$paper->id]])->assertCreated();

        $seen = $this->actingAs($this->reader())->getJson($this->url('internal-controls'))->assertOk();
        self::assertStringNotContainsString('Named person statement', (string) $seen->getContent());
        self::assertCount(1, $seen->json('data.0.tests.0.examined'));
    }

    #[Test]
    public function the_risk_a_control_answers_is_named_only_to_somebody_who_may_read_who_it_is_about(): void
    {
        $risk = LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id, 'title' => 'Claim by a named person', 'title_ar' => 'مطالبة من شخص مسمّى',
            'description' => 'Fixture.', 'description_ar' => 'تجريبي.', 'severity' => RiskVocabulary::LOW, 'likelihood' => RiskVocabulary::RARE,
            'provenance' => 'observed', 'detected_on' => '2026-01-01', 'recorded_at' => now(),
        ]);

        $made = $this->define(['legal_risk_id' => $risk->id]);
        $made->assertJsonPath('data.complete', true)->assertJsonPath('data.risk.title', 'Claim by a named person');

        $seen = $this->actingAs($this->person('plain', ['legal.view']))->getJson($this->url('internal-controls'))->assertOk();
        $seen->assertJsonPath('data.0.risk', ['id' => $risk->id, 'title' => null, 'title_ar' => null, 'withheld' => true]);
        self::assertStringNotContainsString('مطالبة من شخص مسمّى', (string) $seen->getContent());
    }

    #[Test]
    public function only_somebody_who_runs_the_registers_writes_here(): void
    {
        $this->actingAs($this->reader())->postJson($this->url('internal-controls'), ['control_key' => 'IC-9', 'title' => 'x'])->assertForbidden();
        $id = $this->define()->json('data.id');
        $this->actingAs($this->reader())->postJson($this->url("internal-controls/{$id}/tests"), [])->assertForbidden();
        self::assertSame(0, ComplianceControlException::query()->withoutLegalEntityScope()->count());
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $changes */
    private function define(array $changes = []): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url('internal-controls'), [
            'control_key' => 'IC-1', 'title' => 'Two people release a payment', 'title_ar' => 'شخصان لكل دفعة', 'objective' => 'No payment leaves on one signature',
            'required_evidence' => ['Bank letters'], 'test_frequency' => 'quarterly', 'owner_user_id' => $this->manager()->id, ...$changes,
        ])->assertCreated();
    }

    /** @param  array<string, mixed>  $data */
    private function tested(int $control, array $data): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url("internal-controls/{$control}/tests"), [
            'period_start' => '2026-04-01', 'period_end' => '2026-05-31', ...$data,
        ]);
    }

    private function close(int $failure, int $document, User $by): TestResponse
    {
        return $this->actingAs($by)->postJson($this->url("internal-controls/exceptions/{$failure}/closure"), ['remediation_document_id' => $document]);
    }
}
