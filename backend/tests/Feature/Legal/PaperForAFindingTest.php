<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\Checks\EvidenceCoverage;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\BooksAuditFinding;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Intelligence\Audit\AuditTestCase;

/**
 * Finishing the work a finding opened, with the paper that shows it.
 *
 * What is asked here is who may name a paper as proof, and who is told of it afterwards.
 */
final class PaperForAFindingTest extends AuditTestCase
{
    private LegalEntity $entity;

    private BooksAuditFinding $finding;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entity = $this->ofOneEntity(LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Fixture entity', 'country_code' => 'KW']), $this->home);
        $this->books->bill('BILL/1', '2026-03-10');
        $this->books->readPapers();
        app(BooksSweep::class)->advance(app(BooksSweep::class)->openRecent((int) $this->home->id), 200);
        $this->finding = BooksAuditFinding::query()->withoutCompanyScope()->where('check_key', EvidenceCoverage::KEY)->sole();
    }

    #[Test]
    public function whoever_was_given_the_work_finishes_it_with_a_paper_and_the_finding_says_so(): void
    {
        [$holder, $manager] = [$this->reader(), $this->manager()];
        $task = $this->givenTo($holder, $manager);
        $paper = $this->paper('The bill itself');

        self::assertTrue($this->workShownTo($holder)['may_finish']);
        $this->actingAs($holder)->postJson($this->ownList($task), ['state' => 'done', 'completion_note' => 'Found in the archive', 'completion_document_id' => $paper])->assertOk();

        $shown = $this->workShownTo($manager);
        self::assertSame(
            ['done', $holder->name, 'Found in the archive', false, $paper, 'The bill itself', false],
            [$shown['state'], $shown['completed_by'], $shown['completion_note'], $shown['completion_note_withheld'], $shown['completion_document']['id'], $shown['completion_document']['title'], $shown['may_finish']],
        );
        self::assertNotNull($shown['completed_at']);

        // What it was for: the bill has a paper now, and the check counts it.
        self::assertSame([], $this->examine(EvidenceCoverage::KEY)->evidence);
        self::assertStringNotContainsString('Found in the archive', self::written(AuditLog::query()->get()->toArray()));
    }

