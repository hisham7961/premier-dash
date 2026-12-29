<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Models\Approval;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseLeak;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ImprovementsOfTheWorld;
use Tests\Support\LeaksOfTheWorld;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/**
 * What waits for a yes carries what it is about. Whoever may not read that where it stands reads it in no request of it
 * either, wherever requests are listed, and says neither yes nor no to it.
 */
final class ARequestTellsWhatItsReaderMayReadTest extends TestCase
{
    use ImprovementsOfTheWorld;
    use LeaksOfTheWorld;
    use RefreshDatabase;
    use WorkforceWorld;

    #[Test]
    public function a_difference_with_the_bank_is_told_and_answered_by_those_who_may_read_the_case(): void
    {
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE, P::LEGAL_VIEW]);
        $at = $this->sources($this->ours);
        $this->allWasRead();
        $this->paidOut($at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026', 'expected_on' => '2026-05-18']);
        $this->moved($at['bank'], 'm-1', '200', '2026-05-18', 'PAY2026');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $case = $this->caseOf($this->ours, 'payout_bank', 'po-1');
        $base = "/api/v1/enterprise/companies/{$this->ours->id}";
        $this->callAs($this->insider, 'POST', "{$base}/cases/{$case->id}/accept", ['why' => 'Agreed with the payer.', 'lock_version' => $case->lock_version])->assertOk();
        $request = Approval::query()->withoutGlobalScopes()->where('operation', 'enterprise.case.accept')->sole();
        $holds = fn (string ...$also): User => $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_RECONCILE, P::LEGAL_VIEW, ...$also], [$this->books['ours']->id])->fresh();
        $says = fn (User $by): TestResponse => $this->callAs($by, 'POST', "{$base}/tower/requests/{$request->id}/approval", ['seen_digest' => $request->payload_digest]);

        // Settles differences of this company, and reads neither its payments nor its bank.
        $settles = $holds();

        foreach (["{$base}/cases", "{$base}/cases/{$case->id}", "{$base}/tower/requests/{$request->id}", "/api/v1/legal/approvals?entities={$this->ours->id}", "/api/v1/legal/approvals/{$request->id}?entities={$this->ours->id}"] as $address) {
            self::assertFigureNowhere('294', (string) $this->callAs($settles, 'GET', $address)->getContent(), $address);
        }

        self::assertSame([], $this->callAs($settles, 'GET', "{$base}/cases/tolerances")->assertOk()->json('data.requests'));
        self::assertGreaterThanOrEqual(400, $says($settles)->status());
        $this->callAs($settles, 'POST', "{$base}/cases/requests/{$request->id}/approve", ['seen_digest' => $request->payload_digest])->assertNotFound();
        self::assertSame(['open', Approval::PENDING], [$case->refresh()->state, $request->refresh()->status]);

        // The same person with the right to what it is about reads it and answers it.
        $reads = $holds(P::ENTERPRISE_VIEW_TREASURY);
        self::assertStringContainsString('294', (string) $this->callAs($reads, 'GET', "{$base}/tower/requests/{$request->id}")->assertOk()->getContent());
        self::assertSame([$request->id], array_column($this->callAs($reads, 'GET', "{$base}/cases/tolerances")->assertOk()->json('data.requests'), 'id'));
        $says($reads)->assertOk();
        self::assertSame('accepted', $case->refresh()->state);
    }

    #[Test]
    public function an_improvement_and_a_loss_are_told_by_no_request_to_whoever_may_not_read_them(): void
    {
        $this->openTheLedger();
        $this->at = $this->sources($this->ownBooks);
        $this->allWasRead();
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->ordered($this->at['store'], '1002', '777', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->lookForIt();
        $leaks = EnterpriseLeak::query()->withoutGlobalScopes()->orderBy('id')->get();
        $id = (int) $this->act('leaks/follow', ['kind' => 'leak', 'id' => $leaks[0]->id, 'area' => 'treasury'])->assertCreated()->json('data.id');
        $this->on($id, 'recommend', ['options' => [['name' => 'Collect 4321 KWD', 'says' => 'Write to them']], 'recommended' => 0, 'worth' => $this->worth('4321')])->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'])->assertOk();
        $improvement = $this->lastAsked();
        $this->act("leaks/{$leaks[1]->id}/accept", ['lock_version' => 1, 'why' => 'The customer moved away'])->assertOk();
        $loss = $this->lastAsked();

        $works = $this->colleague([P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_IMPROVE, P::ENTERPRISE_RECONCILE, P::LEGAL_MANAGE_OBLIGATIONS])->fresh();
        $base = "/api/v1/enterprise/companies/{$this->ownBooks->id}";
        $of = 'entities='.$this->ownBooks->id;
        $tells = function (string ...$addresses) use ($works): void {
            foreach ($addresses as $address) {
                $this->app->forgetScopedInstances();
                $answer = $this->actingAs($works)->getJson($address);
                self::assertLessThan(500, $answer->status(), $address);
                self::assertFigureNowhere('4321', (string) $answer->getContent(), $address);
                self::assertFigureNowhere('777', (string) $answer->getContent(), $address);
            }
        };
        $tells("{$base}/tower/requests/{$improvement}", "{$base}/tower/requests/{$loss}", "/api/v1/legal/approvals?{$of}", "/api/v1/legal/approvals/{$improvement}?{$of}", "/api/v1/legal/approvals/{$loss}?{$of}", "/api/v1/enterprise/views/tower.today?companies={$this->ownBooks->id}");
        self::assertGreaterThanOrEqual(400, $this->answer($improvement, $works)->status());
        self::assertGreaterThanOrEqual(400, $this->answer($loss, $works)->status());
        self::assertNotSame('approved', EnterpriseImprovement::query()->withoutGlobalScopes()->findOrFail($id)->stage);

        // Answered by somebody who may, and handed to a person: the work and the page of it tell them as little.
        $this->answer($improvement, $this->other)->assertOk();
        $this->on($id, 'hand', ['person' => $this->insider->id, 'as' => 'does'])->assertOk();
        $task = Task::query()->withoutGlobalScopes()->sole();
        $tells("{$base}/improvements/{$id}", "{$base}/leaks/{$leaks[1]->id}", "/api/v1/legal/approvals/{$improvement}?{$of}", "/api/v1/legal/tasks?{$of}", "/api/v1/legal/tasks/{$task->id}?{$of}", "/api/v1/enterprise/views/excellence.improvements?companies={$this->ownBooks->id}");
    }

    #[Test]
    public function an_office_names_the_center_a_request_is_of_and_leads_to_the_page_its_reader_may_open(): void
    {
        $this->openTheLedger();
        $this->turnTheWorkforce(true);
        $office = $this->putOffice(app(OfficeDesk::class)->forCompany($this->ownBooks, $this->owner), WorkforceOffice::ON);
        $this->at = $this->sources($this->ownBooks);
        $this->allWasRead();
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->lookForIt();
        $leak = EnterpriseLeak::query()->withoutGlobalScopes()->sole();
        $id = (int) $this->act('leaks/follow', ['kind' => 'leak', 'id' => $leak->id, 'area' => 'treasury'])->assertCreated()->json('data.id');
        $this->on($id, 'recommend', ['options' => [['name' => 'Collect it', 'says' => 'Write to them']], 'recommended' => 0, 'worth' => $this->worth('80')])->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'])->assertOk();
        $request = $this->lastAsked();
        $reader = function (string ...$holds): User {
            $one = $this->userWith([P::WORKFORCE_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_IMPROVE, ...$holds], [$this->books['ours']->id]);
            UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $one->id, 'legal_entity_id' => $this->ownBooks->id]);

            return $one;
        };
        $row = function (User $of) use ($office, $request): array {
            $this->app->forgetScopedInstances();
            $list = $this->actingAs($of)->getJson("/api/v1/workforce/offices/{$office->id}/approvals?of=enterprise")->assertOk()->json('data');

            return array_intersect_key(collect($list)->firstWhere('id', $request) ?? [], ['of' => 1, 'to' => 1, 'may' => 1, 'waits_for_you' => 1, 'answered_here' => 1, 'why_not_yours' => 1]);
        };
        $toTheCenter = "/enterprise/tower/requests/{$request}?entity={$this->ownBooks->id}";
        $areas = [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_OPERATIONS];

        // Everything the yes takes, and nothing of the legal center: the page of the center itself, which answers.
        $its = ['of' => 'enterprise', 'answered_here' => false, 'to' => $toTheCenter, 'may' => [], 'waits_for_you' => true, 'why_not_yours' => null];
        self::assertEquals($its, $row($reads = $reader(...$areas)));
        $this->app->forgetScopedInstances();
        $this->actingAs($reads)->getJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/tower/requests/{$request}")->assertOk();
        // With the legal center it is read among all the others, for the company it is of.
        self::assertSame("/legal/approvals?request={$request}&entity={$this->ownBooks->id}", $row($reader(P::LEGAL_VIEW, ...$areas))['to']);
        // Whoever may not read the improvement is told that somebody else decides it, and is led nowhere.
        $kept = $row($reader(P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_OPERATIONS));
        self::assertSame([null, false, 'the_subject_is_not_open_to_you'], [$kept['to'], $kept['waits_for_you'], $kept['why_not_yours']['code']]);
    }
}
