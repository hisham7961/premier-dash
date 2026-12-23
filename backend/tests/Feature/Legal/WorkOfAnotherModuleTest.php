<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Models\Company;
use App\Models\Product;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkOnAProduct;
use Tests\TestCase;

/** Work that is not about the law, on the one board, given out by a module the board has never heard of. */
final class WorkOfAnotherModuleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private Product $product;

    private User $owner;

    /** Sees the stock of the company and has no business in the legal centre. */
    private User $keeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        WorkOnAProduct::register();
        $this->product = $this->product(['company_id' => $this->company->id, 'odoo_id' => 801]);
        $this->owner = $this->userWith([], [], isOwner: true);
        $this->keeper = $this->userWith([Permissions::INVENTORY_VIEW], [$this->company->id]);
    }

    #[Test]
    public function its_holder_needs_what_the_kind_says_and_nothing_of_the_legal_centre(): void
    {
        $board = app(TaskBoard::class);
        $elsewhere = $this->userWith([Permissions::INVENTORY_VIEW], [$this->other->id]);
        $lawyer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->company->id]);
        $left = $this->userWith([Permissions::INVENTORY_VIEW], [$this->company->id]);
        $left->forceFill(['is_active' => false])->save();

        foreach ([[$elsewhere, WorkHolder::NOT_THIS_COMPANY], [$lawyer, WorkIsAbout::NOT_THIS_AREA], [$left, WorkHolder::NO_ACCOUNT]] as [$person, $why]) {
            self::assertSame([null, [$why]], $board->openFor($this->product, WorkOnAProduct::REVIEW, [], $this->owner, $person));
        }

        [$task, $problems] = $board->openFor($this->product, WorkOnAProduct::REVIEW, [], $this->owner, $this->keeper);

        self::assertSame([], $problems);
        self::assertSame(
            [Task::SCOPE_COMPANY, (int) $this->company->id, null, (int) $this->keeper->id],
            [$task->scope_kind, (int) $task->company_id, $task->legal_entity_id, (int) $task->assigned_to],
        );
        self::assertSame([(int) $this->keeper->id, (int) $this->owner->id], WorkHolder::people(null, (int) $this->company->id, WorkOnAProduct::REVIEW)->pluck('id')->sort()->reverse()->values()->all());
        // Handed on, the same is asked.
        self::assertSame([WorkIsAbout::NOT_THIS_AREA], $board->assign($task, $lawyer, $this->owner)[1]);
    }

    /** The legal centre asks what it asked: seeing the stock is not enough for a duty. */
    #[Test]
    public function legal_work_still_takes_the_right_to_the_legal_centre(): void
    {
        [$task, $problems] = app(TaskBoard::class)->openFor($this->company, Task::GENERAL, ['title' => 'Ask the bank'], $this->owner, $this->keeper);

        self::assertSame([null, [WorkHolder::NO_LEGAL_ACCESS]], [$task, $problems]);
    }

    #[Test]
    public function it_goes_by_the_name_of_what_it_is_about_unless_somebody_typed_another(): void
    {
        $board = app(TaskBoard::class);
        [$review] = $board->openFor($this->product, WorkOnAProduct::REVIEW, [], $this->owner, $this->keeper);
        [$step] = $board->openFor($this->product, WorkOnAProduct::STEP, ['title' => 'Count it'], $this->owner, $this->keeper);
        $this->contextFor($this->owner);

        self::assertSame(['en' => 'Shelf of Olive Oil', 'ar' => 'رف Olive Oil'], $review->fresh()->called());
        self::assertSame(['en' => 'Count it', 'ar' => 'Count it'], $step->fresh()->called());
        self::assertSame(['code' => WorkOnAProduct::REVIEW, 'en' => 'Look at the shelf', 'ar' => 'مراجعة الرف'], TaskSubjects::called(WorkOnAProduct::REVIEW));
        self::assertSame('Prepare a filing', TaskSubjects::called(Task::OBLIGATION_FILING)['en']);
    }

    #[Test]
    public function a_kind_stands_once_on_a_record_or_several_times_as_it_was_registered(): void
    {
        $board = app(TaskBoard::class);
        $open = fn (string $kind): array => $board->openFor($this->product, $kind, ['title' => 'Again'], $this->owner, $this->keeper);

        self::assertSame((int) $open(WorkOnAProduct::REVIEW)[0]->id, (int) $open(WorkOnAProduct::REVIEW)[0]->id);
        self::assertNotSame((int) $open(WorkOnAProduct::STEP)[0]->id, (int) $open(WorkOnAProduct::STEP)[0]->id);
        self::assertSame([null, ['this_kind_names_somebody:'.WorkOnAProduct::STEP]], $board->openFor($this->product, WorkOnAProduct::STEP, ['title' => 'By nobody'], $this->owner));
        self::assertSame(['this_kind_closes_on_evidence:'.WorkOnAProduct::STEP], $board->move($open(WorkOnAProduct::STEP)[0], Task::DONE, $this->keeper)[1]);
        self::assertSame([], $board->move($open(WorkOnAProduct::STEP)[0], Task::DONE, $this->keeper, null, ['note' => 'Counted: twelve.'])[1]);
    }

    #[Test]
    public function a_kind_is_only_for_the_record_it_was_registered_for_and_a_record_without_an_owner_has_no_work(): void
    {
        $board = app(TaskBoard::class);
        $shared = $this->product(['company_id' => null, 'odoo_id' => 802]);

        self::assertSame(['this_kind_is_about_something_else:'.WorkOnAProduct::REVIEW], $board->openFor($this->company, WorkOnAProduct::REVIEW, ['title' => 'x'], $this->owner)[1]);
        self::assertSame(['this_kind_is_about_something_else:'.Task::GENERAL], $board->openFor($this->product, Task::GENERAL, ['title' => 'x'], $this->owner)[1]);
        self::assertSame(['unknown_kind:shelf.unheard_of'], $board->openFor($this->product, 'shelf.unheard_of', ['title' => 'x'], $this->owner)[1]);
        self::assertSame(['the_subject_names_nobody_it_belongs_to'], $board->openFor($shared, WorkOnAProduct::REVIEW, [], $this->owner)[1]);
        self::assertSame(['no_scope_rule_for_subject:'.User::class], $board->openFor($this->keeper, Task::GENERAL, ['title' => 'x'], $this->owner)[1]);

        $this->expectException(InvalidArgumentException::class);
        new TaskKind('general', 'x', 'x', Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW);
    }

    /** The board is one. What stands there about somebody else's module is told to nobody by the way. */
    #[Test]
    public function whoever_keeps_the_list_of_legal_work_neither_reads_nor_changes_it_without_what_it_takes(): void
    {
        [$task] = app(TaskBoard::class)->openFor($this->product, WorkOnAProduct::REVIEW, ['detail' => 'Behind the door.'], $this->owner, $this->keeper);
        $lawyer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->company->id]);
        $both = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW], [$this->company->id]);

        $listed = $this->actingAs($lawyer)->getJson('/api/v1/legal/tasks')->assertOk();
        self::assertSame([null, true], [$listed->json('data.0.title'), $listed->json('data.0.masked')]);
        self::assertStringNotContainsString('Behind the door', (string) $listed->getContent());
        $this->patchJson('/api/v1/legal/tasks/'.$task->id, ['state' => Task::CANCELLED])->assertForbidden();
        $this->postJson('/api/v1/legal/tasks/'.$task->id.'/assignment', ['assigned_to' => $both->id])->assertForbidden();
        self::assertSame(Task::OPEN, Task::query()->withoutGlobalScopes()->findOrFail($task->id)->state);

        self::assertSame('Shelf of Olive Oil', $this->actingAs($both)->getJson('/api/v1/legal/tasks')->assertOk()->json('data.0.title'));
        $this->patchJson('/api/v1/legal/tasks/'.$task->id, ['state' => Task::IN_PROGRESS])->assertOk();
        self::assertTrue(WorkHolder::mayHandOn($both, WorkOnAProduct::REVIEW));
        self::assertFalse(WorkHolder::mayHandOn($lawyer, WorkOnAProduct::REVIEW));
        // Another company's keeper of the list does not see that it is there.
        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW], [$this->other->id]))->getJson('/api/v1/legal/tasks')->assertOk()->assertJsonPath('meta.total', 0);
    }

    /** @param  array<string, mixed>  $with */
    private function product(array $with): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'name' => 'Olive Oil', 'product_type' => 'consu', 'is_storable' => true,
            'uom_name' => 'Units', 'list_price' => '5.000', 'standard_price' => '3.000', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(), ...$with,
        ]);
    }
}
