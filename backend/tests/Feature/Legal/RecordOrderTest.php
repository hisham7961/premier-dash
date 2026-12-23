<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreesToTaxChanges;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Records are not entered in the order things happened. Whatever the order, each day has one answer.
 */
final class RecordOrderTest extends TestCase
{
    use AgreesToTaxChanges;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function an_earlier_state_entered_later_runs_until_the_next_one_began(): void
    {
        $this->staff(30, '2024-09-01');
        $this->staff(10, '2024-01-01');
        // And one between the two that were there already.
        $middle = (int) $this->staff(20, '2024-05-01');

        $this->assertSame(
            ['2023-12-31' => [], '2024-04-30' => [10], '2024-05-01' => [20], '2024-08-31' => [20], '2024-09-01' => [30], '2026-01-01' => [30]],
            $this->staffOn('2023-12-31', '2024-04-30', '2024-05-01', '2024-08-31', '2024-09-01', '2026-01-01'),
        );

        // Taken back, the one before it runs on to where it ran.
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts/'.$middle.'/withdraw'), ['reason' => 'It was another company'])->assertOk();
        $this->assertSame(['2024-08-31' => [10], '2024-09-01' => [30]], $this->staffOn('2024-08-31', '2024-09-01'));
        // Exactly one is the last word.
        $this->assertSame([30], LegalEntityFact::query()->withoutLegalEntityScope()->current()->get()->map(static fn (LegalEntityFact $row): int => $row->value['count'])->all());
    }

    #[Test]
    public function a_state_cannot_be_said_to_last_into_the_one_after_it(): void
    {
        $this->staff(30, '2024-09-01');

        $this->record(['count' => 10], '2024-01-01', ['effective_to' => '2024-09-01'])->assertUnprocessable()->assertJsonPath('problems', ['out_of_order:effective_to']);
        $this->record(['count' => 10], '2024-01-01', ['effective_to' => '2024-06-30'])->assertCreated();
        // The days in between are nobody's, and nobody is told they are.
        $this->assertSame(['2024-06-30' => [10], '2024-07-01' => [], '2024-09-01' => [30]], $this->staffOn('2024-06-30', '2024-07-01', '2024-09-01'));
    }

    /** Each place has a state of its own, so a later one in Kuwait ends nothing in the Emirates. */
    #[Test]
    public function only_a_state_of_the_same_thing_is_in_the_way(): void
    {
        $this->placeOnTheMap('AE');
        $this->placeOnTheMap('KW', 'KW');
        $this->record(['count' => 30, 'jurisdiction_code' => 'KW'], '2024-09-01')->assertCreated();
        $row = $this->record(['count' => 10, 'jurisdiction_code' => 'AE'], '2024-01-01')->assertCreated()->json('data');

        $this->assertNull($row['effective_to']);
    }

    /** What a company was called in between is asked of its past, and the past has one order. */
    #[Test]
    public function a_change_of_name_cannot_be_written_under_a_later_one(): void
    {
        $this->rename('Second Name', '2024-08-01')->assertOk();

        $this->rename('Third Name', '2024-05-20')->assertUnprocessable()->assertJsonPath('problems', ['dated_on_or_before_what_it_replaces:effective_on']);
        $this->assertSame('Second Name', $this->entity->refresh()->name);
        // Another particular of the same company has an order of its own.
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), [
            'functional_currency' => 'USD', 'effective_on' => '2024-05-20',
        ])->assertOk();
        $this->rename('Third Name', '2024-08-01')->assertOk();
    }

    #[Test]
    public function nor_can_a_change_of_a_place_or_of_a_registration(): void
    {
        $place = (int) $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'establishments'), [
            'kind' => 'branch', 'name' => 'Example Branch', 'country_code' => 'AE', 'opened_on' => '2024-01-01',
        ])->assertCreated()->json('data.id');
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'registrations'), [
            'kind' => 'vat', 'jurisdiction_id' => $this->placeOnTheMap('AE')->id, 'number' => 'EX-1', 'status' => 'active', 'registered_on' => '2024-01-01',
        ])->assertAccepted();
        $this->agreeToTheRegistration();
        $registration = (int) LegalEntityRegistration::query()->withoutLegalEntityScope()->sole()->id;

        foreach ([['establishments/'.$place, 'address'], ['registrations/'.$registration, 'number']] as [$path, $field]) {
            $change = fn (string $to, string $on, array $more = []): TestResponse => $this->actingAs($this->clerk)
                ->patchJson($this->entityUrl($this->entity, $path), [$field => $to, 'effective_on' => $on] + $more);
            // A registration for a tax is changed when a second person agrees, and keeps the same order.
            $written = fn (TestResponse $asked): TestResponse => $field === 'number'
                ? [$asked->assertAccepted(), $this->agreeToTheRegistration()][1]
                : $asked->assertOk();

            $written($change('First', '2024-02-01'));
            $written($change('Second', '2024-08-01'));
            $change('Third', '2024-05-20')->assertUnprocessable()->assertJsonPath('problems', ['dated_on_or_before_what_it_replaces:effective_on']);
            $written($change('Third', '2024-05-20', ['correction' => true, 'reason' => 'It was read off the wrong paper']));
        }
    }

    private function rename(string $to, string $on): TestResponse
    {
        $act = $this->recordedAct($this->entity, GovernanceActKind::NAME_CHANGE, ['new_name' => $to], ['decided_on' => '2024-01-05']);
        $this->proofOf($act, $on);

        return $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), ['name' => $to, 'effective_on' => $on, 'caused_by_act_id' => $act->id]);
    }

    private function staff(int $count, string $from): int
    {
        return (int) $this->record(['count' => $count], $from)->assertCreated()->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $more
     */
    private function record(array $value, string $from, array $more = []): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), $more + [
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => $value, 'effective_from' => $from,
        ]);
    }

    /** @return array<string, list<int>> what every row in force on each day says */
    private function staffOn(string ...$days): array
    {
        $said = [];

        foreach ($days as $day) {
            $said[$day] = array_map(
                static fn (array $row): int => $row['value']['count'],
                $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'facts', 'fact_key='.LegalFactKey::EMPLOYEE_COUNT.'&as_of='.$day))->assertOk()->json('data'),
            );
        }

        return $said;
    }
}
