<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/** Who could bind a company on a day, what its capital was, and who may be told. */
final class AuthorityRegisterTest extends TestCase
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
    public function an_authority_stands_from_its_first_day_to_the_day_before_it_was_revoked(): void
    {
        $given = $this->signatory('Signatory One', '2024-01-10');
        $ended = $this->recordedAct($this->entity, GovernanceActKind::AUTHORITY_REVOCATION, ['what_was_revoked' => 'The mandate of January'], [
            'supersedes_act_id' => $given->id, 'operative_from' => '2024-06-15',
        ]);

        $this->assertSame(['not_yet'], $this->statesOn('2024-01-09'));
        $this->assertSame(['in_force'], $this->statesOn('2024-01-10'));
        $this->assertSame(['in_force'], $this->statesOn('2024-06-14'));
        $this->assertSame(['ended'], $this->statesOn('2024-06-15'));

        // It is gone from the answer to "who may sign" and not from the record.
        $row = $this->authorities('2024-07-01')[0];
        $this->assertSame(['Signatory One', '2024-01-10', '2024-06-14', $ended->id], [$row['holder'], $row['from'], $row['to'], $row['ended_by']['id']]);
        $this->assertSame(trans('legal_governance.endings.revoked', [], 'ar'), $row['ended_because']['text_ar']);

        // And whoever opens the decision that gave it is told there.
        $read = fn (LegalGovernanceAct $act): array => $this->getJson("/api/v1/legal/entities/{$this->entity->id}/governance-acts/{$act->id}")->assertOk()->json('data');
        $this->assertSame([$ended->id, null], [$read($given)['ended_by']['id'], $read($given)['superseded_by']]);
        $this->assertSame([null, $given->id], [$read($ended)['ended_by'], $read($ended)['supersedes']['id']]);
    }

    #[Test]
    public function it_ends_with_its_term_or_with_the_one_that_replaced_it_whichever_came_first(): void
    {
        $first = $this->signatory('Signatory One', '2024-01-01', ['operative_to' => '2024-12-31']);
        $this->assertSame(['in_force'], $this->statesOn('2024-12-31'));
        $this->assertSame('term', $this->endingOn('2025-01-01', $first));

        $second = $this->signatory('Signatory Two', '2024-09-01', ['supersedes_act_id' => $first->id]);
        $this->assertSame([[$first->id, 'ended'], [$second->id, 'in_force']], $this->idsAndStatesOn('2024-09-01'));
        $this->assertSame('replaced', $this->endingOn('2024-09-01', $first));

        // One that came after the term had run ended nothing.
        $third = $this->signatory('Signatory Three', '2025-03-01', ['operative_to' => '2025-06-30']);
        $this->signatory('Signatory Four', '2025-08-01', ['supersedes_act_id' => $third->id]);
        $this->assertSame('term', $this->endingOn('2025-09-01', $third));
    }

    /** A draft gives nobody anything, one taken back never did, and a mandate with no first day answers for no day. */
    #[Test]
    public function what_is_not_on_record_gives_nobody_authority(): void
    {
        $this->signatory('Nobody Yet', '2024-01-01', drafted: true);
        $this->assertSame([], $this->authorities('2024-06-01'));

        $this->recordedAct($this->entity, GovernanceActKind::DELEGATION_OF_AUTHORITY, ['scope' => 'Banking', 'delegate' => 'Delegate One'], [
            'decided_on' => null, 'decided_on_is_unknown' => true,
        ]);
        $this->assertSame(['undated'], $this->statesOn('2024-06-01'));

        $elsewhere = $this->entityOf($this->other, ['name' => 'Somebody Else']);
        $this->recordedAct($elsewhere, GovernanceActKind::SIGNATORY_AUTHORITY, ['scope' => 'Banking', 'signatory' => 'Signatory Nine'], ['operative_from' => '2024-01-01']);
        $this->assertCount(1, $this->authorities('2024-06-01'));
        $this->actingAs($this->clerk)->getJson($this->entityUrl($elsewhere, 'authorities'))->assertNotFound();
    }

    #[Test]
    public function a_limit_is_exact_and_says_in_which_currency(): void
    {
        $this->signatory('Signatory One', '2024-01-01', particulars: [
            'signs' => 'jointly', 'jointly_with' => 'Signatory Two', 'limit_amount' => '250000.125', 'limit_currency' => 'KWD',
            'specimen_reference' => 'Safe 3, folder 12', 'role' => 'General manager',
        ]);

        $row = $this->authorities('2024-06-01')[0];

        $this->assertSame(['amount' => '250000.125', 'currency' => 'KWD'], $row['limit']);
        $this->assertSame(['name' => 'Together with somebody else', 'name_ar' => 'بالاشتراك مع غيره'], $row['signs_name']);
        $this->assertSame(['jointly', 'Signatory Two', 'Safe 3, folder 12', 'General manager'], [$row['signs'], $row['jointly_with'], $row['specimen_reference'], $row['role']]);
    }

    #[Test]
    public function a_reader_who_may_not_read_names_is_told_that_somebody_can_sign_and_not_who(): void
    {
        $this->signatory('Signatory One', '2024-01-01', particulars: [
            'limit_amount' => '250000', 'limit_currency' => 'AED', 'specimen_reference' => 'Safe 3, folder 12',
        ]);
        $this->clerk = $this->readerOf($this->company);

        $response = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'authorities', 'as_of=2024-06-01'))->assertOk();
        $row = $response->json('data.0');

        $this->assertSame([true, 'in_force', '2024-01-01'], [$row['masked'], $row['state'], $row['from']]);
        $this->assertSame([null, null, null, null, null], [$row['holder'], $row['scope'], $row['limit'], $row['specimen_reference'], $row['delegator']]);

        foreach (['Signatory One', '250000', 'Safe 3', 'Example decision'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $response->getContent());
        }
    }

    /** Authority in law is one thing and a permission on this platform another. */
    #[Test]
    public function being_named_in_a_mandate_opens_nothing_here(): void
    {
        $named = $this->readerOf($this->company);

        $this->recordedAct($this->entity, GovernanceActKind::DELEGATION_OF_AUTHORITY, ['scope' => 'Everything', 'delegate' => $named->name], [
            'operative_from' => '2024-01-01',
        ]);

        $this->assertFalse($named->fresh()->hasPermission(Permissions::LEGAL_MANAGE_ENTITIES));
        $this->actingAs($named->fresh())->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::MARKET, 'value' => ['country' => 'AE'], 'effective_from' => '2024-01-01',
        ])->assertForbidden();
    }

    #[Test]
    public function capital_is_read_as_of_a_day_class_by_class_and_every_change_says_by_how_much(): void
    {
        $capital = fn (string $amount, string $from, array $more = []): array => $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::SHARE_CAPITAL, 'value' => ['amount' => $amount, 'currency' => 'AED'] + $more, 'effective_from' => $from,
            'caused_by_act_id' => $this->recordedAct($this->entity, GovernanceActKind::CAPITAL_CHANGE, ['direction' => 'increase', 'currency' => 'AED'])->id,
        ])->assertCreated()->json('data');

        $capital('100000.10', '2023-01-01', ['class' => 'Ordinary']);
        $capital('150000.30', '2024-03-01', ['class' => 'Ordinary']);
        $capital('149999.99', '2024-09-01', ['class' => 'Ordinary']);
        $capital('5000', '2024-05-01', ['class' => 'Preference']);

        $read = fn (string $on): array => $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'capital', 'as_of='.$on))->assertOk()->json('data');
        $amounts = static fn (array $answer): array => array_map(static fn (array $class): array => [$class['class'], $class['record']['value']['amount'] ?? null], $answer['classes']);

        $this->assertSame([['Ordinary', '100000.10'], ['Preference', null]], $amounts($read('2024-02-29')));
        $this->assertSame([['Ordinary', '150000.30'], ['Preference', '5000']], $amounts($read('2024-06-01')));
        $this->assertSame('unknown', $read('2022-12-31')['state']);

        $this->assertSame(
            [['reduction', '0.31'], ['first', null], ['increase', '50000.2'], ['first', null]],
            array_map(static fn (array $row): array => [$row['move']['key'], $row['move']['by']], $read('2024-10-01')['history']),
        );

        // With the holdings beside it a capital figure says what each part is worth.
        $this->clerk = $this->readerOf($this->company);
        $masked = $read('2024-06-01');
        $this->assertSame(['withheld', true, null, null], [$masked['state'], $masked['withheld'], $masked['classes'][0]['class'], $masked['history'][0]['move']]);

        foreach (['100000.1', '150000.3', '149999.99', '5000', '0.31', 'Preference'] as $figure) {
            $this->assertStringNotContainsString($figure, (string) json_encode($masked));
        }
    }

    /** The refusal names what is missing, which is not a box of the form that recorded the capital. */
    #[Test]
    public function capital_waits_for_the_currency_the_company_keeps_its_books_in(): void
    {
        $this->entity->forceFill(['functional_currency' => null])->save();
        $record = fn (string $currency): TestResponse => $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::SHARE_CAPITAL, 'value' => ['amount' => '1000', 'currency' => $currency], 'effective_from' => '2024-01-01',
        ]);

        $record('AED')->assertStatus(422)->assertJsonPath('reasons.0.text', 'Record the currency of its books first. Its capital is held in that currency.');

        $this->entity->forceFill(['functional_currency' => 'AED'])->save();
        $record('KWD')->assertStatus(422)->assertJsonPath('problems', ['not_the_functional_currency:currency']);
        $record('AED')->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $more
     * @param  array<string, mixed>  $particulars
     */
    private function signatory(string $name, string $from, array $more = [], array $particulars = [], bool $drafted = false): LegalGovernanceAct
    {
        $particulars += ['scope' => 'Banking', 'signatory' => $name];
        $more += ['operative_from' => $from, 'decided_on' => $from];

        return $drafted
            ? LegalGovernanceAct::query()->withoutLegalEntityScope()->create($more + [
                'legal_entity_id' => $this->entity->id, 'kind' => GovernanceActKind::SIGNATORY_AUTHORITY, 'title' => 'Example draft',
                'particulars' => $particulars, 'decided_by_body' => 'board', 'record_state' => LegalGovernanceAct::DRAFTED,
                'content_digest' => str_repeat('0', 64), 'recorded_at' => now(),
            ])
            : $this->recordedAct($this->entity, GovernanceActKind::SIGNATORY_AUTHORITY, $particulars, $more);
    }

    /** @return list<array<string, mixed>> */
    private function authorities(string $on): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'authorities', 'as_of='.$on))->assertOk()->json('data');
    }

    /** @return list<string> */
    private function statesOn(string $on): array
    {
        return array_column($this->authorities($on), 'state');
    }

    /** @return list<array{0: int, 1: string}> */
    private function idsAndStatesOn(string $on): array
    {
        return array_map(static fn (array $row): array => [$row['act_id'], $row['state']], $this->authorities($on));
    }

    private function endingOn(string $on, LegalGovernanceAct $act): ?string
    {
        $row = collect($this->authorities($on))->firstWhere('act_id', $act->id);

        foreach (['term', 'revoked', 'replaced'] as $because) {
            if ($row['ended_because']['text'] === trans('legal_governance.endings.'.$because, [], 'en')) {
                return $because;
            }
        }

        return null;
    }
}
