<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Testing\TestResponse;

/** Improvements as people open them and move them on, through their addresses. */
trait ImprovementsOfTheWorld
{
    use WorkThatRuns;

    /** Leads improvements beside the insider. */
    private User $other;

    /** Neither leads nor carries out, and may say what something was worth. */
    private User $checker;

    /** @var array<string, ConnectSource>|null */
    private ?array $at = null;

    private function openTheLedger(): void
    {
        $this->travelTo('2026-05-16 09:00:00');
        $sees = [...self::SEES_WORK, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_IMPROVE, P::ENTERPRISE_RECONCILE, P::STRATEGY_VIEW_FINANCE];
        $this->openTheEnterprise($sees);
        [$this->other, $this->checker] = [$this->colleague([...$sees, P::ENTERPRISE_VERIFY_VALUE]), $this->colleague([...$sees, P::ENTERPRISE_VERIFY_VALUE])];
    }

    /** @param  list<string>  $holds */
    private function colleague(array $holds): User
    {
        $one = $this->userWith(array_values(array_unique([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::LEGAL_VIEW, ...$holds])), [$this->books['ours']->id]);

        foreach ([$this->ownBooks, $this->ours] as $company) {
            UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $one->id, 'legal_entity_id' => $company->id]);
        }

        return $one;
    }

    /** @param  array<string, mixed>  $with */
    private function act(string $what, array $with = [], ?User $by = null, ?LegalEntity $at = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->postJson('/api/v1/enterprise/companies/'.($at ?? $this->ownBooks)->id.'/'.$what, $with);
    }

    /**
     * @param  array<string, mixed>  $as
     * @return array<string, mixed>
     */
    private function begin(string $about, string $area = 'treasury', ?string $worth = null, array $as = [], ?User $by = null, ?LegalEntity $at = null): array
    {
        return $this->act('improvements', ['kind' => 'saving', 'cause' => 'paid_without_use', 'about' => $about, 'area' => $area, 'title' => 'Less of '.$about, 'from_day' => '2026-05-01', 'until_day' => '2026-05-31', ...$worth === null ? [] : ['worth' => $this->worth($worth, $worth)], ...$as], $by, $at)->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private function worth(string $from, ?string $to = null, ?string $cost = '0', array $as = []): array
    {
        return ['from' => $from, 'to' => $to ?? $from, 'currency' => 'KWD', 'cost' => $cost, ...$as];
    }

    /** @param  array<string, mixed>  $with */
    private function on(int $id, string $what, array $with = [], ?User $by = null, ?LegalEntity $at = null): TestResponse
    {
        return $this->act("improvements/{$id}/{$what}", ['lock_version' => $this->read($id, $at)['lock_version'], ...$with], $by, $at);
    }

    /** @return array<string, mixed> */
    private function read(int $id, ?LegalEntity $at = null, ?User $by = null): array
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/companies/'.($at ?? $this->ownBooks)->id."/improvements/{$id}")->assertOk()->json('data');
    }

    private function answer(int $approval, User $by, string $as = 'approval'): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$approval}/{$as}", ['note' => 'As it should be.', 'seen_digest' => (string) Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest]);
    }

    private function lastAsked(): int
    {
        return (int) Approval::query()->withoutGlobalScopes()->latest('id')->value('id');
    }

    /** Up to approved, by somebody who neither leads it nor asked, and carried out by the insider. */
    private function carriedOut(int $id, string $worth, ?LegalEntity $at = null, ?User $yes = null): void
    {
        $this->on($id, 'recommend', ['options' => [['name' => 'End it', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth($worth)], at: $at)->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'], at: $at)->assertOk();
        $this->answer($this->lastAsked(), $yes ?? $this->other)->assertOk();
        $this->on($id, 'hand', ['person' => $this->insider->id, 'as' => 'does'], at: $at)->assertOk();
        $this->on($id, 'carried-out', ['on' => '2026-05-10', 'look_on' => '2026-05-16', 'says' => 'Done at the provider', 'worth' => $this->worth($worth)], at: $at)->assertOk();
    }

    private function measured(int $id, string $worth, ?LegalEntity $at = null, ?string $cost = '0'): void
    {
        $this->on($id, 'measure', ['by' => 'person', 'from_day' => '2026-05-10', 'until_day' => '2026-05-15', 'worth' => $this->worth($worth, cost: $cost, as: ['note' => 'Read from the bill', 'beside' => 'Nothing else'])], at: $at)->assertOk();
    }

    private function verified(int $id, string $worth, ?LegalEntity $at = null, ?string $cost = '0'): TestResponse
    {
        return $this->on($id, 'verify', ['worth' => $this->worth($worth, cost: $cost, as: ['note' => 'The bill says so', 'beside' => 'Nothing else'])], $this->checker, $at);
    }

    /** A third company of ours, for sums over a group. */
    private function thirdOfOurs(): LegalEntity
    {
        $this->turnTheEnterprise(true, $this->twoBooks);

        return $this->twoBooks;
    }

    /** A payment of 100 with a fee of 3 of which 90 were handed over: 7 are missing, and a case says so. */
    private function shortPayout(string $handedOver = '90', string $seenAt = '2026-05-13T10:00:00Z'): FabricCase
    {
        $this->allWasRead();
        $this->at ??= $this->sources($this->ownBooks);
        FabricCase::query()->withoutGlobalScopes()->exists() || $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-11', ['fee' => '3']);
        $this->paidOut($this->at['gateway'], 'po-1', $handedOver, '2026-05-13', [['charge', 'p-1', '100', '3']], ['seen_at' => $seenAt]);
        $this->reconciled($this->ownBooks, '2026-05-01', '2026-05-15');

        return $this->caseOf($this->ownBooks, 'payment_payout', 'po-1');
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array{0: string, 1: string}
     */
    private static function span(array $told, string $block, string $tile): array
    {
        $value = array_column($told['blocks'][$block]['tiles'], null, 'key')[$tile]['value'];

        return [self::inPlain((string) $value['low']), self::inPlain((string) $value['high'])];
    }
}
