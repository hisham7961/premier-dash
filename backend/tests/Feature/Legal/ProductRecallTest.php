<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Work\TaskBoard;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\InventoryLot;
use App\Models\LegalEntityCompany;
use App\Models\ProductRecallText;
use App\Models\Task;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * A recall, run inside this business. Nobody outside it hears anything from here.
 */
final class ProductRecallTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();
        $this->travelTo('2026-12-22 09:00:00');

        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
    }

    private function open(array $more = []): TestResponse
    {
        return $this->ask($this->clerk, 'POST', 'product-recalls', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $this->product->id,
            'kind' => 'recall', 'title' => 'A fixture recall', 'reason' => 'Two reports from one batch.',
            'jurisdiction_ids' => [$this->here->id], 'batches' => ['L-7'], ...$more,
        ]);
    }

    private function draft(int $recall, string $body = 'Please stop using batch L-7.'): int
    {
        $texts = $this->ask($this->clerk, 'POST', "product-recalls/{$recall}/texts", [
            'audience' => 'customers', 'language' => 'en', 'body' => $body,
        ])->assertCreated()->json('data.texts');

        return (int) max(array_column($texts, 'id'));
    }

    #[Test]
    public function a_case_holds_its_product_markets_batches_and_every_decision(): void
    {
        InventoryLot::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 71, 'company_id' => $this->company->id,
            'name' => 'L-7', 'product_id' => $this->product->id, 'product_odoo_id' => $this->product->odoo_id, 'product_qty' => 0,
        ]);

        $recall = $this->open(['batches' => ['L-7', 'L-8', 'L-7']])->assertCreated();
        $id = $recall->json('data.id');

        self::assertSame('RC-2026-0001', $recall->json('data.reference'));
        // The batch the books hold, and the one they do not, told apart.
        self::assertSame([['batch' => 'L-7', 'in_the_books' => true], ['batch' => 'L-8', 'in_the_books' => false]], $recall->json('data.batches'));

        $change = fn (array $body) => $this->ask($this->clerk, 'PATCH', "product-recalls/{$id}", $body);

        $change(['state' => 'investigating'])->assertUnprocessable();
        self::assertSame(['a_recall_does_not_move_from_there_to_there'], $change(['state' => 'closed', 'note' => 'Done.'])->assertUnprocessable()->json('problems'));

        $change(['state' => 'investigating', 'note' => 'Samples were requested.'])->assertOk();
        $change(['jurisdiction_ids' => [$this->there->id], 'note' => 'It was sold there too.'])->assertOk();
        $last = $change(['state' => 'acting', 'note' => 'The samples confirm it.'])->assertOk();

        self::assertSame(['Kuwait', 'United Arab Emirates'], array_column($last->json('data.markets'), 'name'));
        self::assertSame(['Two reports from one batch.', 'Samples were requested.', 'It was sold there too.', 'The samples confirm it.'],
            array_column($last->json('data.history'), 'note'));
        self::assertSame($this->clerk->name, $last->json('data.history.1.by'));
    }

    #[Test]
    public function a_case_is_not_closed_while_somebody_still_has_work_to_do_on_it(): void
    {
        $id = $this->open()->assertCreated()->json('data.id');

        $task = $this->ask($this->clerk, 'POST', "product-recalls/{$id}/tasks", [
            'title' => 'Quarantine what is left', 'responsible_user_id' => $this->reader->id, 'target_on' => '2026-12-24',
        ])->assertCreated();

        self::assertSame($this->reader->name, $task->json('data.tasks.0.responsible'));
        self::assertTrue($task->json('data.tasks.0.is_live'));

        foreach (['investigating', 'acting'] as $state) {
            $this->ask($this->clerk, 'PATCH', "product-recalls/{$id}", ['state' => $state, 'note' => 'On.'])->assertOk();
        }

        $close = fn () => $this->ask($this->clerk, 'PATCH', "product-recalls/{$id}", ['state' => 'closed', 'note' => 'Nothing left on sale.']);

        self::assertSame(['somebody_still_has_work_to_do_on_it'], $close()->assertUnprocessable()->json('problems'));

        app(TaskBoard::class)->move(
            Task::query()->withoutGlobalScopes()->findOrFail($task->json('data.tasks.0.id')), Task::DONE, $this->reader,
        );

        self::assertTrue($close()->assertOk()->json('data.is_settled'));

        // And then it is over: nothing more is added to it.
        self::assertSame(['the_recall_is_settled'], $this->ask($this->clerk, 'POST', "product-recalls/{$id}/texts", [
            'audience' => 'public', 'language' => 'en', 'body' => 'One more thing.',
        ])->assertUnprocessable()->json('problems'));
    }

    #[Test]
    public function work_is_given_only_to_somebody_who_can_open_the_case(): void
    {
        $id = $this->open()->assertCreated()->json('data.id');
        $stranger = $this->userWith(['legal.view'], [(int) $this->otherCompany->id]);
        $without = $this->userWith(['finance.view'], [(int) $this->company->id]);

        foreach ([$stranger, $without] as $somebody) {
            self::assertSame(['this_person_cannot_open_the_case'], $this->ask($this->clerk, 'POST', "product-recalls/{$id}/tasks", [
                'title' => 'Quarantine what is left', 'responsible_user_id' => $somebody->id,
            ])->assertUnprocessable()->json('problems'));
        }

        // The form offers the ones who can, and only for a company the asker holds.
        $people = fn (Company $company): string => "tasks/people?kind=recall_action&entity={$this->entity->id}&company={$company->id}";
        $offered = $this->ask($this->clerk, 'GET', $people($this->company))->assertOk()->json('data.*.id');
        self::assertContains((int) $this->reader->id, $offered);
        self::assertNotContains((int) $stranger->id, $offered);
        self::assertNotContains((int) $without->id, $offered);

        $this->ask($this->clerk, 'GET', $people($this->otherCompany))->assertNotFound();
        $this->ask($this->reader, 'GET', $people($this->company))->assertForbidden();
    }

    #[Test]
    public function a_draft_for_the_outside_moves_only_with_an_approval_of_those_very_words(): void
    {
        $id = $this->open()->assertCreated()->json('data.id');
        $text = $this->draft($id);
        $other = $this->draft($id, 'Batch L-7 is safe.');

        // Whoever keeps the case cannot approve what it says to the world.
        $this->ask($this->clerk, 'POST', "product-recalls/{$id}/texts/{$text}/approval-request")->assertForbidden();
        $this->ask($this->clerk, 'POST', "product-recalls/{$id}/texts/{$text}/approve", ['approval_id' => 1])->assertForbidden();

        $approver = $this->approverOf();
        $approval = (int) $this->ask($approver, 'POST', "product-recalls/{$id}/texts/{$text}/approval-request")->assertStatus(202)->json('data.approval_id');

        // Asked for and not yet decided, and the case says which of the two it is.
        $waitsOn = fn (): array => array_column($this->ask($this->reader, 'GET', "product-recalls/{$id}")->json('data.texts'), 'approval', 'id');
        self::assertSame(['id' => $approval, 'status' => 'pending'], $waitsOn()[$text]);
        self::assertNull($waitsOn()[$other]);

        $this->ask($approver, 'POST', "product-recalls/{$id}/texts/{$text}/approve", ['approval_id' => $approval])->assertUnprocessable();
        $this->decided($approval, $approver);
        self::assertSame(['id' => $approval, 'status' => 'approved'], $waitsOn()[$text]);

        // One text's approval does not carry another.
        $this->ask($approver, 'POST', "product-recalls/{$id}/texts/{$other}/approve", ['approval_id' => $approval])->assertUnprocessable();

        $approved = $this->ask($approver, 'POST', "product-recalls/{$id}/texts/{$text}/approve", ['approval_id' => $approval])->assertOk();
        $states = array_column($approved->json('data.texts'), 'state', 'id');

        self::assertSame('approved', $states[$text]);
        self::assertSame('draft', $states[$other]);
        self::assertNull($waitsOn()[$text], 'an approval that was used is not one to use');

        // Approved, and still here: the answer says in words that nothing went out.
        self::assertSame('blocked', $approved->json('data.transmission'));
        self::assertNotSame('', $approved->json('data.transmission_note_ar'));

        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    #[Test]
    public function words_changed_after_they_were_approved_are_not_approved(): void
    {
        $id = $this->open()->assertCreated()->json('data.id');
        $text = $this->draft($id);
        $approver = $this->approverOf();

        $approval = (int) $this->ask($approver, 'POST', "product-recalls/{$id}/texts/{$text}/approval-request")->json('data.approval_id');
        $this->decided($approval, $approver);

        ProductRecallText::query()->withoutGlobalScopes()->whereKey($text)->update(['body' => 'Batch L-7 is perfectly safe.']);

        $this->ask($approver, 'POST', "product-recalls/{$id}/texts/{$text}/approve", ['approval_id' => $approval])->assertUnprocessable();
        self::assertSame('draft', ProductRecallText::query()->withoutGlobalScopes()->findOrFail($text)->state);
    }

    #[Test]
    public function the_database_itself_has_no_word_for_a_text_that_was_sent(): void
    {
        $text = $this->draft((int) $this->open()->assertCreated()->json('data.id'));

        $this->expectException(QueryException::class);
        ProductRecallText::query()->withoutGlobalScopes()->whereKey($text)->update(['state' => 'sent']);
    }

    #[Test]
    public function a_case_is_found_only_by_those_who_hold_its_company(): void
    {
        $id = $this->open()->assertCreated()->json('data.id');
        $text = $this->draft($id);
        $stranger = $this->userWith(['legal.view', 'legal.manage_obligations', 'legal.approve_actions'], [(int) $this->otherCompany->id]);

        $this->ask($stranger, 'GET', "product-recalls/{$id}")->assertNotFound();
        $this->ask($stranger, 'PATCH', "product-recalls/{$id}", ['state' => 'investigating', 'note' => 'Mine.'])->assertNotFound();
        $this->ask($stranger, 'POST', "product-recalls/{$id}/texts/{$text}/approval-request")->assertNotFound();
        self::assertSame([], $this->ask($stranger, 'GET', 'product-recalls')->json('data'));

        // Another case's text is not this case's text.
        $second = $this->open(['title' => 'Another'])->assertCreated()->json('data.id');
        $this->ask($this->clerk, 'POST', "product-recalls/{$second}/texts/{$text}/withdraw")->assertNotFound();
    }

    /** A request is kept under the legal entity, and the recall under one company of it. */
    #[Test]
    public function what_is_asked_about_a_recall_says_nothing_to_another_company_of_the_entity_and_is_not_answered_there(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'odoo_connection_id' => $this->otherCompany->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        $theirs = $this->userWith(['legal.view', 'legal.approve_actions'], [(int) $this->otherCompany->id]);
        $id = (int) $this->open()->assertCreated()->json('data.id');
        $text = $this->draft($id);
        $request = (int) $this->ask($this->approverOf(), 'POST', "product-recalls/{$id}/texts/{$text}/approval-request")->assertStatus(202)->json('data.approval_id');

        $page = $this->ask($theirs, 'GET', "approvals/{$request}")->assertOk();
        self::assertSame(
            ['it_is_about_a_company_you_do_not_reach', null, null, false],
            array_map(static fn (string $field): mixed => $page->json('data.'.$field), ['payload_withheld_because', 'payload', 'record', 'may_decide']),
        );
        self::assertStringNotContainsString('L-7', (string) $page->getContent());
        self::assertSame(0, $this->ask($theirs, 'GET', 'approvals')->assertOk()->json('meta.waiting'));

        $seen = ['seen_digest' => $page->json('data.payload_digest')];

        foreach (['approval', 'refusal', 'withdrawal'] as $answer) {
            $this->ask($theirs, 'POST', "approvals/{$request}/{$answer}", $seen)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        }

        // Whoever holds the company reads the words, and answers for them.
        $colleague = $this->approverOf();
        $this->ask($colleague, 'GET', "approvals/{$request}")->assertOk()->assertJsonPath('data.payload.body', 'Please stop using batch L-7.');
        $this->ask($colleague, 'POST', "approvals/{$request}/approval", $seen)->assertOk()->assertJsonPath('data.status', 'approved');
    }

    #[Test]
    public function a_recall_cannot_cite_a_report_about_another_product(): void
    {
        $other = $this->mirrored($this->company, 901);
        $report = (int) $this->ask($this->clerk, 'POST', 'product-adverse-events', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $other->id,
            'reported_on' => '2026-12-20', 'source' => 'consumer', 'severity' => 'serious',
        ])->assertCreated()->json('data.id');

        self::assertSame(['the_report_is_about_another_product'], $this->open(['product_adverse_event_id' => $report])->assertUnprocessable()->json('problems'));
    }

    #[Test]
    public function the_trail_records_the_steps_and_not_the_words(): void
    {
        $id = $this->open()->assertCreated()->json('data.id');
        $this->draft($id, 'Fixture words for customers.');

        $trail = AuditLog::query()->get();

        self::assertContains('legal.product_recall_opened', $trail->pluck('action')->all());
        self::assertContains('legal.product_recall_text_drafted', $trail->pluck('action')->all());
        self::assertStringNotContainsString('Fixture words for customers', $trail->toJson());
    }
}