    /** Naming it would say that it is there, and to the wrong person that it is somebody's. */
    #[Test]
    public function nobody_shows_something_with_a_paper_they_could_not_open(): void
    {
        [$holder, $manager] = [$this->reader(), $this->manager()];
        $task = $this->givenTo($holder, $manager);
        $another = $this->ofOneEntity(LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Fixture neighbour', 'country_code' => 'AE']), $this->sister);

        $closed = [
            'a paper of another entity' => $this->paper('Theirs', $another),
            'one held back for counsel' => $this->paper('Held back', becomes: ['privileged_at' => now(), 'privileged_by' => $manager->id, 'privilege_reason' => 'Written by counsel']),
            'one that came with a company they may not open' => $this->paper('Of the sister', companies: [(int) $this->sister->id]),
            'one that is not there' => 987_654,
        ];

        foreach ($closed as $which => $paper) {
            $own = $this->actingAs($holder)->postJson($this->ownList($task), ['state' => 'done', 'completion_document_id' => $paper])->assertUnprocessable();
            $board = $this->actingAs($manager)->patchJson("/api/v1/legal/tasks/{$task->id}", ['state' => 'done', 'completion_document_id' => $paper])->assertUnprocessable();

            self::assertStringContainsString('completion_document', self::written([$own->json(), $board->json()]), $which);
            self::assertStringNotContainsString('Held back', self::written([$own->json(), $board->json()]));
        }

        self::assertSame([Task::OPEN, null], array_values($task->fresh()->only(['state', 'completion_document_id'])));
    }

    #[Test]
    public function what_was_said_and_a_paper_held_back_are_told_to_who_may_know(): void
    {
        [$holder, $manager] = [$this->reader(), $this->manager()];
        $task = $this->givenTo($holder, $manager);
        $paper = $this->paper('The bill itself');
        $this->actingAs($manager)->patchJson("/api/v1/legal/tasks/{$task->id}", [
            'state' => 'done', 'completion_note' => 'Fixture Person had it', 'completion_document_id' => $paper,
        ])->assertOk();

        // It is known that something was written, and not what.
        $shown = $this->workShownTo($holder);
        self::assertSame([null, true, $paper], [$shown['completion_note'], $shown['completion_note_withheld'], $shown['completion_document']['id']]);

        DB::table('legal_documents')->where('id', $paper)->update(['privileged_at' => now(), 'privileged_by' => $manager->id, 'privilege_reason' => 'Written by counsel']);
        self::assertNull($this->workShownTo($holder)['completion_document']);
        self::assertNull($this->workShownTo($manager)['completion_document']);
    }

    #[Test]
    public function only_the_holder_and_whoever_runs_the_board_are_offered_to_finish_it(): void
    {
        [$holder, $manager, $other] = [$this->reader(), $this->manager(), $this->reader()];
        $task = $this->givenTo($holder, $manager);

        self::assertSame([true, true, false], array_map(fn (User $reader): bool => $this->workShownTo($reader)['may_finish'], [$holder, $manager, $other]));
        $this->actingAs($other)->postJson($this->ownList($task), ['state' => 'done'])->assertNotFound();
        $this->actingAs($other)->patchJson("/api/v1/legal/tasks/{$task->id}", ['state' => 'done'])->assertForbidden();

        // Somebody who runs the board and may not read what was asked for is not asked to finish it unread.
        self::assertFalse($this->workShownTo($this->reader([Permissions::LEGAL_MANAGE_OBLIGATIONS]))['may_finish']);
    }

    // ─── Helpers ───

    /** @param  list<string>  $more */
    private function reader(array $more = []): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, ...$more], [(int) $this->home->id]);
    }

    private function manager(): User
    {
        return $this->reader([Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
    }

    private function findingUrl(string $path = ''): string
    {
        return "/api/v1/legal/entities/{$this->entity->id}/books-audit/findings/{$this->finding->id}{$path}";
    }

    private function ownList(Task $task): string
    {
        return "/api/v1/legal/inbox/tasks/{$task->id}/progress";
    }

    private function givenTo(User $holder, User $asker): Task
    {
        $made = $this->actingAs($asker)
            ->postJson($this->findingUrl('/remediation-requests'), ['note' => 'The paper for this, please.', 'assign_to' => $holder->id])
            ->assertCreated()->json('data.task.id');

        return Task::query()->withoutGlobalScopes()->findOrFail($made);
    }

    /** @return array<string, mixed> the work of the one request about the finding, as one reader is told of it */
    private function workShownTo(User $reader): array
    {
        return $this->actingAs($reader)->getJson($this->findingUrl())->assertOk()->json('data.requests.0.task');
    }

    /**
     * @param  list<int>  $companies  the companies it arrived under
     * @param  array<string, mixed>  $becomes
     */
    private function paper(string $title, ?LegalEntity $entity = null, array $companies = [], array $becomes = []): int
    {
        $entity ??= $this->entity;
        $by = $this->userWith([]);
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $entity->id, 'user_id' => $by->id, 'company_ids' => $companies, 'original_name' => 'fixture.pdf', 'mime' => 'application/pdf',
            'extension' => 'pdf', 'bytes' => 9, 'sha256' => hash('sha256', $title), 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);

        return DB::table('legal_documents')->insertGetId([
            'legal_entity_id' => $entity->id, 'classification' => 'unclassified', 'title' => $title, 'title_ar' => 'ورقة '.$title,
            'ai_attachment_id' => $file->id, 'recorded_by' => $by->id, 'created_at' => now(), 'updated_at' => now(), ...$becomes,
        ]);
    }
}
