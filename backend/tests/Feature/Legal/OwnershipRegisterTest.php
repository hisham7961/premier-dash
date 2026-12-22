<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Who holds a company on a day: exact, class by class, and honest about what nobody has said.
 *
 * The register is the most disclosive thing an entity holds and the one a wrong figure in does the
 * most harm, so these go at its edges: the day before a holding begins, the day after it ends, a
 * hundred reached exactly, and a row that was wrong from the start.
 */
final class OwnershipRegisterTest extends TestCase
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
        $this->entity = $this->entityOf($this->company);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_day_in_march_is_answered_with_marchs_holders_though_they_were_entered_in_december(): void
    {
        $first = $this->hold('First Holder', '100', '2024-01-01')->assertCreated()->json('data.id');
        $this->hold('Second Holder', '100', '2024-07-01', ['supersedes' => $first])->assertCreated();

        // Every row was recorded today. What decides is the day each was true.
        $this->assertSame([], $this->holdersOn('2023-12-31'));
        $this->assertSame(['First Holder' => '100'], $this->holdersOn('2024-01-01'));
        $this->assertSame(['First Holder' => '100'], $this->holdersOn('2024-06-30'));
        $this->assertSame(['Second Holder' => '100'], $this->holdersOn('2024-07-01'));

        $this->assertSame('unknown', $this->ownershipOn('2023-12-31')->json('data.state'));
        $this->assertSame('complete', $this->ownershipOn('2024-06-30')->json('data.state'));
    }

    #[Test]
    public function holdings_past_one_hundred_on_any_day_are_refused_with_the_total_and_the_limit(): void
    {
        $this->hold('First Holder', '60', '2024-01-01')->assertCreated();
        // Begins later than the day the next one is written for. Asked only of its first day, that
        // one would fit.
        $this->hold('Second Holder', '30', '2024-06-01')->assertCreated();

        $this->hold('Third Holder', '10.01', '2024-02-01')
            ->assertStatus(422)
            ->assertJsonPath('problems', ['over_one_hundred:percentage'])
            ->assertJsonPath('ownership', ['class' => null, 'on' => '2024-06-01', 'total' => '100.01', 'limit' => '100']);

        // The same holding, ended the day before the total would pass, does fit.
        $this->hold('Third Holder', '10.01', '2024-02-01', ['effective_to' => '2024-05-31'])->assertCreated();
        // And so does one that lands on the hundred exactly.
        $this->hold('Fourth Holder', '10', '2024-06-01')->assertCreated();

        $this->assertSame('100', $this->ownershipOn('2024-06-01')->json('data.classes.0.total'));
        $this->assertSame('70.01', $this->ownershipOn('2024-05-31')->json('data.classes.0.total'));
        $this->assertSame(4, LegalEntityFact::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function each_class_is_its_own_hundred(): void
    {
        $this->hold('First Holder', '80', '2024-01-01', value: ['share_class' => 'A'])->assertCreated();
        $this->hold('Second Holder', '90', '2024-01-01', value: ['share_class' => 'B'])->assertCreated();
        // The same class however it was typed.
        $this->hold('Third Holder', '21', '2024-01-01', value: ['share_class' => ' a '])
            ->assertStatus(422)->assertJsonPath('ownership.total', '101');

        $classes = collect($this->ownershipOn('2024-01-01')->json('data.classes'))->keyBy('class');

        $this->assertSame(['A', 'B'], $classes->keys()->all());
        $this->assertSame('20', $classes['A']['unknown']);
        $this->assertSame('10', $classes['B']['unknown']);
        // One figure for two wholes would be neither of them.
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity))
            ->assertJsonPath('data.shareholding.total', null)
            ->assertJsonPath('data.shareholding.problem', 'under_one_hundred');
    }

    #[Test]
    public function percentages_are_added_exactly(): void
    {
        foreach (['33.333333', '33.333333', '33.333334'] as $i => $percentage) {
            $this->hold('Holder '.$i, $percentage, '2024-01-01')->assertCreated();
        }

        $this->assertSame('100', $this->ownershipOn('2024-01-01')->json('data.classes.0.total'));
        $this->assertSame('complete', $this->ownershipOn('2024-01-01')->json('data.state'));

        // The smallest part there is, over a full hundred.
        $this->hold('One More', '0.000001', '2024-01-01')->assertStatus(422)->assertJsonPath('ownership.total', '100.000001');
        $this->hold('One More', '0.0000001', '2024-01-01')->assertStatus(422)->assertJsonPath('problems', ['too_precise:percentage']);
    }

    #[Test]
    public function what_nobody_has_said_is_unknown_and_not_nought(): void
    {
        $this->hold('First Holder', '40', '2024-01-01')->assertCreated();

        $this->ownershipOn('2024-01-01')
            ->assertJsonPath('data.state', 'incomplete')
            ->assertJsonPath('data.classes.0.total', '40')
            ->assertJsonPath('data.classes.0.unknown', '60')
            ->assertJsonPath('data.beneficial_owners.state', 'unknown');
    }

    #[Test]
    public function an_entry_that_was_wrong_from_its_first_day_is_corrected_and_answers_for_no_day(): void
    {
        $wrong = $this->hold('Misspelt Holder', '100', '2024-01-01')->assertCreated()->json('data.id');

        // Following it on its own first day would mean it was true until the day before it began.
        $this->hold('Right Holder', '100', '2024-01-01', ['supersedes' => $wrong])
            ->assertStatus(422)->assertJsonPath('problems', ['dated_on_or_before_what_it_replaces:effective_from']);
        $this->hold('Right Holder', '100', '2024-01-01', ['supersedes' => $wrong, 'correction' => true])
            ->assertStatus(422)->assertJsonPath('problems', ['missing:reason']);

        $this->hold('Right Holder', '100', '2024-01-01', [
            'supersedes' => $wrong, 'correction' => true, 'reason' => 'The register was read wrongly.',
        ])->assertCreated();

        $this->assertSame(['Right Holder' => '100'], $this->holdersOn('2024-01-01'));

        $row = LegalEntityFact::query()->withoutLegalEntityScope()->findOrFail($wrong);
        $this->assertNotNull($row->withdrawn_at);
        $this->assertSame('Misspelt Holder', $row->value['name'], 'the wrong row is kept as it was written');
        $this->assertSame('The register was read wrongly.', $row->closing_note);
    }

    #[Test]
    public function correcting_a_holding_that_was_since_replaced_leaves_what_followed_it_alone(): void
    {
        $first = $this->hold('First Holder', '100', '2024-01-01')->json('data.id');
        $wrong = $this->hold('Misspelt Holder', '100', '2024-04-01', ['supersedes' => $first])->json('data.id');
        $this->hold('Third Holder', '100', '2024-09-01', ['supersedes' => $wrong])->assertCreated();

        // It turns out the middle one also began a month earlier than was written.
        $this->hold('Right Holder', '100', '2024-03-01', [
            'supersedes' => $wrong, 'correction' => true, 'reason' => 'Name and day misread.',
        ])->assertCreated();

        $this->assertSame(['First Holder' => '100'], $this->holdersOn('2024-02-29'));
        $this->assertSame(['Right Holder' => '100'], $this->holdersOn('2024-03-01'));
        $this->assertSame(['Right Holder' => '100'], $this->holdersOn('2024-08-31'));
        $this->assertSame(['Third Holder' => '100'], $this->holdersOn('2024-09-01'));
    }

    #[Test]
    public function taking_back_a_holding_puts_back_the_one_it_replaced(): void
    {
        $first = $this->hold('First Holder', '100', '2024-01-01')->json('data.id');
        $mistake = $this->hold('Never A Holder', '100', '2024-04-01', ['supersedes' => $first])->json('data.id');

        $this->act('facts/'.$mistake.'/withdraw', [])->assertStatus(422)->assertJsonPath('problems', ['missing:reason']);
        $this->act('facts/'.$mistake.'/withdraw', ['reason' => 'Entered against the wrong company.'])
            ->assertOk()->assertJsonPath('data.state', 'withdrawn');

        $this->assertSame(['First Holder' => '100'], $this->holdersOn('2024-05-01'));
        $this->assertSame(['First Holder' => '100'], $this->holdersOn(now()->toDateString()));
        $this->act('facts/'.$mistake.'/withdraw', ['reason' => 'Again.'])->assertStatus(422)
            ->assertJsonPath('problems', ['already_withdrawn:fact']);
    }

    #[Test]
    public function a_holding_can_end_with_nobody_following_and_the_gap_is_unknown(): void
    {
        $holding = $this->hold('First Holder', '100', '2024-01-01')->json('data.id');

        $this->act('facts/'.$holding.'/end', ['effective_to' => '2023-12-31'])->assertStatus(422)
            ->assertJsonPath('problems', ['out_of_order:effective_to']);
        $this->act('facts/'.$holding.'/end', ['effective_to' => '2024-06-30', 'note' => 'Left the register.'])->assertOk();

        $this->assertSame(['First Holder' => '100'], $this->holdersOn('2024-06-30'));
        $this->assertSame([], $this->holdersOn('2024-07-01'));
        $this->assertSame('unknown', $this->ownershipOn('2024-07-01')->json('data.state'));
    }

    #[Test]
    public function a_corporate_holder_is_followed_to_whoever_is_behind_it(): void
    {
        $parent = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Holding']));
        $top = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Top']));
        $this->factOn($parent, LegalFactKey::SHAREHOLDER, ['name' => 'Example Top', 'percentage' => '33.33', 'holder_entity_id' => $top->id]);
        $this->factOn($parent, LegalFactKey::SHAREHOLDER, ['name' => 'A Person', 'percentage' => '66.67']);
        $this->factOn($top, LegalFactKey::SHAREHOLDER, ['name' => 'Another Person', 'percentage' => '12.5']);

        $this->hold('Example Holding', '60', '2024-01-01', value: ['holder_entity_id' => $parent->id])->assertCreated();
        $this->hold('A Founder', '40', '2024-01-01')->assertCreated();

        $chain = collect($this->ownershipOn('2024-01-01')->json('data.chain'))
            ->mapWithKeys(static fn (array $end): array => [$end['holder']['value']['name'] => [$end['percentage'], $end['ends']]]);

        // 60% of 33.33% of 12.5%, and nothing rounded on the way.
        $this->assertSame(['2.49975', 'here'], $chain['Another Person']);
        $this->assertSame(['40.002', 'here'], $chain['A Person']);
        $this->assertSame(['40', 'here'], $chain['A Founder']);
    }

    #[Test]
    public function a_chain_stops_at_a_company_the_reader_may_not_open_and_at_a_circle(): void
    {
        $private = $this->entityOf($this->other, ['name' => 'Somebody Elses Holding']);
        $this->factOn($private, LegalFactKey::SHAREHOLDER, ['name' => 'A Name Out Of Reach', 'percentage' => '100']);
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'A Holding Company', 'percentage' => '50', 'holder_entity_id' => $private->id]);

        $round = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Round']));
        $this->factOn($round, LegalFactKey::SHAREHOLDER, ['name' => 'Example Trading', 'percentage' => '100', 'holder_entity_id' => $this->entity->id]);
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Example Round', 'percentage' => '50', 'holder_entity_id' => $round->id]);

        $body = $this->ownershipOn('2024-01-01');

        $this->assertEqualsCanonicalizing(['out_of_view', 'in_a_circle'], array_column($body->json('data.chain'), 'ends'));
        $this->assertStringNotContainsString('A Name Out Of Reach', $body->getContent());
        // The link itself says there is a company and not which.
        $this->assertTrue($body->json('data.classes.0.holders.0.names.holder_entity_id.withheld'));
        $this->assertStringNotContainsString('Somebody Elses Holding', $body->getContent());

        // And nobody writes a link to one they cannot open.
        $this->hold('A Holding Company', '1', '2024-01-01', value: ['holder_entity_id' => $private->id])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:holder_entity_id']);
        $this->hold('Itself', '1', '2024-01-01', value: ['holder_entity_id' => $this->entity->id])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:holder_entity_id']);
    }

    #[Test]
    public function a_reader_without_the_names_learns_that_there_are_holders_and_nothing_they_could_work_out(): void
    {
        $this->hold('A Protected Name', '61.5', '2024-01-01', ['source_note' => 'Read from A Protected Name'])->assertCreated();
        $this->factOn($this->entity, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, ['name' => 'Another Protected Name', 'percentage' => '61.5', 'nationality' => 'KW']);

        $reader = $this->readerOf($this->company);

        foreach (['', 'facts', 'ownership'] as $path) {
            $body = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, $path, $path === 'facts' ? 'history=1' : ''))->assertOk()->getContent();

            foreach (['Protected Name', '61.5', '38.5', 'KW', 'incomplete', 'under_one_hundred'] as $told) {
                $this->assertStringNotContainsString($told, $body, $path.' tells a reader '.$told);
            }
        }

        $body = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'ownership'))
            ->assertJsonPath('data.withheld', true)
            ->assertJsonPath('data.chain', null)
            ->assertJsonPath('data.classes.0.total', null)
            ->assertJsonPath('data.classes.0.unknown', null);

        // The same keys, so the row is there to be asked about.
        $this->assertSame(
            ['name' => LegalFactKey::MASK, 'percentage' => LegalFactKey::MASK],
            $body->json('data.classes.0.holders.0.value'),
        );
        $this->assertSame(
            ['name', 'percentage', 'nationality'],
            array_keys($body->json('data.beneficial_owners.owners.0.value')),
        );
    }

    #[Test]
    public function a_writer_who_may_not_read_the_holdings_is_not_told_what_they_come_to(): void
    {
        $this->hold('A Protected Name', '61.5', '2024-01-01')->assertCreated();

        $writer = $this->granted(['legal.view', 'legal.manage_entities'], $this->company);
        $body = $this->actingAs($writer)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::SHAREHOLDER, 'value' => ['name' => 'One More', 'percentage' => '50'], 'effective_from' => '2024-01-01',
        ])->assertStatus(422)->assertJsonPath('ownership', ['withheld' => true]);

        $this->assertStringNotContainsString('111.5', $body->getContent());
    }

    #[Test]
    public function the_audit_log_and_the_change_log_say_who_recorded_a_holding_and_never_whose_it_is(): void
    {
        $id = $this->hold('A Protected Name', '61.5', '2024-01-01', ['source_note' => 'Read off a certificate'])->json('data.id');
        $this->act('facts/'.$id.'/verify', [])->assertOk()->assertJsonPath('data.verified_by', $this->clerk->name);

        $written = AuditLog::query()->get()->map(static fn (AuditLog $row): string => json_encode($row->getAttributes()) ?: '')->implode("\n");
        $changes = LegalEntityChange::query()->withoutLegalEntityScope()->get();

        $this->assertStringContainsString('legal.fact.recorded', $written);

        foreach (['A Protected Name', '61.5', 'Read off a certificate'] as $private) {
            $this->assertStringNotContainsString($private, $written);
        }

        $this->assertSame(['recorded', 'verified'], $changes->pluck('action')->all());
        $this->assertSame([null, null], $changes->pluck('after')->all());
    }

    #[Test]
    public function somebody_elses_register_is_not_found_however_it_is_asked_for(): void
    {
        $theirs = $this->entityOf($this->other, ['name' => 'Not Theirs To Open']);
        $holding = $this->factOn($theirs, LegalFactKey::SHAREHOLDER, ['name' => 'A Name Out Of Reach', 'percentage' => '100']);

        foreach (['facts', 'ownership', 'establishments', 'registrations'] as $path) {
            $this->actingAs($this->clerk)->getJson($this->entityUrl($theirs, $path))->assertNotFound();
        }

        // Through their own entity, by the id of a fact that belongs to the other.
        foreach (['end' => [], 'withdraw' => ['reason' => 'x'], 'verify' => []] as $verb => $body) {
            $this->act('facts/'.$holding->id.'/'.$verb, $body)->assertNotFound();
            $this->actingAs($this->clerk)->postJson($this->entityUrl($theirs, 'facts/'.$holding->id.'/'.$verb), $body)->assertNotFound();
        }

        $this->hold('Mine', '1', '2024-01-01', ['supersedes' => $holding->id])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:supersedes']);
        $this->assertNull($holding->refresh()->superseded_by_id);
        $this->assertNull($holding->withdrawn_at);
    }

    #[Test]
    public function rows_recorded_before_the_check_that_pass_the_hundred_are_shown_as_they_are(): void
    {
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'First Holder', 'percentage' => 60]);
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Second Holder', 'percentage' => 60]);
        $this->actingIn($this->clerk);

        $register = OwnershipRegister::on((int) $this->entity->id, '2024-01-01');

        $this->assertSame('over_one_hundred', $register['state']);
        $this->assertSame('120', $register['classes'][0]['total']);
        $this->assertNull($register['classes'][0]['unknown']);
    }

    /** @param  array<string, mixed>  $more */
    private function hold(string $name, string $percentage, string $from, array $more = [], array $value = []): TestResponse
    {
        return $this->act('facts', $more + [
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => $name, 'percentage' => $percentage] + $value,
            'effective_from' => $from,
        ]);
    }

    /** @param  array<string, mixed>  $body */
    private function act(string $path, array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, $path), $body);
    }

    private function ownershipOn(string $date): TestResponse
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'ownership', 'as_of='.$date))->assertOk();
    }

    /** @return array<string, string> */
    private function holdersOn(string $date): array
    {
        return collect($this->ownershipOn($date)->json('data.classes'))
            ->flatMap(static fn (array $class): array => $class['holders'])
            ->mapWithKeys(static fn (array $row): array => [$row['value']['name'] => $row['value']['percentage']])
            ->all();
    }
}
