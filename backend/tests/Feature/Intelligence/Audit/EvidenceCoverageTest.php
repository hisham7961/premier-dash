<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Checks\EvidenceCoverage;
use App\Domain\Legal\Audit\RemediationRequests;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\AiAttachment;
use App\Models\BooksAuditFinding;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\OdooCapability;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Which documents have a paper: three counts, and never a guess about the ones nobody could ask about. */
final class EvidenceCoverageTest extends AuditTestCase
{
    // ─── With the list of files ───

    #[Test]
    public function every_document_is_in_one_of_three_counts(): void
    {
        $twice = $this->books->invoice('INV/1', '2026-01-05');
        $this->books->paper($twice);
        $this->books->paper($twice);
        $this->books->bill('BILL/1', '2026-01-06');
        $this->books->creditNote('RINV/1', '2026-02-09');
        $this->books->invoice('INV/D', '2026-02-09', ['state' => 'draft']);
        $this->books->entry('MISC/1', '2026-02-09', [
            [$this->books->account('expense', 'Fixture rent'), '9.000', '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', '9.000'],
        ]);
        $late = [$this->books->invoice('INV/2', '2026-02-10'), $this->books->bill('BILL/2', '2026-02-11')];
        $this->books->paper($late[1]);
        $this->books->readPapers();
        $this->arrivedAfterwards(...$late);

        $result = $this->examine(EvidenceCoverage::KEY);

        self::assertSame([5, 2, 2, 1], self::counts($result));
        self::assertSame(4, $result->examined, 'The one nobody can say anything of was not examined.');
        self::assertSame([['2026-01', '2', '1', '1', '0'], ['2026-02', '3', '1', '1', '1']], self::plain($result->figures['table']['rows']));
        self::assertSame(['supplier_document_without_a_paper' => 1, 'customer_document_without_a_paper' => 1], $this->conditions($result));
        self::assertEqualsCanonicalizing(['BILL/1', 'RINV/1'], $this->references($result));
        self::assertSame([1], array_column($result->unjudged, 'count'));
    }

    /** Half past ten in the evening at Greenwich is the next day where the business is. */
    #[Test]
    public function a_file_that_was_there_and_is_gone_is_said_with_its_two_days(): void
    {
        $this->books->paper($this->books->bill('BILL/1', '2026-02-06'), ['kept_since' => '2026-02-07 22:30:00', 'removed_at' => '2026-05-01 22:30:00']);
        $this->books->readPapers();

        $result = $this->examine(EvidenceCoverage::KEY);

        self::assertSame([1, 0, 1, 0], self::counts($result));
        self::assertSame(['2026-02-08', '2026-05-02'], self::values($result->evidence[0]));
    }

    /** The other account has a document with the same id, and a file on it. */
    #[Test]
    public function a_file_in_another_odoo_account_is_none_here(): void
    {
        $bill = $this->books->bill('BILL/1', '2026-03-10');
        $this->books->readPapers();
        $other = (new MirroredBooks($this->other))->readEverything()->readPapers();
        $other->bill('BILL/1', '2026-03-10', ['odoo_id' => $bill->odoo_id]);
        $other->paper($bill);

        self::assertSame([1, 0, 1, 0], self::counts($this->examine(EvidenceCoverage::KEY)));
        self::assertSame([1, 1, 0, 0], self::counts($this->examine(EvidenceCoverage::KEY, [$this->other])));
    }

