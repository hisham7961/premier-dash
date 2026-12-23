<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserEntityPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Who may write in the books a company keeps here, who reads what they come to, and that one person's
 * work counts only once two others have looked at it.
 */
final class WhoDoesWhatInTheBooksTest extends TestCase
{
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const SALE = [
        'entry_date' => '2026-02-03', 'amount' => '1250.50', 'description' => 'Consulting', 'source_note' => 'Receipt 12',
        'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income',
    ];

    private const SALARY = [
        'entry_date' => '2026-02-20', 'amount' => '777.00', 'description' => 'Pay of the manager', 'source_note' => 'Payslip',
        'debit_name' => 'Salaries', 'debit_type' => 'expense', 'credit_name' => 'Bank', 'credit_type' => 'asset',
    ];

    private LegalEntity $entity;

    private LegalEntity $second;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        $this->seedPermissions();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting', 'formation_date' => '2026-01-10']);
        $this->second = $this->entityOf(null, ['name' => 'Example Components', 'formation_date' => '2026-01-10']);
    }

    #[Test]
    public function whoever_only_writes_sees_their_own_entries_and_nothing_the_books_come_to(): void
    {
        $writes = $this->granted([Permissions::LEGAL_VIEW, Permissions::BOOKS_PREPARE], $this->entity);
        $another = $this->granted([Permissions::LEGAL_VIEW, Permissions::BOOKS_PREPARE], $this->entity);
        $this->counted($this->write($another, self::SALARY), $another);
        $theirs = $this->write($another, ['amount' => '333.00'] + self::SALE)->assertCreated()->json('data.id');
        $own = $this->write($writes, self::SALE)->assertCreated()->json('data.id');

        $list = $this->as($writes, 'records')->assertOk();
        $this->assertSame([[$own], [], [], []], array_map(static fn (string $of): array => array_column($list->json('data.'.$of), 'id'), ['mine', 'of_others', 'to_review', 'to_approve']));
        // An account can be named again, and nothing says what it holds.
        $this->assertSame([['code', 'name', 'type', 'type_name'], ['Bank', 'Salaries']], [
            collect($list->json('meta.accounts.0'))->keys()->sort()->values()->all(), array_column($list->json('meta.accounts'), 'name'),
        ]);

        $months = $this->as($writes, 'months')->assertOk();
        $this->assertSame([[], 'not_permitted', false], [$months->json('data'), $months->json('meta.why_no_months.reason'), $months->json('meta.has_entries')]);
        $this->assertSame([[], 'not_permitted'], [$this->as($writes, 'entries', 'month=2026-02')->json('data.entries'), $this->as($writes, 'entries', 'month=2026-02')->json('data.why_not.reason')]);
        $this->assertSame([[], 'not_permitted'], [$this->as($writes, 'statements/profit_and_loss')->json('data.rows'), $this->as($writes, 'statements/profit_and_loss')->json('data.why_not.reason')]);
        $this->assertSame([], $this->as($writes, 'checks')->json('data.findings'));

        foreach (['records', 'months', 'statements/profit_and_loss', 'statements/trial_balance', 'checks'] as $page) {
            self::assertFigureNowhere('777', $this->as($writes, $page)->getContent());
            self::assertFigureNowhere('333', $this->as($writes, $page)->getContent());
        }

        // Somebody else's draft is not there for them, by any of its doors.
        foreach (['hand-in', 'review', 'send-back', 'approve'] as $step) {
            $this->bookStep($writes, $this->entity, $theirs, $step, ['reason' => 'x'])->assertNotFound();
        }
        $this->actingAs($writes)->putJson($this->entityUrl($this->entity, 'books/entries/'.$theirs), self::SALE)->assertNotFound();
        // The same sale typed twice is asked about only where they typed the first one themselves.
        $this->write($writes, self::SALE)->assertUnprocessable()->assertJsonPath('problems', ['already_here:again']);
        $this->write($writes, ['amount' => '333.00'] + self::SALE)->assertCreated();
    }

    /** Whatever one person holds, their own work waits for somebody else. */
    #[Test]
    public function whoever_prepared_an_entry_neither_reviews_nor_approves_it(): void
    {
        $everything = $this->userWithEverything();
        $this->let($everything, $this->entity);
        $id = (int) $this->write($everything, self::SALE + ['hand_in' => true])->assertCreated()->assertJsonPath('data.state', 'handed_in')->json('data.id');

        $this->bookStep($everything, $this->entity, $id, 'review')->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it:import']);
        $this->bookStep($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), $this->entity, $id, 'review')->assertOk();
        $request = Approval::query()->withoutGlobalScopes()->where('operation', 'legal.own_books.record')->sole();

        // On the page of the books and on the page of approvals.
        $this->bookStep($everything, $this->entity, $id, 'approve', ['seen_digest' => $request->payload_digest])->assertUnprocessable();
        $this->callAs($everything, 'POST', '/api/v1/legal/approvals/'.$request->id.'/approval?entities=all', ['seen_digest' => $request->payload_digest])->assertUnprocessable()
            ->assertJsonFragment(['problems' => ['needs_a_second_person', 'you_prepared_it']]);
        $this->assertSame('reviewed', $this->stateOf($id));

        // And the database takes no other way.
        $this->refused(static fn () => DB::table('legal_accounting_imports')->where('id', $id)->update(['state' => 'accepted', 'accepted_by' => $everything->id, 'accepted_at' => now()]));
        $this->refused(static fn () => DB::table('legal_accounting_imports')->where('id', $id)->update(['reviewed_by' => $everything->id]));
        $this->refused(static fn () => DB::table('legal_accounting_entries')->where('legal_accounting_import_id', $id)->update(['debit' => '1']));

        $approver = $this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity);
        $this->approved($this->entity, $id)->assertOk()->assertJsonPath('data.approved_by', $approver->name);
        $this->assertSame([$everything->id, $approver->id], array_values(LegalAccountingImport::query()->withoutGlobalScopes()->findOrFail($id)->only(['prepared_by', 'accepted_by'])));
    }

    #[Test]
    public function one_person_reviews_and_approves_only_where_an_owner_said_so_for_that_company(): void
    {
        $writes = $this->bookPerson(Permissions::BOOKS_PREPARE, $this->entity);
        $both = $this->granted([Permissions::LEGAL_VIEW, Permissions::BOOKS_REVIEW, Permissions::BOOKS_APPROVE], $this->entity, $this->second);
        $id = (int) $this->write($writes, self::SALE + ['hand_in' => true])->json('data.id');
        $this->bookStep($both, $this->entity, $id, 'review')->assertOk()->assertJsonPath('data.may.approve', false);
        $digest = (string) Approval::query()->withoutGlobalScopes()->sole()->payload_digest;
        $this->bookStep($both, $this->entity, $id, 'approve', ['seen_digest' => $digest])->assertUnprocessable()->assertJsonPath('problems', ['you_reviewed_it:import']);

        $owner = $this->userWith([], isOwner: true);
        $say = fn (User $by, array $said): TestResponse => $this->callAs($by, 'POST', self::bookAt($this->entity, 'rule'), $said);
        $say($both, ['one_person_reviews_and_approves' => true, 'because' => 'x'])->assertForbidden();
        $say($owner, ['one_person_reviews_and_approves' => true])->assertUnprocessable()->assertJsonPath('problems', ['missing:because']);
        $say($owner, ['one_person_reviews_and_approves' => true, 'because' => 'There are two of us'])->assertOk()->assertJsonPath('data.rule.said_by', $owner->name);
        $this->bookStep($both, $this->entity, $id, 'approve', ['seen_digest' => $digest])->assertOk()->assertJsonPath('data.state', 'accepted');

        // Said for that company and for no other.
        $writesThere = $this->bookPerson(Permissions::BOOKS_PREPARE, $this->second);
        $there = (int) $this->actingAs($writesThere)->postJson($this->entityUrl($this->second, 'books/entries'), self::SALE + ['hand_in' => true])->json('data.id');
        $this->bookStep($both, $this->second, $there, 'review')->assertOk();
        $this->approved($this->second, $there, $both)->assertUnprocessable();
    }

    /** What is sent back says why, is put right by whoever wrote it, and is reviewed again from the start. */
    #[Test]
    public function an_entry_that_is_sent_back_is_put_right_and_goes_the_whole_way_again(): void
    {
        $writes = $this->bookPerson(Permissions::BOOKS_PREPARE, $this->entity);
        $reviews = $this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity);
        $id = (int) $this->write($writes, self::SALE + ['hand_in' => true])->json('data.id');
        $change = $this->entityUrl($this->entity, 'books/entries/'.$id);
        $this->actingAs($writes)->putJson($change, ['amount' => '99'] + self::SALE)->assertUnprocessable()->assertJsonPath('problems', ['not_the_next_state:import']);

        $this->bookStep($reviews, $this->entity, $id, 'review')->assertOk();
        $this->bookStep($reviews, $this->entity, $id, 'send-back')->assertUnprocessable()->assertJsonPath('problems', ['missing:reason']);
        $this->bookStep($reviews, $this->entity, $id, 'send-back', ['reason' => 'The receipt says 1,205.50'])->assertOk()->assertJsonPath('data.sent_back.reason', 'The receipt says 1,205.50');
        $this->assertSame('superseded', Approval::query()->withoutGlobalScopes()->sole()->status);

        $this->actingAs($writes)->putJson($change, ['amount' => '1205.50'] + self::SALE)->assertOk()->assertJsonPath('data.amount', '1205.5000');
        $this->bookStep($writes, $this->entity, $id, 'hand-in')->assertOk();
        $this->pass($this->entity, $id);

        // What was handed in and what was said of it is in the trail, without the amount or the words.
        $trail = AuditLog::query()->where('action', 'like', 'legal.books.%')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['entry_typed', 'reviewed', 'sent_back', 'entry_changed', 'handed_in', 'reviewed', 'accepted'], array_map(static fn (string $one): string => substr($one, 12), $trail));
        $said = (string) AuditLog::query()->get()->toJson();
        self::assertFigureNowhere('1205', $said);
        $this->assertStringNotContainsString('Consulting', $said);
        $this->assertStringNotContainsString('receipt says', $said);
        // Nor does the request that waits for a yes say what is in it.
        self::assertFigureNowhere('1205', (string) Approval::query()->withoutGlobalScopes()->get()->toJson());
    }

    #[Test]
    public function a_right_in_the_books_is_given_at_one_company_by_somebody_else(): void
    {
        $owner = $this->userWith([], isOwner: true);
        $manager = $this->granted([Permissions::LEGAL_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::BOOKS_PREPARE], $this->entity, $this->second);
        $person = $this->granted([Permissions::LEGAL_VIEW], $this->entity, $this->second);
        $give = fn (User $by, User $to, string $permission): TestResponse => $this->callAs($by, 'POST', self::bookAt($this->entity, 'rights'), ['user_id' => $to->id, 'permission' => $permission, 'purpose' => 'They keep its receipts']);

        $this->write($person, self::SALE)->assertForbidden();
        $give($person, $person, Permissions::BOOKS_PREPARE)->assertForbidden();
        $give($manager, $manager, Permissions::BOOKS_REVIEW)->assertUnprocessable();
        // Only what they hold there themselves, and the last word of an owner alone.
        $give($manager, $person, Permissions::BOOKS_VIEW_STATEMENTS)->assertUnprocessable()->assertJsonPath('problems', ['not_yours_to_give:permission']);
        $give($manager, $person, Permissions::BOOKS_APPROVE)->assertUnprocessable()->assertJsonPath('problems', ['only_an_owner_gives_this:permission']);
        $grant = $give($manager, $person, Permissions::BOOKS_PREPARE)->assertCreated()->json('data.id');

        $this->write($person->fresh(), self::SALE)->assertCreated();
        $this->actingAs($person)->postJson($this->entityUrl($this->second, 'books/entries'), self::SALE)->assertForbidden();
        $give($owner, $person, Permissions::BOOKS_APPROVE)->assertCreated();
        $this->assertTrue(CompanyAuthority::holdsForEntity($person->fresh(), Permissions::BOOKS_APPROVE, (int) $this->entity->id));
        $this->assertFalse(CompanyAuthority::holdsForEntity($person, Permissions::BOOKS_APPROVE, (int) $this->second->id));

        $this->callAs($owner, 'POST', self::bookAt($this->second, 'rights/'.$grant.'/revocation'), ['reason' => 'They left'])->assertNotFound();
        $this->callAs($owner, 'POST', self::bookAt($this->entity, 'rights/'.$grant.'/revocation'), ['reason' => 'They left'])->assertOk();
        $this->write($person->fresh(), self::SALE)->assertForbidden();
        $this->assertSame(2, UserEntityPermission::query()->withoutGlobalScopes()->count());
        $this->assertSame(3, AuditLog::query()->whereIn('action', ['legal.books.right_given', 'legal.books.right_taken_back'])->count());
    }

    /** Making a company, or anything in its record, is not a way to its books. */
    #[Test]
    public function making_a_company_gives_nobody_a_right_in_its_books(): void
    {
        $manager = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], $this->entity);
        $made = (int) $this->actingAs($manager)->postJson('/api/v1/legal/entities?entities=all', ['name' => 'Example of my own', 'country_code' => 'AE'])->assertCreated()->json('data.id');

        $held = array_filter(Permissions::givenByEntity(), static fn (string $one): bool => CompanyAuthority::holdsForEntity($manager->fresh(), $one, $made));
        $this->assertSame([], $held);
        $this->assertSame(0, UserEntityPermission::query()->withoutGlobalScopes()->count());
        $this->assertContains($this->actingAs($manager)->postJson('/api/v1/legal/entities/'.$made.'/books/entries?entities=all', self::SALE)->getStatusCode(), [403, 404]);
    }

    #[Test]
    public function a_sensitive_account_is_closed_with_every_entry_and_every_total_it_is_part_of(): void
    {
        $clerk = $this->granted([Permissions::LEGAL_VIEW, ...self::KEEPS_OWN_BOOKS], $this->entity);
        $this->counted($this->write($clerk, self::SALE), $clerk);
        $pays = $this->bookPerson(Permissions::BOOKS_PREPARE, $this->entity);
        $this->counted($this->write($pays, self::SALARY), $pays);
        $owner = $this->userWith([], isOwner: true);

        $this->callAs($clerk, 'POST', self::bookAt($this->entity, 'closed-accounts'), ['name' => 'Salaries'])->assertForbidden();
        $this->callAs($owner, 'POST', self::bookAt($this->entity, 'closed-accounts'), ['name' => 'Salaries'])->assertOk()->assertJsonPath('data.closed_accounts.0.name', 'Salaries');

        $entries = $this->as($clerk, 'entries', 'month=2026-02')->assertOk();
        $this->assertSame([1, true], [count($entries->json('data.entries')), $entries->json('data.closed')]);
        $february = collect($this->as($clerk, 'months')->json('data'))->firstWhere('month', '2026-02');
        $this->assertSame(['1250.50', 'not_permitted'], [$february['income']['value'], $february['expenses']['reason']]);
        $statement = $this->as($clerk, 'statements/profit_and_loss', 'from=2026-02-01&to=2026-02-28')->assertOk();

        if ($statement->json('data.rows') !== []) {
            $rows = collect($statement->json('data.rows'))->keyBy('line');
            $this->assertNull($rows['Net result']['amount'] ?? $rows->first(static fn (array $row): bool => str_ends_with((string) $row['id'], ':net_profit'))['amount'] ?? null);
        }

        foreach ([$entries, $statement, $this->as($clerk, 'months'), $this->as($clerk, 'records'), $this->as($clerk, 'checks')] as $answer) {
            $this->assertStringNotContainsString('Salaries', (string) $answer->getContent());
            self::assertFigureNowhere('777', (string) $answer->getContent());
            // 1250.50 less 777 would say it as well.
            self::assertFigureNowhere('473.50', (string) $answer->getContent());
        }

        $sees = $this->granted([Permissions::LEGAL_VIEW, Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_VIEW_SENSITIVE], $this->entity);
        $this->assertCount(2, $this->as($sees, 'entries', 'month=2026-02')->json('data.entries'));
        $this->assertStringContainsString('473.50', (string) $this->as($sees, 'statements/profit_and_loss', 'from=2026-02-01&to=2026-02-28')->getContent());
        // The trail says that an account was closed, and not which.
        $this->assertStringNotContainsString('Salaries', (string) AuditLog::query()->where('action', 'legal.books.account_closed')->sole()->toJson());
    }

    /** @param  array<string, mixed>  $said */
    private function write(User $by, array $said): TestResponse
    {
        return $this->actingAs($by)->postJson($this->entityUrl($this->entity, 'books/entries'), $said);
    }

    private function as(User $by, string $page, string $query = ''): TestResponse
    {
        return $this->actingAs($by)->getJson($this->entityUrl($this->entity, 'books/'.$page, $query));
    }

    private function stateOf(int $id): string
    {
        return (string) DB::table('legal_accounting_imports')->where('id', $id)->value('state');
    }

    private function refused(\Closure $write): void
    {
        try {
            DB::transaction($write);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('the database took it');
    }
}
