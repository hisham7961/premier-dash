<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Scoring;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\StrategyScoreModel;
use App\Models\StrategyScoreProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

final class ChangeOfWeightsTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const NEW = ['weights' => ['trust' => '70', 'reach' => '30'], 'least_coverage' => '60', 'because' => 'Trust decides in this trade'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_ADMINISTER]);
        app(ScoreModels::class)->register(new ScoreModel('brand.health', ['reach' => '60', 'trust' => '40'], '50', 'strategy_core.score'));
    }

    #[Test]
    public function weights_that_were_proposed_hold_from_the_moment_somebody_approves_them(): void
    {
        $proposed = $this->propose()->assertCreated()->json('data');
        $this->assertSame(1, $this->version());
        $this->assertCount(3, $proposed['changes']);

        $request = Approval::query()->findOrFail($proposed['approval_id']);
        $this->assertSame([], $this->answered($request));

        $this->assertSame(2, $this->version());
        $kept = $this->unattended($this->ours, fn () => StrategyScoreModel::query()->sole());
        $this->assertSame([(int) $request->id, 'Trust decides in this trade', (int) $this->insider->id], [(int) $kept->approval_id, $kept->because, (int) $kept->changed_by]);

        $told = $this->callAs($this->insider, 'GET', $this->at($this->ours))->assertOk();
        // Every part of the center adds scores of its own, so this one is found by its name.
        $at = 'data.'.array_search('brand.health', array_column($told->json('data'), 'key'), true);
        $told
            ->assertJsonPath($at.'.parts.0.key', 'reach')->assertJsonPath($at.'.parts.0.weight', '30')->assertJsonPath($at.'.version', 2)
            ->assertJsonPath($at.'.history.0.because', 'Trust decides in this trade')->assertJsonPath($at.'.proposal', null);

        // For the other companies nothing changed.
        $this->assertSame(1, $this->unattended($this->theirs, fn () => app(ScoreDesk::class)->inForce('brand.health', $this->theirs))[1]);
    }

    #[Test]
    public function a_new_proposal_takes_the_place_of_one_that_waits_and_a_refused_one_changes_nothing(): void
    {
        $first = Approval::query()->findOrFail($this->propose()->json('data.approval_id'));
        $second = Approval::query()->findOrFail($this->propose(['least_coverage' => '70'] + self::NEW)->assertCreated()->json('data.approval_id'));

        $this->assertContains('not_pending', $this->answered($first->refresh()));
        [, $problems] = $this->readingAs($this->insider, fn (): array => app(ApprovalGate::class)->reject((int) $second->id, $this->insider, (string) $second->payload_digest));
        $this->assertSame([], $problems);

        $this->assertSame(1, $this->version());
        $this->assertSame(['withdrawn', 'refused'], $this->unattended($this->ours, fn () => StrategyScoreProposal::query()->orderBy('id')->pluck('state')->all()));
    }

    /** One person decides alone, as an owner does, unless the business asked for two. */
    #[Test]
    public function where_the_business_wants_two_people_whoever_proposed_them_does_not_approve_them(): void
    {
        $request = Approval::query()->findOrFail($this->propose()->json('data.approval_id'));
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::STRATEGY_SCORE_MODEL_CHANGE], 'legal');

        $this->assertContains('you_prepared_it', $this->answered($request));
        $this->assertSame([], $this->answered($request, $this->owner));
        $this->assertSame(2, $this->version());
    }

    #[Test]
    public function weights_that_were_changed_in_the_meantime_are_not_overwritten_by_an_older_request(): void
    {
        $request = Approval::query()->findOrFail($this->propose()->json('data.approval_id'));
        $this->unattended($this->ours, fn () => StrategyScoreModel::query()->create([
            'legal_entity_id' => $this->ours->id, 'model' => 'brand.health', 'version' => 2, 'weights' => ['reach' => '1', 'trust' => '1'],
            'least_coverage' => '50', 'because' => 'Another way', 'changed_by' => $this->owner->id,
        ]));

        $this->assertContains('other_weights_hold', $this->answered($request));
        $this->assertSame(2, $this->version());
    }

    #[Test]
    public function what_makes_no_sense_or_changes_nothing_is_refused_with_the_reason(): void
    {
        $wrong = [
            'nothing_changes' => ['weights' => ['reach' => '60.0', 'trust' => '40'], 'least_coverage' => '50'],
            'every_part_a_weight' => ['weights' => ['reach' => '60']],
            'weight_out_of_range' => ['weights' => ['reach' => '0', 'trust' => '40']],
            'coverage_out_of_range' => ['least_coverage' => '101'],
        ];

        foreach ($wrong as $why => $sent) {
            $this->propose($sent + self::NEW)->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        $this->assertSame(0, Approval::query()->count());
    }

    #[Test]
    public function it_takes_the_permission_and_the_company_and_a_score_there_is_none_of_is_not_there(): void
    {
        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->callAs($reader, 'GET', $this->at($this->ours))->assertOk();
        $this->callAs($reader, 'POST', $this->at($this->ours).'/brand.health/proposals', self::NEW)->assertForbidden();

        $this->callAs($this->insider, 'GET', $this->at($this->theirs))->assertNotFound();
        $this->callAs($this->insider, 'POST', $this->at($this->theirs).'/brand.health/proposals', self::NEW)->assertNotFound();
        $this->callAs($this->insider, 'POST', $this->at($this->ours).'/nobody.knows/proposals', [])->assertNotFound();
    }

    /** @param  array<string, mixed>  $sent */
    private function propose(array $sent = self::NEW): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->at($this->ours).'/brand.health/proposals', $sent);
    }

    private function at(LegalEntity $company): string
    {
        return '/api/v1/strategy/companies/'.$company->id.'/score-models';
    }

    private function version(): int
    {
        return $this->unattended($this->ours, fn () => app(ScoreDesk::class)->inForce('brand.health', $this->ours))[1];
    }

    /** @return list<string> */
    private function answered(Approval $request, ?User $by = null): array
    {
        $by ??= $this->insider;

        return $this->readingAs($by, static fn (): array => app(ApprovalGate::class)->approve((int) $request->id, $by, (string) $request->payload_digest))[1];
    }
}
