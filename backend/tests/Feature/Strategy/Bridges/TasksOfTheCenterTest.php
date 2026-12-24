<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Bridges;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use App\Models\Task;
use App\Models\User;
use App\Providers\Strategy\BridgesProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/** Work of the center on the one task board. The record stands for any record of the center with a company. */
final class TasksOfTheCenterTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const ACTION = 'strategy.fixture_action';

    private const REVIEW = 'strategy.fixture_review';

    private const SEES = Permissions::FINANCE_VIEW;

    private const GIVES = Permissions::FINANCE_PLAN_CASH;

    private Company $company;

    private Company $second;

    private LegalEntity $entity;

    private LegalEntity $sister;

    private RelatedParty $record;

    private User $giver;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(BridgesProvider::class);
        $this->app->afterResolving(KindsOfWork::class, static function (KindsOfWork $kinds): void {
            $kinds->register(new KindOfWork(RelatedParty::class, self::ACTION, 'An action', 'إجراء', self::SEES, self::GIVES, severalAtOnce: true));
            $kinds->register(new KindOfWork(RelatedParty::class, self::REVIEW, 'A review', 'مراجعة', self::SEES, self::GIVES, namesSomebody: true));
        });
        $this->seedPermissions();
        [, $this->company, $this->second] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company, ['name' => 'Example Trading']);
        $this->sister = $this->entityOf($this->second, ['name' => 'Example Sister']);
        $this->record = RelatedParty::query()->withoutLegalEntityScope()->forceCreate([
            'legal_entity_id' => $this->entity->id, 'name' => 'Example record', 'basis' => 'control', 'provenance' => 'observed',
            'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);
        $this->giver = $this->userWith([self::SEES, self::GIVES], [(int) $this->company->id]);
        $this->worker = $this->userWith([self::SEES], [(int) $this->company->id]);
    }

    #[Test]
    public function work_of_the_center_stands_on_the_one_board_and_is_written_down(): void
    {
        [$id, $problems] = $this->open(for: $this->worker);
        $task = Task::query()->findOrFail($id);

        $this->assertSame([], $problems);
        $this->assertSame([self::ACTION, (int) $this->entity->id, (int) $this->worker->id, (int) $this->giver->id], [
            $task->kind, (int) $task->legal_entity_id, (int) $task->assigned_to, (int) $task->assigned_by,
        ]);
        $this->assertSame(1, DB::table('audit_logs')->where('subject_id', $id)->where('user_id', $this->giver->id)->where('action', 'like', '%task%')->count());
        $this->assertSame([[$id, self::ACTION, Task::OPEN, $this->worker->name, '2030-03-01', true]], array_map(
            static fn (array $one): array => [$one['id'], $one['kind'], $one['state'], $one['assigned_to'], $one['target_on'], $one['is_mine']],
            $this->as($this->worker, fn (): array => app(StrategyTasks::class)->about($this->record, $this->worker)),
        ));
    }

    #[Test]
    public function what_cannot_be_opened_says_why_and_leaves_no_task(): void
    {
        foreach ([
            'unknown_kind' => fn (): array => $this->open('strategy.of_nobody'),
            'this_work_is_not_yours_to_give' => fn (): array => $this->open(by: $this->worker),
            'this_kind_names_somebody' => fn (): array => $this->open(self::REVIEW),
            'target_on_is_no_day' => fn (): array => $this->open(day: '2030-02-30'),
            'somebody_has_to_give_it' => fn (): array => app(StrategyTasks::class)->open($this->record, self::ACTION, new TaskAsk('Do it'), null, $this->worker),
            // Whoever does not reach the company cannot hold its work, whatever else they may see.
            'the_person_does_not_reach_this_entity' => fn (): array => $this->open(for: $this->userWith([self::SEES], [(int) $this->second->id])),
            'the_person_may_not_read_this_area' => fn (): array => $this->open(for: $this->userWith([], [(int) $this->company->id])),
        ] as $why => $opened) {
            [$id, $problems] = $opened();
            $this->assertNull($id, $why);
            $this->assertStringStartsWith($why, $problems[0] ?? '');
            $code = explode(':', $problems[0])[0];
            $this->assertNotSame('strategy_bridges.problems.'.$code, __('strategy_bridges.problems.'.$code, [], 'ar'));
        }

        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function work_without_words_of_its_own_is_called_after_its_record(): void
    {
        [$id] = $this->open(title: ' ');

        $this->assertSame('Example record', Task::query()->withoutGlobalScopes()->findOrFail($id)->title);
    }

    #[Test]
    public function work_the_center_opened_by_itself_waits_for_whoever_may_give_it(): void
    {
        [$id] = app(StrategyTasks::class)->open($this->record, self::ACTION, new TaskAsk('Look at this'), null);

        $this->assertNotNull($id);
        $this->assertSame([['bridges.task_nobody_holds', $id]], $this->waitingFor($this->giver));
        $this->assertSame([], $this->waitingFor($this->worker));
    }

    #[Test]
    public function a_task_waits_with_whoever_holds_it_until_it_is_done_and_nowhere_else(): void
    {
        [$id] = $this->open(for: $this->worker);

        $this->assertSame([['bridges.task', $id]], $this->waitingFor($this->worker));
        $this->assertSame([], $this->waitingFor($this->giver));
        $this->assertSame([], $this->waitingFor($this->userWith([self::SEES, self::GIVES], [(int) $this->second->id]), $this->sister));
        $this->assertStringContainsString('Do it', $this->waits($this->worker)[0]->title->in('ar'));

        $this->assertSame(RecordPage::about($this->record) ?? '/strategy', $this->waits($this->worker)[0]->link);

        // Without the right to see its kind there is no work to see, not even one's own.
        $this->worker->permissionOverrides()->updateExistingPivot(DB::table('permissions')->where('key', self::SEES)->value('id'), ['granted' => false]);
        $this->assertSame([], $this->waitingFor($this->worker->fresh()));

        app(TaskBoard::class)->move(Task::query()->withoutGlobalScopes()->findOrFail($id), Task::DONE, $this->giver, null, ['note' => 'Done.']);
        $this->worker->permissionOverrides()->updateExistingPivot(DB::table('permissions')->where('key', self::SEES)->value('id'), ['granted' => true]);
        $this->assertSame([], $this->waitingFor($this->worker->fresh()));
    }

    /** @return array{0: ?int, 1: list<string>} */
    private function open(string $kind = self::ACTION, ?User $by = null, ?User $for = null, string $title = 'Do it', string $day = '2030-03-01'): array
    {
        $by ??= $this->giver;

        return $this->as($by, fn (): array => app(StrategyTasks::class)->open($this->record, $kind, new TaskAsk($title, 'In a few words.', $day), $by, $for));
    }

    /** @return list<Waiting> */
    private function waits(User $reader, ?LegalEntity $of = null): array
    {
        return $this->as($reader, static function () use ($reader, $of): array {
            $said = [];

            foreach (app()->tagged(SaysWhatWaits::class) as $one) {
                array_push($said, ...$one->waiting($of ?? LegalEntity::query()->firstOrFail(), $reader));
            }

            return array_values(array_filter($said, static fn (Waiting $one): bool => str_starts_with($one->kind, 'bridges.')));
        });
    }

    /** @return list<array{0: string, 1: int}> */
    private function waitingFor(User $reader, ?LegalEntity $of = null): array
    {
        return array_map(static fn (Waiting $one): array => [$one->kind, $one->recordId], $this->waits($reader, $of));
    }

    private function as(User $reader, \Closure $work): mixed
    {
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolveAll($reader);

        return $work();
    }
}