    /** The audit asked for the papers, and somebody finished each request with a document of the archive. */
    #[Test]
    public function a_paper_given_from_the_archive_counts_and_a_record_without_one_does_not(): void
    {
        foreach (range(1, 6) as $number) {
            $this->books->bill('BILL/'.$number, '2026-03-10');
        }

        $this->books->readPapers();
        app(BooksSweep::class)->advance(app(BooksSweep::class)->openRecent((int) $this->home->id), 200);
        $found = BooksAuditFinding::query()->withoutCompanyScope()->where('check_key', EvidenceCoverage::KEY)->get()->keyBy('reference');
        self::assertCount(6, $found);

        $entity = $this->ofOneEntity(LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Fixture entity', 'country_code' => 'KW']), $this->home);
        $clerk = $this->clerkOf($entity);

        $afterwards = [
            'BILL/1' => [],
            'BILL/2' => ['privileged_at' => now(), 'privileged_by' => $clerk->id, 'privilege_reason' => 'Written by counsel'],
            'BILL/3' => ['state' => LegalDocument::RETIRED],
            'BILL/4' => ['bytes_discarded_at' => now()],
            'BILL/5' => ['ai_attachment_id' => null],
        ];

        foreach ($afterwards as $reference => $becomes) {
            $paper = $this->archived($entity, $clerk, $reference);
            [, $problems] = app(TaskBoard::class)->move($this->asked($entity, $found[$reference], $clerk), Task::DONE, $clerk, null, ['document_id' => $paper]);
            self::assertSame([], $problems);
            DB::table('legal_documents')->where('id', $paper)->update([...$becomes, 'updated_at' => now()]);
        }

        // Asked for, and nobody has answered.
        $this->asked($entity, $found['BILL/6'], $clerk);

        $result = $this->examine(EvidenceCoverage::KEY, limit: 10);
        self::assertSame([6, 1, 5, 0], self::counts($result));
        self::assertNotContains('BILL/1', $this->references($result));

        // The next run no longer finds it, and it has to go on counting then.
        DB::table('books_audit_findings')->update(['gone_at' => now()]);
        self::assertSame([6, 1, 5, 0], self::counts($this->examine(EvidenceCoverage::KEY)));

        // In the other account a document has the same id, and was given nothing.
        (new MirroredBooks($this->other))->readEverything()->readPapers()
            ->bill('BILL/1', '2026-03-10', ['odoo_id' => $found['BILL/1']->evidence['odoo_id']]);
        self::assertSame([1, 0, 1, 0], self::counts($this->examine(EvidenceCoverage::KEY, [$this->other])));
    }

    // ─── Without it ───

    #[Test]
    public function where_nobody_could_ask_it_is_unknown_with_the_reason_and_never_clean(): void
    {
        $documents = [$this->books->bill('BILL/1', '2026-03-10'), $this->books->invoice('INV/1', '2026-03-11')];
        $this->unknown(CheckResult::SOURCE_NOT_HELD, 'have not been read from Odoo for this company yet', 'لم تُقرأ الملفات المرفقة');

        $this->books->readPapers();
        self::assertSame([2, 0, 2, 0], self::counts($this->examine(EvidenceCoverage::KEY)), 'With the list, the same two are answered for.');

        $this->offered(available: false);
        $this->unknown(CheckResult::SOURCE_NOT_HELD, 'do not exist in this Odoo database', 'لا توجد الملفات المرفقة');
        $this->offered(available: true);
        $this->unknown(CheckResult::SOURCE_NOT_HELD, 'may not be read by the Odoo user', 'لا يملك مستخدم أودو');
        OdooCapability::query()->delete();

        $this->arrivedAfterwards(...$documents);
        $this->unknown(CheckResult::OUTSIDE_COVERAGE, 'came here after the list of attached files was last read in full', 'بعد آخر قراءة كاملة');

        DB::table('sync_checkpoints')->where('step_key', 'document_papers')->update(['backfill_complete' => false, 'full_import_completed_at' => null]);
        $this->unknown(CheckResult::OUTSIDE_COVERAGE, 'still being read for the first time', 'للمرة الأولى');
    }

    // ─── Helpers ───

    /** @return list<?int> posted, with a paper, without one, and not assessable */
    private static function counts(CheckResult $result): array
    {
        return array_map(static fn (string $figure): ?int => $result->figures[$figure], [
            'documents_examined', 'documents_with_evidence', 'documents_without_evidence', 'documents_not_assessable',
        ]);
    }

    private function unknown(string $code, string $en, string $ar): void
    {
        $result = $this->examine(EvidenceCoverage::KEY);

        self::assertSame([CheckResult::NOT_CHECKED, $code], [$result->status, $result->code]);
        self::assertSame([2, null, null, 2], self::counts($result), 'Not known is not nought.');
        self::assertStringContainsString($en, $result->said['en']);
        self::assertStringContainsString($ar, $result->said['ar']);
    }

    private function offered(bool $available): void
    {
        OdooCapability::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'model' => 'ir.attachment'],
            ['available' => $available, 'readable' => false, 'fields' => [], 'missing_fields' => [], 'probed_at' => now()],
        );
    }

    /** These documents came here after the files were last read from beginning to end. */
    private function arrivedAfterwards(object ...$documents): void
    {
        DB::table('invoices')->whereIn('id', array_column($documents, 'id'))->update(['created_at' => now()->addHour()]);
    }

    private function clerkOf(LegalEntity $entity): User
    {
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], [(int) $this->home->id]);
        UserLegalEntityAccess::query()->create(['user_id' => $clerk->id, 'legal_entity_id' => $entity->id]);
        app(LegalEntityContext::class)->resolve($clerk);

        return $clerk;
    }

    /** The task somebody gets when the paper of a finding is asked for. */
    private function asked(LegalEntity $entity, BooksAuditFinding $finding, User $by): Task
    {
        [$request, $problems] = app(RemediationRequests::class)->open($entity, $finding, 'The paper for this, please.', $by);
        self::assertSame([], $problems);

        return Task::query()->withoutGlobalScopes()->where('subject_type', $request->getMorphClass())->where('subject_id', $request->id)->sole();
    }

    private function archived(LegalEntity $entity, User $by, string $title): int
    {
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $entity->id, 'user_id' => $by->id, 'company_ids' => [], 'original_name' => 'fixture.pdf', 'mime' => 'application/pdf',
            'extension' => 'pdf', 'bytes' => 9, 'sha256' => hash('sha256', $title), 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);

        return DB::table('legal_documents')->insertGetId([
            'legal_entity_id' => $entity->id, 'classification' => 'unclassified', 'title' => $title, 'title_ar' => 'ورقة '.$title,
            'ai_attachment_id' => $file->id, 'recorded_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
