<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Profile\RecordHistory;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Who a company is: recorded once, and changed only by what can change it.
 */
final class EntityIdentityTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company, ['registration_number' => 'CR-1001', 'entity_form' => 'llc']);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_second_company_under_one_number_is_refused_and_named_only_to_somebody_who_may_open_it(): void
    {
        $again = ['name' => 'The Same Company Again', 'country_code' => 'ae', 'functional_currency' => 'AED', 'registration_number' => 'CR-1001'];

        // Named in the sentence itself, also while the page shows only another company of theirs.
        $holdsBoth = $this->clerkOf($this->company, $this->other);
        $named = $this->actingAs($holdsBoth)->postJson('/api/v1/legal/entities?companies='.$this->other->id, $again)
            ->assertStatus(422)
            ->assertJsonPath('problems', ['already_registered_in_that_country:registration_number'])
            ->assertJsonPath('existing', ['id' => $this->entity->id, 'name' => 'Example Trading', 'name_ar' => null]);
        $this->assertStringContainsString('Example Trading already has this number.', $named->getContent());

        $stranger = $this->clerkOf($this->other);
        $refused = $this->actingAs($stranger)->postJson($this->entitiesUrl(), $again)->assertStatus(422)->assertJsonPath('existing', null);
        $this->assertStringNotContainsString('Example Trading', $refused->getContent());
        $this->assertStringContainsString('Another company here already has this number.', $refused->getContent());

        // The same string on another register names another company.
        $this->actingAs($this->clerk)->postJson($this->entitiesUrl(), ['country_code' => 'KW'] + $again)->assertCreated();
        $this->assertSame(2, LegalEntity::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function one_country_can_have_several_registers_and_a_number_is_unique_on_each(): void
    {
        $country = $this->placeOnTheMap('AE');
        $north = $this->placeOnTheMap('AE-N', 'AE', 'emirate', $country);
        $south = $this->placeOnTheMap('AE-S', 'AE', 'emirate', $country);
        $body = ['country_code' => 'AE', 'functional_currency' => 'AED', 'registration_number' => '55'];

        $create = fn (string $name, ?int $place): TestResponse => $this->actingAs($this->clerk)
            ->postJson($this->entitiesUrl(), $body + ['name' => $name, 'jurisdiction_id' => $place]);

        $create('In The North', $north->id)->assertCreated();
        $create('In The South', $south->id)->assertCreated();
        $create('In The North Too', $north->id)->assertStatus(422);
        // Where nobody has said which register, it could be either of them.
        $create('Somewhere', null)->assertStatus(422)->assertJsonPath('problems', ['already_registered_in_that_country:registration_number']);
        $create('Abroad', $this->placeOnTheMap('KW', 'KW')->id)->assertStatus(422)->assertJsonPath('problems', ['not_in_that_country:jurisdiction_id']);
        $create('Nowhere', 987654)->assertStatus(422)->assertJsonPath('problems', ['unknown:jurisdiction_id']);
    }

    #[Test]
    public function before_saving_a_person_is_shown_who_it_might_already_be(): void
    {
        $this->let($this->clerk, $this->entityOf(null, ['name' => 'Another Example', 'name_ar' => 'مثال آخر']));
        $this->entityOf($this->other, ['name' => 'Out Of Reach', 'registration_number' => 'CR-9']);

        $ask = fn (array $given): array => $this->actingAs($this->clerk)
            ->getJson('/api/v1/legal/entities/duplicates?companies=all&'.http_build_query($given))->assertOk()->json('data');

        $byNumber = $ask(['country_code' => 'AE', 'registration_number' => 'cr 1001']);
        $this->assertSame([['entity', $this->entity->id, ['same_number']]], array_map(
            static fn (array $found): array => [$found['kind'], $found['id'], $found['because']], $byNumber['candidates'],
        ));

        $this->assertSame(['same_name'], $ask(['name' => 'another  EXAMPLE.'])['candidates'][0]['because']);
        $this->assertSame(['same_name'], $ask(['name_ar' => 'مثال آخر'])['candidates'][0]['because']);
        $this->assertSame([], $ask(['name' => 'Nobody Yet'])['candidates']);

        // The legal form is written in one place and left out in another. One word in common is nothing.
        $this->assertSame([$this->entity->id, ['similar_name']], [$ask(['name' => 'Example Trading W.L.L.'])['candidates'][0]['id'], $ask(['name' => 'Example Trading W.L.L.'])['candidates'][0]['because']]);
        $this->assertSame([], $ask(['name' => 'Example'])['candidates']);
        $this->assertSame([], $ask(['name' => 'Example Tradings'])['candidates']);

        // Taken by somebody this reader may not open: the number is taken, and nothing more.
        $outOfReach = $ask(['country_code' => 'AE', 'registration_number' => 'CR-9', 'name' => 'Out Of Reach']);
        $this->assertSame([], $outOfReach['candidates']);
        $this->assertTrue($outOfReach['number_is_taken']);
    }

    #[Test]
    public function a_company_in_the_erp_that_nobody_has_claimed_is_offered_instead_of_a_second_record(): void
    {
        $holder = $this->clerkOf($this->company, $this->other);
        $ask = fn (User $as, Company $about): array => $this->actingAs($as)
            ->getJson('/api/v1/legal/entities/duplicates?companies=all&'.http_build_query(['name' => $about->name]))->json('data.candidates');

        $this->assertSame([['company', $this->other->id]], array_map(
            static fn (array $found): array => [$found['kind'], $found['id']], $ask($holder, $this->other),
        ));
        // Claimed already, and not this reader's to hear about.
        $this->assertSame([], $ask($holder, $this->company));
        $this->assertSame([], $ask($this->clerk, $this->other));

        // Whichever companies the page shows, and whoever's entity it is that claims one.
        $narrow = fn (array $given): array => array_column($this->actingAs($holder)
            ->getJson('/api/v1/legal/entities/duplicates?companies='.$this->other->id.'&'.http_build_query($given))->json('data.candidates'), 'id', 'kind');
        $this->assertSame(['entity' => $this->entity->id], $narrow(['name' => $this->entity->name]));
        $this->entityOf($this->other, ['name' => 'Somebody Else Altogether']);
        $this->assertSame([], $narrow(['name' => $this->other->name]));
    }

    #[Test]
    public function a_registered_companys_name_changes_by_a_decision_the_registrar_has_recorded(): void
    {
        $rename = fn (array $more): TestResponse => $this->change(['name' => 'Example Holding'] + $more);

        $rename([])->assertStatus(422)->assertJsonPath('problems', ['needs_a_reason_or_a_decision:name']);

        $act = $this->recordedAct($this->entity, GovernanceActKind::NAME_CHANGE, ['new_name' => 'Example Holding', 'previous_name' => 'Example Trading']);
        $rename(['caused_by_act_id' => $act->id])->assertStatus(422)->assertJsonPath('problems', ['no_authority_has_registered_it:caused_by_act_id']);
        $this->assertSame('Example Trading', $this->entity->refresh()->name);

        $this->proofOf($act);
        $this->change(['name' => 'Something Else', 'caused_by_act_id' => $act->id])
            ->assertStatus(422)->assertJsonPath('problems', ['not_what_was_decided:name']);
        $other = $this->recordedAct($this->entity, GovernanceActKind::DIVIDEND_DECLARATION, ['amount' => '1', 'currency' => 'AED']);
        $rename(['caused_by_act_id' => $other->id])->assertStatus(422)->assertJsonPath('problems', ['that_decision_cannot_cause_this:caused_by_act_id']);

        $rename(['caused_by_act_id' => $act->id, 'effective_on' => '2024-02-10'])->assertOk()
            ->assertJsonPath('data.name', 'Example Holding')
            // Changing the name does not lose the company behind it.
            ->assertJsonPath('data.source', 'odoo_linked')
            ->assertJsonPath('data.company_links.0.company_id', $this->company->id);

        // And the day before, it was still called what it was called.
        $this->actingIn($this->clerk);
        $then = RecordHistory::differencesOn($this->entity->refresh(), LegalEntityChange::IDENTITY, '2024-02-09');
        $this->assertSame(['name' => 'Example Trading'], $then);
        $this->assertSame([], RecordHistory::differencesOn($this->entity, LegalEntityChange::IDENTITY, '2024-02-10'));
    }

    #[Test]
    public function a_record_that_was_wrong_is_corrected_with_a_reason_and_was_wrong_on_every_day(): void
    {
        $this->change(['registration_number' => 'CR-1002', 'correction' => true])
            ->assertStatus(422)->assertJsonPath('problems', ['missing:reason']);
        $this->change(['registration_number' => 'CR-1002', 'correction' => true, 'reason' => 'Two digits were swapped.', 'effective_on' => '2024-05-01'])->assertOk();

        $this->actingIn($this->clerk);
        $this->assertSame([], RecordHistory::differencesOn($this->entity->refresh(), LegalEntityChange::IDENTITY, '2023-01-01'));
        $change = LegalEntityChange::query()->withoutLegalEntityScope()->sole();
        $this->assertSame(['corrected', ['registration_number' => 'CR-1001'], 'Two digits were swapped.'], [$change->action, $change->before, $change->source_note]);
    }

    #[Test]
    public function what_nobody_had_recorded_is_filled_in_without_asking_who_decided_it(): void
    {
        $place = $this->placeOnTheMap('AE');

        $this->change(['jurisdiction_id' => $place->id, 'formation_date' => '2019-03-01', 'short_name' => 'ET'])->assertOk()
            ->assertJsonPath('data.formation_date', '2019-03-01');

        $change = LegalEntityChange::query()->withoutLegalEntityScope()->sole();
        $this->assertSame('recorded', $change->action);
        $this->assertEqualsCanonicalizing(['jurisdiction_id', 'formation_date'], array_keys($change->after), 'our own short name is no part of its history');

        // Once it is there, a company is not formed on another day.
        $this->change(['formation_date' => '2020-03-01'])->assertStatus(422);
        $this->change(['country_code' => 'KW', 'correction' => true, 'reason' => 'x'])->assertStatus(422)
            ->assertJsonPath('problems', ['not_in_that_country:jurisdiction_id']);
    }

    #[Test]
    public function a_company_is_not_dissolved_or_formed_by_choosing_it_from_a_list(): void
    {
        $this->change(['status' => 'dormant'])->assertStatus(422)->assertJsonPath('problems', ['no_lifecycle_act_for_this_move:status']);
        $this->change(['status' => 'dissolved'])->assertStatus(422)
            ->assertJsonPath('problems', ['missing:dissolution_date', 'no_lifecycle_act_for_this_move:status']);

        $planned = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Not Yet Formed', 'kind' => LegalEntity::KIND_PLANNED]));
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($planned), ['kind' => LegalEntity::KIND_REGISTERED])
            ->assertStatus(422)->assertJsonPath('problems', ['no_incorporation_act:kind']);
        $this->assertContains(
            'a_registered_company_is_not_planned_again:kind',
            $this->change(['kind' => LegalEntity::KIND_PLANNED])->assertStatus(422)->json('problems'),
        );

        // A name nobody has registered yet is still being chosen.
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($planned), ['name' => 'Another Working Name'])->assertOk();
    }

    #[Test]
    public function the_standing_a_company_had_on_a_past_day_is_read_from_its_changes(): void
    {
        $moves = [['active', 'dormant', '2024-03-01'], ['dormant', 'active', '2024-09-01']];
        $acts = [];

        foreach ($moves as [$from, $to, $on]) {
            $act = $this->recordedAct($this->entity, GovernanceActKind::LIFECYCLE_TRANSITION, ['from_status' => $from, 'to_status' => $to], ['decided_on' => $on]);
            $this->change(['status' => $to, 'effective_on' => $on, 'caused_by_act_id' => $act->id])->assertOk();
            $acts[] = (int) $act->id;
        }

        // Both were entered today, and each day is answered as it stood.
        $stood = fn (string $day): string => $this->actingAs($this->clerk)
            ->getJson($this->entityUrl($this->entity, 'twin', 'as_of='.$day))->assertOk()->json('data.entity.status');
        $this->assertSame(['active', 'dormant', 'dormant', 'active'], array_map($stood, ['2024-02-29', '2024-03-01', '2024-08-31', '2024-09-01']));

        // Each is a row of its own: from what to what, since when, who wrote it down, and by which decision.
        $rows = LegalEntityChange::query()->withoutLegalEntityScope()->orderBy('id')->get()
            ->map(static fn (LegalEntityChange $row): array => [$row->before, $row->after, $row->effective_on->toDateString(), $row->recorded_by, $row->caused_by_act_id])->all();
        $this->assertSame(
            array_map(fn (array $move, int $act): array => [['status' => $move[0]], ['status' => $move[1]], $move[2], $this->clerk->id, $act], $moves, $acts),
            $rows,
        );
    }

    #[Test]
    public function somebody_elses_company_does_not_exist_for_them(): void
    {
        $theirs = $this->entityOf($this->other, ['name' => 'Out Of Reach']);

        $this->actingAs($this->clerk)->patchJson($this->entityUrl($theirs), ['name' => 'Taken', 'correction' => true, 'reason' => 'x'])->assertNotFound();
        $this->actingAs($this->clerk)->getJson($this->entityUrl($theirs, 'changes'))->assertNotFound();
        $this->assertSame('Out Of Reach', $theirs->refresh()->name);
    }

    #[Test]
    public function every_reason_a_write_can_be_refused_for_is_a_sentence_in_both_languages(): void
    {
        $codes = [];

        foreach ([...glob(app_path('Domain/Legal/Profile/*.php')) ?: [], app_path('Domain/Legal/LegalEntityDirectory.php'), app_path('Domain/Legal/FactField.php')] as $file) {
            // A problem is written as its code, a colon and the field it is about.
            preg_match_all("/'([a-z][a-z_]+):(?:[a-z_]+)?'/", (string) file_get_contents($file), $found);
            $codes = [...$codes, ...$found[1]];
        }

        // And what a company still needs before it exists or changes state, which the registry of
        // decisions answers.
        preg_match_all("/'((?:the|no|a)_[a-z_]+)'/", (string) file_get_contents(app_path('Domain/Legal/Governance/GovernanceRegistry.php')), $found);
        $codes = [...$codes, ...array_filter($found[1], static fn (string $code): bool => str_contains($code, 'incorporation')
            || str_contains($code, 'lifecycle') || str_contains($code, 'dissolution') || $code === 'the_proof_was_withdrawn')];

        $codes = array_unique($codes);
        $this->assertGreaterThan(40, count($codes));

        foreach (['en', 'ar'] as $locale) {
            $words = trans('legal_entities.problems', [], $locale);
            $this->assertSame([], array_values(array_diff($codes, array_keys($words))), 'no words in '.$locale);
        }
    }

    private function entitiesUrl(): string
    {
        return '/api/v1/legal/entities?companies=all';
    }

    /** @param  array<string, mixed>  $body */
    private function change(array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), $body);
    }
}
