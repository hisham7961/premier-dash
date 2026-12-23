<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Definitions\LegalObligationsTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Jobs\ReevaluateLegalEntity;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * A duty somebody adds: told from one a rule found, never a second copy of one, and handed over to
 * the rule that finds it later. Every rule and name here is invented.
 */
final class DutiesByHandTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('AE');
        $this->place->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], $this->company);
    }

    #[Test]
    public function adding_one_takes_the_permission_and_a_reason_and_says_who_added_it(): void
    {
        $said = ['jurisdiction_id' => $this->place->id, 'topic' => 'licensing', 'title' => 'An invented duty of Somebody Named', 'basis' => 'A letter we were sent.'];

        $this->actingAs($this->readerOf($this->company))->postJson($this->entityUrl($this->entity, 'obligations'), $said)->assertForbidden();
        $elsewhere = $this->entityOf(null, ['name' => 'Example Components']);
        $this->actingAs($this->clerk)->postJson($this->entityUrl($elsewhere, 'obligations'), $said)->assertNotFound();
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'obligations'), ['basis' => ' '] + $said)
            ->assertUnprocessable()->assertJsonPath('problems', ['missing:basis']);
        $this->assertCount(0, $this->duties());

        $id = $this->add($said)->assertCreated()->assertJsonPath('data.origin', LegalObligation::MANUAL)->json('data.id');
        $this->actingAs($this->clerk)->getJson('/api/v1/legal/obligations/'.$id.'?companies=all&entities=all')->assertOk()
            ->assertJsonPath('data.origin', LegalObligation::MANUAL)
            ->assertJsonPath('data.applies_because.code', 'recorded_by_hand')
            ->assertJsonPath('data.basis_given', 'A letter we were sent.')
            ->assertJsonPath('data.recorded_by', $this->clerk->name)
            ->assertJsonPath('data.determined_rule_version_id', null);

        // The same words typed differently are the same duty.
        $this->add(['title' => '  an INVENTED duty of  somebody named'] + $said)->assertUnprocessable()
            ->assertJsonPath('problems', ['already_recorded:duty'])->assertJsonPath('on_record.id', $id);

        $entry = AuditLog::query()->where('action', 'legal.obligation.recorded_by_hand')->sole();
        $this->assertSame([(int) $this->clerk->id, (int) $this->company->id, (int) $this->entity->id], [$entry->user_id, $entry->company_id, $entry->context['legal_entity_id']]);
        $this->assertStringNotContainsString('Somebody Named', (string) json_encode($entry->getAttributes()));
    }

    #[Test]
    public function one_a_rule_found_already_is_that_duty_and_not_a_second(): void
    {
        $rule = $this->returnsAreDue();
        $this->walk();
        $found = $this->duties()->sole();

        $this->add(['legal_rule_id' => $rule->id, 'period' => '2026-Q4', 'basis' => 'Our adviser said so.'])->assertUnprocessable()
            ->assertJsonPath('problems', ['already_recorded:duty'])->assertJsonPath('on_record.id', (int) $found->id)
            ->assertJsonPath('on_record.origin', LegalObligation::DERIVED);
        $this->assertSame([null, null], [$found->refresh()->manual_provenance, $found->recorded_by]);

        // The date is the rule's own, and nobody types another beside it.
        $earlier = ['legal_rule_id' => $rule->id, 'period' => '2026-Q3', 'basis' => 'Our adviser said so.'];
        $this->add(['due_on' => '2026-11-30'] + $earlier)->assertUnprocessable()->assertJsonPath('problems', ['follows_from_the_rule:due_on']);
        $this->add($earlier)->assertCreated()->assertJsonPath('data.due_on', '2026-10-28');
        $this->assertCount(2, $this->duties());
    }

    #[Test]
    public function one_added_first_is_handed_to_the_rule_that_finds_it_and_keeps_who_added_it_and_why(): void
    {
        $rule = $this->returnsAreDue();
        // The worker is busy, and whoever added it is quicker.
        Bus::fake([ReevaluateLegalEntity::class]);
        $id = $this->add(['legal_rule_id' => $rule->id, 'period' => '2026-Q4', 'basis' => 'Our adviser said so.'])->assertCreated()->json('data.id');
        // Taken off the list by the person who had added it, before any rule had found it.
        $this->actingAs($this->clerk)->postJson('/api/v1/legal/obligations/'.$id.'/close?companies=all&entities=all', ['reason' => 'Added by mistake.'])->assertOk();

        $this->walk();

        $duty = $this->duties()->sole();
        $this->assertSame(
            [$id, LegalObligation::DERIVED, 'yes', 'Our adviser said so.', (int) $this->clerk->id, LegalObligation::DRAFT],
            [(int) $duty->id, $duty->origin, $duty->applicability, $duty->manual_provenance, (int) $duty->recorded_by, $duty->lifecycle_state],
        );
        $this->assertNotNull($duty->determined_rule_version_id);
        $this->assertSame(1, AuditLog::query()->where('action', 'legal.obligation.opened_again')->count());
    }

    #[Test]
    public function the_rule_behind_one_is_asked_as_soon_as_it_is_added_and_not_only_in_the_night(): void
    {
        $rule = $this->returnsAreDue();
        $said = ['jurisdiction_id' => $this->place->id, 'topic' => 'licensing', 'title' => 'Renew an invented permit', 'basis' => 'The permit.'];

        // Nobody walks here: the answer is there because adding it asked for it.
        $id = $this->add(['legal_rule_id' => $rule->id, 'period' => '2026-Q4', 'basis' => 'Our adviser said so.'])->assertCreated()->json('data.id');
        $duty = $this->duties()->firstWhere('id', $id);
        $this->assertSame([LegalObligation::DERIVED, 'yes'], [$duty?->origin, $duty?->applicability]);
        $this->assertNotNull($duty?->determined_rule_version_id);

        // No rule describes one in somebody's own words, so there is nobody to ask.
        Bus::fake([ReevaluateLegalEntity::class]);
        $this->add($said)->assertCreated();
        Bus::assertNotDispatched(ReevaluateLegalEntity::class);
    }

    #[Test]
    public function a_rule_that_cannot_tell_or_says_no_is_heard_beside_the_person_and_is_not_cited_for_it(): void
    {
        $rule = $this->returnsAreDue(fromStaff: 5);
        $this->add(['legal_rule_id' => $rule->id, 'period' => '2026-Q4', 'basis' => 'Our adviser said so.'])->assertCreated();

        $this->walk();
        $this->assertSame([LegalObligation::MANUAL, 'yes', 'unknown', null], $this->standing());

        $fact = $this->factOn($this->entity, LegalFactKey::EMPLOYEE_COUNT, ['count' => 2]);
        $this->walk();
        $this->assertSame([LegalObligation::MANUAL, 'yes', 'no', null], $this->standing());

        LegalEntityFact::query()->withoutGlobalScopes()->whereKey($fact->id)->delete();
        $this->factOn($this->entity, LegalFactKey::EMPLOYEE_COUNT, ['count' => 9]);
        $this->walk();
        $this->assertSame(LegalObligation::DERIVED, $this->standing()[0]);
        $this->assertCount(1, $this->duties());
    }

    #[Test]
    public function a_date_is_taken_only_with_a_paper_of_this_company_that_states_it(): void
    {
        $said = ['jurisdiction_id' => $this->place->id, 'topic' => 'licensing', 'title' => 'Renew an invented permit', 'basis' => 'The permit.', 'due_on' => '2027-03-01'];
        $another = $this->paperOf($this->entityOf(null, ['name' => 'Example Components']));
        $own = $this->paperOf($this->entity);

        $this->add($said)->assertUnprocessable()->assertJsonPath('problems', ['needs_the_paper:legal_document_id']);
        $this->add($said + ['legal_document_id' => $another->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown:legal_document_id']);
        $this->add($said + ['legal_document_id' => $own->id])->assertCreated()->assertJsonPath('data.due_on', '2027-03-01');
        $this->assertSame((int) $own->id, (int) $this->duties()->sole()->due_document_id);
    }

    #[Test]
    public function a_name_somebody_typed_is_not_handed_to_a_model(): void
    {
        $this->add(['jurisdiction_id' => $this->place->id, 'topic' => 'licensing', 'title' => 'Pay Somebody Named', 'title_ar' => 'ادفع لفلان المذكور', 'basis' => 'Agreed with Somebody Named.'])->assertCreated();
        $reader = $this->actingIn($this->clerk);

        foreach (['en', 'ar'] as $language) {
            $payload = (new ToolRegistry([app(LegalObligationsTool::class)]))
                ->invoke('legal_obligations', ['horizon_days' => 730], new ToolContext($reader, app(CompanyContext::class), $language))->payload();
            $told = (string) json_encode($payload, JSON_UNESCAPED_UNICODE);

            $this->assertStringNotContainsString('Somebody Named', $told);
            $this->assertStringNotContainsString('فلان المذكور', $told);
        }
    }

    /** An invented quarterly return, of everybody or of whoever has this many people. */
    private function returnsAreDue(?int $fromStaff = null): LegalRule
    {
        $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 28], key: 'duty.date', packCode: 'FIX.licensing', topic: 'licensing', effectiveFrom: '2020-01-01', publish: false);
        $this->approvedRule(
            $this->place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-1', 'frequency' => 'quarter', 'dated_by' => 'duty.date'],
            key: 'duty.return', packCode: 'FIX.licensing', topic: 'licensing', effectiveFrom: '2020-01-01',
            expression: $fromStaff === null ? ['always' => true] : ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => $fromStaff]],
            inputs: $fromStaff === null ? [] : ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'label' => 'Staff', 'label_ar' => 'الموظفون']],
        );

        return LegalRule::query()->where('key', 'duty.return')->sole();
    }

    /** @param  array<string, mixed>  $said */
    private function add(array $said)
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'obligations'), $said);
    }

    private function walk(): void
    {
        app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => app(ObligationEngine::class)->evaluateEntity($this->entity->refresh()));
    }

    /** @return Collection<int, LegalObligation> */
    private function duties(): Collection
    {
        return LegalObligation::query()->withoutGlobalScopes()->where('legal_entity_id', $this->entity->id)->orderBy('id')->get();
    }

    /** @return array{0: string, 1: string, 2: ?string, 3: ?int} its origin, whether it applies, what the rule answered, and the version cited */
    private function standing(): array
    {
        $duty = $this->duties()->sole();

        return [$duty->origin, $duty->applicability, $duty->applicability_reason[LegalObligation::RULE_ANSWERED] ?? null, $duty->determined_rule_version_id];
    }
}
