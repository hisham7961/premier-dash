<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Models\BooksAuditFinding;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesUnderTwoCompanies;
use Tests\TestCase;

/**
 * Work says what the record behind it says. Whoever is refused at the record is told that there is such work,
 * by when and who has it, and none of its words, wherever work is printed. And nobody is given it.
 */
final class WorkFollowsWhatItIsAboutTest extends TestCase
{
    use FilesUnderTwoCompanies;
    use RefreshDatabase;

    private const WORDS = 'Kestrel account 4471';

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepBooksInTwoCompanies();
    }

    #[Test]
    public function a_review_in_an_area_that_asks_for_more_is_told_and_given_only_to_whoever_may_read_it(): void
    {
        $plain = $this->holder([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $cleared = $this->holder([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $asked = $this->asksInTheArea('banking_kyc');

        // Only whoever may open the area is offered, and naming somebody else is refused with the reason.
        $people = '/api/v1/legal/tasks/people?kind=compliance_review&entity='.$this->entity->id;
        self::assertContains($plain->id, $this->numbers($people));
        self::assertNotContains($plain->id, $this->numbers($people.'&area=banking_kyc'));
        self::assertContains($cleared->id, $this->numbers($people.'&area=banking_kyc'));
        $this->callAs($this->holdsBoth, 'POST', $asked.'/review-task', ['assigned_to' => $plain->id, 'detail' => self::WORDS])
            ->assertUnprocessable()->assertJsonPath('problems', [WorkIsAbout::NOT_THIS_AREA]);
        $task = (int) $this->callAs($this->holdsBoth, 'POST', $asked.'/review-task', ['assigned_to' => $cleared->id, 'detail' => self::WORDS, 'target_on' => '2026-12-20'])
            ->assertCreated()->json('data.task_id');

        // Every area a review is asked for in has its list, those of the technology among them.
        foreach (array_keys(ComplianceModuleRegistry::every()) as $area) {
            self::assertContains($this->holdsBoth->id, $this->numbers($people.'&area='.$area), $area);
        }

        // Nor does handing it on go round that, and the list says the same.
        self::assertNotContains($plain->id, $this->numbers($people.'&task='.$task));
        $this->handedOn($task, $plain)->assertUnprocessable()->assertJsonPath('problems', [WorkIsAbout::NOT_THIS_AREA]);

        $this->assertWordless($task, $plain);
        $this->assertTold($task, $cleared);

        // An area that asks for no more than the centre is read by everybody who reads the centre.
        $open = (int) $this->callAs($this->holdsBoth, 'POST', $this->asksInTheArea('insurance').'/review-task', ['assigned_to' => $plain->id, 'detail' => self::WORDS, 'target_on' => '2026-12-20'])
            ->assertCreated()->json('data.task_id');
        $this->assertTold($open, $plain);
    }

    #[Test]
    public function what_a_check_found_is_told_and_given_only_to_whoever_may_open_the_finding(): void
    {
        $rights = [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_OBLIGATIONS];
        // One lacks the other company the finding names, and one the permission of the check.
        $strangers = [$this->holdsTheFirst, $this->holder($rights, both: true)];
        $at = '/api/v1/legal/entities/'.$this->entity->id.'/books-audit/findings/'.$this->foundBetweenTheTwo()->id;

        foreach ($strangers as $stranger) {
            $this->callAs($stranger, 'GET', $at)->assertNotFound();
            $this->callAs($this->holdsBoth, 'POST', $at.'/remediation-requests', ['note' => self::WORDS, 'assign_to' => $stranger->id])
                ->assertUnprocessable()->assertJsonPath('problems', [WorkIsAbout::NOT_THIS_FINDING]);
        }

        $this->callAs($this->holdsBoth, 'POST', $at.'/remediation-requests', ['note' => self::WORDS, 'assign_to' => $this->holdsBoth->id, 'target_on' => '2026-12-20'])->assertCreated();
        $task = (int) Task::query()->withoutGlobalScopes()->where('kind', Task::AUDIT_REMEDIATION)->sole()->id;
        $people = '/api/v1/legal/tasks/people?kind=audit_remediation&entity='.$this->entity->id.'&company='.$this->first->id.'&task='.$task;

        foreach ($strangers as $stranger) {
            self::assertNotContains($stranger->id, $this->numbers($people));
            $this->handedOn($task, $stranger)->assertUnprocessable()->assertJsonPath('problems', [WorkIsAbout::NOT_THIS_FINDING]);
            $this->assertWordless($task, $stranger);
        }

        self::assertContains($this->holdsBoth->id, $this->numbers($people));
        $this->assertTold($task, $this->holdsBoth);
        $this->handedOn($task, $this->holdsBoth)->assertOk();
    }

    /** A letter came under both companies through its paper, and is lost to whoever holds one of them. */
    #[Test]
    public function work_about_a_letter_is_there_and_given_only_for_whoever_reaches_the_letter(): void
    {
        $letter = $this->filedLetter('Heron', $this->holdsBoth, ['company_id' => null, 'legal_document_id' => $this->filedPaper('Heron', $this->holdsBoth)->id]);
        $at = '/api/v1/legal/entities/'.$this->entity->id.'/correspondence/'.$letter->id;
        // Whoever was given the entity by name reaches everything of it, whatever companies they hold.
        $byName = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::REPORTS_VIEW_COMBINED]);
        $this->let($byName, $this->entity);
        $this->callAs($this->holdsTheFirst, 'GET', $at)->assertForbidden();
        $this->callAs($byName, 'GET', $at)->assertOk();

        $people = '/api/v1/legal/tasks/people?kind=correspondence_action&entity='.$this->entity->id.'&letter='.$letter->id;
        self::assertNotContains($this->holdsTheFirst->id, $this->numbers($people));
        self::assertContains($byName->id, $this->numbers($people));
        $this->callAs($this->holdsTheFirst, 'GET', $people)->assertNotFound();

        $this->callAs($this->holdsBoth, 'POST', $at.'/tasks', ['title' => self::WORDS, 'assign_to' => $this->holdsTheFirst->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['the_person_does_not_reach_this_company']);
        $this->callAs($this->holdsBoth, 'POST', $at.'/tasks', ['title' => self::WORDS, 'detail' => self::WORDS, 'assign_to' => $byName->id, 'target_on' => '2026-12-20'])->assertCreated();
        $task = (int) Task::query()->withoutGlobalScopes()->where('kind', Task::CORRESPONDENCE_ACTION)->sole()->id;

        $this->handedOn($task, $this->holdsTheFirst)->assertUnprocessable()->assertJsonPath('problems', ['the_person_does_not_reach_this_company']);
        self::assertSame([[], [], false, []], $this->printedFor($this->holdsTheFirst, $task));
        $this->assertTold($task, $byName);
        $this->assertTold($task, $this->holdsBoth);
    }

    #[Test]
    public function what_an_adviser_was_asked_is_told_to_whoever_may_engage_one(): void
    {
        $task = Task::query()->withoutGlobalScopes()->forceCreate([
            'kind' => Task::ADVISER_REVIEW, 'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->entity->id,
            'title' => 'Give your verdict on '.self::WORDS, 'detail' => self::WORDS, 'state' => Task::OPEN, 'target_on' => '2026-12-20',
        ]);

        $this->assertWordless((int) $task->id, $this->holder([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        $this->assertTold((int) $task->id, $this->holder([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS]));
    }

    /** The row stands, with its kind and its day, and says that its words are withheld. */
    private function assertWordless(int $task, User $reader): void
    {
        [$board, $list, $found, $calendar] = $this->printedFor($reader, $task);

        self::assertSame([null, true, null, '2026-12-20'], [$board['title'], $board['is_title_withheld'], $board['detail'], $board['target_on']]);
        self::assertSame([null, null, true], [$list['title'], $list['detail'], $list['masked']]);
        self::assertSame([null, true], [$calendar['title'], $calendar['is_title_withheld']]);
        self::assertFalse($found, 'the search finds it by its words');
    }

    private function assertTold(int $task, User $reader): void
    {
        [$board, $list, $found, $calendar] = $this->printedFor($reader, $task);

        self::assertFalse($board['is_title_withheld']);
        self::assertStringContainsString(self::WORDS, $board['title']['en'].$board['detail']);
        self::assertStringContainsString(self::WORDS, $list['title'].$list['detail']);
        self::assertSame(false, $calendar['is_title_withheld']);
        self::assertTrue($found, 'the search does not find it');
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool, 3: array<string, mixed>} */
    private function printedFor(User $reader, int $task): array
    {
        $all = '?companies=all&entities=all';
        $row = static fn (mixed $rows): array => (array) collect($rows)->firstWhere('id', $task);
        $board = $this->callAs($reader, 'GET', '/api/v1/legal/inbox/everybody'.$all)->assertOk()->json('data');
        $calendar = $this->callAs($reader, 'GET', '/api/v1/legal/calendar'.$all.'&from=2026-12-01&to=2026-12-31&kinds[]=task')->assertOk()->json('data.entries');
        $found = $this->callAs($reader, 'GET', '/api/v1/search'.$all.'&q='.rawurlencode('Kestrel'))->assertOk()->json();

        return [
            $row($board['items'] ?? $board),
            $row($this->callAs($reader, 'GET', '/api/v1/legal/tasks'.$all)->assertOk()->json('data')),
            str_contains((string) json_encode($found), self::WORDS),
            $row($calendar),
        ];
    }

    /** @return list<int> */
    private function numbers(string $url): array
    {
        return array_column($this->callAs($this->holdsBoth, 'GET', $url)->assertOk()->json('data'), 'id');
    }

    private function handedOn(int $task, User $to): TestResponse
    {
        return $this->callAs($this->holdsBoth, 'POST', '/api/v1/legal/tasks/'.$task.'/assignment', ['assigned_to' => $to->id]);
    }

    /** @param  list<string>  $permissions */
    private function holder(array $permissions, bool $both = false): User
    {
        return $this->userWith([...$permissions, Permissions::REPORTS_VIEW_COMBINED], [(int) $this->first->id, ...($both ? [(int) $this->second->id] : [])]);
    }

    /** What was asked of this entity in one area, by its address. */
    private function asksInTheArea(string $area): string
    {
        $url = '/api/v1/legal/entities/'.$this->entity->id.'/compliance-requirements';

        return $url.'/'.$this->callAs($this->holdsBoth, 'POST', $url, [
            'module_key' => $area, 'source_class' => 'internal_policy', 'title' => 'Check '.self::WORDS, 'approved_by_name' => 'A Director', 'approved_on' => '2026-01-01',
        ])->assertCreated()->json('data.id');
    }

    private function foundBetweenTheTwo(): BooksAuditFinding
    {
        $method = DB::table('books_audit_methods')->insertGetId([
            'check_key' => 'entries_balance', 'digest' => hash('sha256', 'fixture'), 'title' => 'Fixture check', 'title_ar' => 'فحص', 'method' => 'Fixture', 'method_ar' => 'تجربة',
            'remediation' => 'Fixture', 'remediation_ar' => 'تجربة', 'severity' => 'notable', 'confidence' => 'warning',
        ]);

        return BooksAuditFinding::query()->withoutGlobalScopes()->findOrFail(DB::table('books_audit_findings')->insertGetId([
            'company_id' => $this->first->id, 'other_company_id' => $this->second->id, 'books_audit_method_id' => $method, 'check_key' => 'entries_balance',
            'fingerprint' => str_repeat('a', 64), 'kind' => 'fixture', 'reference' => 'MISC/2026/1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31', 'evidence' => '{}',
            'first_seen_at' => now(), 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }
}
