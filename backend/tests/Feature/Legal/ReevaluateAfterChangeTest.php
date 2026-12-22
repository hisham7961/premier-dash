<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\Statement;
use App\Jobs\ReevaluateAfterChange;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * A change to what a company is has its duties worked out again, once, and says what caused it.
 */
final class ReevaluateAfterChangeTest extends TestCase
{
    use BuildsAnApprovedRule;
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
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->placeOnTheMap('AE')->id]);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function one_change_that_matters_asks_once_and_one_that_does_not_asks_for_nothing(): void
    {
        Queue::fake();

        $this->record(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7])->assertCreated();
        Queue::assertPushed(ReevaluateAfterChange::class, 1);

        // A replacement ends one row and writes another, and it is one thing that happened.
        $this->record(LegalFactKey::EMPLOYEE_COUNT, ['count' => 9], '2024-06-01')->assertCreated();
        Queue::assertPushed(ReevaluateAfterChange::class, 2);

        // A rule reads what somebody stated and what somebody checked alike, and none reads what we
        // call a company among ourselves.
        $fact = LegalEntityChange::query()->withoutLegalEntityScope()->latest('id')->firstOrFail()->subject_id;
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts/'.$fact.'/verify'))->assertOk();
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), ['short_name' => 'ET'])->assertOk();
        // And what was refused changed nothing.
        $this->record(LegalFactKey::EMPLOYEE_COUNT, ['count' => 'many'])->assertStatus(422);

        Queue::assertPushed(ReevaluateAfterChange::class, 2);
        Queue::assertPushed(ReevaluateAfterChange::class, fn (ReevaluateAfterChange $job): bool => LegalEntityChange::query()
            ->withoutLegalEntityScope()->findOrFail($job->changeId)->subject_key === LegalFactKey::EMPLOYEE_COUNT);
    }

    #[Test]
    public function a_planned_company_owes_nothing_so_nothing_is_worked_out(): void
    {
        Queue::fake();
        $planned = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Not Yet Formed', 'kind' => LegalEntity::KIND_PLANNED]));

        $this->actingAs($this->clerk)->postJson($this->entityUrl($planned, 'facts'), [
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => ['count' => 7], 'effective_from' => '2024-01-01',
        ])->assertCreated();

        Queue::assertNothingPushed();
        $this->assertFalse(LegalEntityChange::query()->withoutLegalEntityScope()->sole()->material);
    }

    #[Test]
    public function the_duty_follows_from_the_fact_and_the_change_says_what_came_of_it(): void
    {
        $this->rule();
        $bystander = $this->entityOf($this->other, ['name' => 'Somebody Else', 'jurisdiction_id' => $this->entity->jurisdiction_id]);
        $this->factOn($bystander, LegalFactKey::EMPLOYEE_COUNT, ['count' => 50]);

        $this->record(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7])->assertCreated();

        // Nobody is signed in to a worker, and it reached the one entity it was given.
        $duties = LegalObligation::query()->withoutLegalEntityScope()->get();
        $this->assertSame([$this->entity->id], $duties->pluck('legal_entity_id')->unique()->all());
        $this->assertSame(['yes'], $duties->pluck('applicability')->unique()->all());

        $change = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk()->json('data.0');
        $this->assertSame(['fact', LegalFactKey::EMPLOYEE_COUNT, 'recorded'], [$change['subject'], $change['subject_key'], $change['action']]);
        $this->assertSame($change['id'], $change['worked_out_again']['result']['because_of']);
        $this->assertSame($duties->count(), $change['worked_out_again']['result']['recorded']);
        $this->assertTrue($change['worked_out_again']['result']['complete']);
    }

    #[Test]
    public function running_it_again_changes_nothing(): void
    {
        $this->rule();
        $this->record(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7])->assertCreated();

        $change = LegalEntityChange::query()->withoutLegalEntityScope()->where('material', true)->sole();
        $before = [LegalObligation::query()->withoutLegalEntityScope()->orderBy('id')->get()->toArray(), $change->getAttributes()];

        app()->call([new ReevaluateAfterChange((int) $this->entity->id, (int) $change->id), 'handle']);

        $this->assertSame($before, [LegalObligation::query()->withoutLegalEntityScope()->orderBy('id')->get()->toArray(), $change->refresh()->getAttributes()]);
        $this->assertFalse(app(LegalEntityContext::class)->isUnscoped(), 'the scope was left open behind it');
    }

    #[Test]
    public function a_change_that_was_rolled_back_asks_for_nothing(): void
    {
        $this->actingIn($this->clerk);
        $ran = 0;
        Event::listen(JobProcessing::class, static function () use (&$ran): void {
            $ran++;
        });

        try {
            DB::transaction(function (): void {
                app(FactRegister::class)->record(
                    (int) $this->entity->id, LegalFactKey::EMPLOYEE_COUNT, ['count' => 7], new Statement('2024-01-01'), $this->clerk,
                );

                throw new RuntimeException('something later in the same request failed');
            });
        } catch (RuntimeException) {
            // Expected: the write and its question go together.
        }

        $this->assertSame([0, 0], [$ran, LegalEntityChange::query()->withoutLegalEntityScope()->count()]);

        // The same write, kept: the question goes out once the write is there to be read.
        app(FactRegister::class)->record(
            (int) $this->entity->id, LegalFactKey::EMPLOYEE_COUNT, ['count' => 7], new Statement('2024-01-01'), $this->clerk,
        );
        $this->assertSame(1, $ran);
    }

    private function rule(): void
    {
        $this->approvedRule(
            $this->placeOnTheMap('AE'), 'filing_requirement', ['form' => 'EX-1', 'frequency' => 'quarter'],
            expression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 5]],
            inputs: ['staff' => ['type' => 'integer', 'source' => 'fact', 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        );
        app(LegalEntityContext::class)->resolve(null);
    }

    /** @param  array<string, mixed>  $value */
    private function record(string $key, array $value, string $from = '2024-01-01'): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => $key, 'value' => $value, 'effective_from' => $from,
        ]);
    }
}
