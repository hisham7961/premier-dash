<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Work a product's papers ask for: a registration to renew, a label to put right.
 *
 * What is guarded is who may give it, who may be given it, and that another company learns nothing of
 * it. Giving it changes no paper: the file goes on showing what is on record.
 */
final class ProductFileWorkTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private int $file;

    private User $holder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startWithOneProduct();
        $this->file = $this->registeredFile($this->here);
        $this->holder = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
    }

    #[Test]
    public function work_on_a_file_stands_on_the_file_and_on_the_list_of_whoever_has_it(): void
    {
        $before = $this->ask($this->clerk, 'GET', "product-files/{$this->file}")->assertOk()->json('data');
        $after = $this->ask($this->clerk, 'POST', "product-files/{$this->file}/tasks", $this->renewal(['target_on' => '2027-12-01']))->assertCreated()->json('data');

        self::assertSame([[], [['Renew the registration', 'open', '2027-12-01', $this->holder->name]]], [
            $before['tasks'],
            array_map(static fn (array $task): array => [$task['title'], $task['state'], $task['target_on'], $task['responsible']], $after['tasks']),
        ]);
        self::assertSame([$before['status'], $before['documents']], [$after['status'], $after['documents']], 'Asking for a renewal renews nothing.');

        $waits = $this->ask($this->holder, 'GET', 'inbox')->assertOk()->json('data');
        self::assertSame([['Renew the registration', '2027-12-01', "/legal/products/files/{$this->file}?entity={$this->entity->id}"]], array_map(
            static fn (array $item): array => [$item['title']['en'], $item['on'], $item['link']],
            $waits,
        ));
        // The list has other work in it, so it says which product and where.
        self::assertSame($this->product->name.' (Kuwait)', $waits[0]['about']['en']);

        $task = Task::query()->withoutGlobalScopes()->sole();
        self::assertSame([Task::PRODUCT_FILE_ACTION, Task::SCOPE_COMPANY, (int) $this->company->id, (int) $this->entity->id], [
            $task->kind, $task->scope_kind, (int) $task->company_id, (int) $task->legal_entity_id,
        ]);
    }

    #[Test]
    public function it_is_given_by_whoever_gives_out_work_to_somebody_who_can_open_the_file(): void
    {
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->otherCompany->id]);
        $sales = $this->userWith([Permissions::SALES_VIEW], [(int) $this->company->id]);
        $this->entityFor($this->otherCompany, 'Synthetic Second Trading', $this->there);

        $this->ask($this->holder, 'POST', "product-files/{$this->file}/tasks", $this->renewal())->assertForbidden();
        $this->ask($elsewhere, 'POST', "product-files/{$this->file}/tasks", $this->renewal())->assertNotFound();

        foreach ([$elsewhere, $sales] as $who) {
            $this->ask($this->clerk, 'POST', "product-files/{$this->file}/tasks", $this->renewal(['responsible_user_id' => $who->id]))
                ->assertUnprocessable()->assertJsonPath('problems.0', 'this_person_cannot_open_the_file');
        }

        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function renewal(array $more = []): array
    {
        return ['title' => 'Renew the registration', 'responsible_user_id' => $this->holder->id, ...$more];
    }
}
