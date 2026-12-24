<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Books\BooksInTurn;
use App\Models\Approval;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/** Two people at one record of the books a company keeps here, each having read it before the other wrote. */
final class OwnBooksAtTheSameMomentTest extends TestCase
{
    use AtTheSameMoment;
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const SALE = "2026-01-05,INV-1,1100,Receivables,asset,Cable,1500.25,,AED\n2026-01-05,INV-1,4000,Sales,income,Cable,,1500.25,AED\n";

    private const RENT = "2026-02-10,BILL-1,6000,Rent,expense,Office,250,,AED\n2026-02-10,BILL-1,2100,Payables,liability,Office,,250,AED\n";

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting']);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, ...self::KEEPS_OWN_BOOKS], $this->entity);
        $this->factOn($this->entity, 'accounting_source', ['label' => 'Example ledger', 'kind' => 'import']);
        $this->factOn($this->entity, 'fiscal_period', ['start_month' => 1, 'start_day' => 1]);
    }

    /** One sale of 1,500.25 is in both files. Both were read, and both approvers had looked before either said yes. */
    #[Test]
    public function a_sale_that_is_in_two_files_counts_once_when_both_are_approved_at_the_same_moment(): void
    {
        [$first, $second] = [$this->reviewed(self::SALE), $this->reviewed(self::SALE.self::RENT)];
        $this->meanwhile(fn () => $this->saysYesTo($second));

        [$given, $problems] = $this->saysYesTo($first);

        self::assertSame([null, ['nothing_new_in_it:import']], [$given, $problems]);
        self::assertSame(['reviewed', 'accepted'], [$this->stateOf($first), $this->stateOf($second)]);
        self::assertSame('1500.2500', (string) LegalAccountingEntry::query()->withoutGlobalScopes()->accepted()->where('account_code', '4000')->sum('credit'));
    }

    /** Whoever sends it back had read it as waiting. What was approved meanwhile stays in the books. */
    #[Test]
    public function a_record_that_is_approved_while_it_is_sent_back_stays_in_the_books(): void
    {
        $id = $this->reviewed(self::SALE);
        $this->onceItWasRead(fn () => $this->saysYesTo($id));

        $answer = $this->here(fn (): array => app(BooksInTurn::class)->sendBack((int) $this->entity->id, $id, 'It is another year', $this->clerk));

        self::assertSame([null, ['not_the_next_state:import']], $answer);
        self::assertSame(['accepted', null], [$this->stateOf($id), LegalAccountingImport::query()->withoutGlobalScopes()->findOrFail($id)->sent_back_reason]);
    }

    /** The other order is kept by the lock: a yes waits for whoever holds the books of the company, and then looks again. */
    #[Test]
    public function a_yes_holds_the_books_of_the_company_before_its_own_request(): void
    {
        $id = $this->reviewed(self::SALE);
        $held = [];
        DB::listen(static function ($query) use (&$held): void {
            if (preg_match('/from "(\w+)".* for update/', $query->sql, $table) === 1) {
                $held[] = $table[1];
            }
        });

        self::assertSame([], $this->saysYesTo($id)[1]);
        self::assertSame(['legal_entities', 'approvals'], array_slice(array_values(array_unique($held)), 0, 2));
    }

    private function reviewed(string $lines): int
    {
        $file = UploadedFile::fake()->createWithContent('books.csv', "Date,Reference,Account code,Account name,Account type,Description,Debit,Credit,Currency\n".$lines);
        $id = (int) $this->actingAs($this->clerk)->post($this->entityUrl($this->entity, 'books'), ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->bookStep($this->clerk, $this->entity, $id, 'hand-in')->assertOk();
        $this->bookStep($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), $this->entity, $id, 'review')->assertOk();

        return $id;
    }

    /** @return array{0: ?Approval, 1: list<string>} */
    private function saysYesTo(int $id): array
    {
        $by = $this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity);

        return $this->here(static function () use ($id, $by): array {
            $asked = Approval::query()->findOrFail(LegalAccountingImport::query()->findOrFail($id)->approval_id);

            return app(ApprovalGate::class)->approve((int) $asked->id, $by, (string) $asked->payload_digest);
        });
    }

    /** As the second transaction begins: the first is the one the record was read in. */
    private function onceItWasRead(Closure $other): void
    {
        $begun = 0;

        Event::listen(TransactionBeginning::class, static function () use (&$begun, $other): void {
            if (++$begun === 2) {
                $other();
            }
        });
    }

    private function here(Closure $work): mixed
    {
        return app(LegalEntityContext::class)->runUnscoped($work);
    }

    private function stateOf(int $id): string
    {
        return (string) DB::table('legal_accounting_imports')->where('id', $id)->value('state');
    }
}
