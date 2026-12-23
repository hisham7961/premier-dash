<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\LegalEntityCompany;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Work a product's papers ask for: a registration to renew, a label to put right. And work on a recall.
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
        self::assertSame([['Renew the registration', '2027-12-01', $this->page()]], array_map(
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

    /** Work stays on the list of whoever has it when they turn to another company, and still leads to a page that opens. */
    #[Test]
    public function it_names_the_product_and_the_company_that_keeps_the_file_whichever_company_its_holder_looks_at(): void
    {
        $this->entityFor($this->otherCompany, 'Synthetic Second Trading', $this->there);
        $both = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id, (int) $this->otherCompany->id]);
        $this->ask($this->clerk, 'POST', "product-files/{$this->file}/tasks", $this->renewal(['responsible_user_id' => $both->id]))->assertCreated();

        foreach ([$this->company, $this->otherCompany] as $looksAt) {
            $waits = $this->ask($both, 'GET', 'inbox?companies='.$looksAt->id)->assertOk()->json('data');
            self::assertSame([[$this->product->name.' (Kuwait)', $this->page()]], array_map(static fn (array $item): array => [$item['about']['en'], $item['link']], $waits));
        }

        $file = fn (Company $company): string => "product-files/{$this->file}?companies={$company->id}";
        $this->ask($both, 'GET', $file($this->company))->assertOk();
        $this->ask($both, 'GET', $file($this->otherCompany))->assertNotFound();
    }

    /** A recall opens for whoever holds the company that keeps it, and what is to be done about it goes with it. */
    #[Test]
    public function work_on_a_recall_is_not_read_by_another_company_of_the_same_entity_nor_given_to_it(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'odoo_connection_id' => $this->otherCompany->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        $theirs = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->otherCompany->id]);

        $recall = (int) $this->ask($this->clerk, 'POST', 'product-recalls', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $this->product->id,
            'kind' => 'recall', 'title' => 'A torn seal', 'reason' => 'Two buyers saw it.', 'jurisdiction_ids' => [$this->here->id],
        ])->assertCreated()->json('data.id');
        $task = (int) $this->ask($this->clerk, 'POST', "product-recalls/{$recall}/tasks", ['title' => 'Quarantine what is left', 'responsible_user_id' => $this->holder->id])
            ->assertCreated()->json('data.tasks.0.id');

        $listed = fn (User $reader): array => array_column($this->ask($reader, 'GET', 'inbox/everybody')->assertOk()->json('data'), 'id');
        self::assertSame([[$task], []], [$listed($this->clerk), $listed($theirs)]);

        $this->ask($this->clerk, 'POST', "tasks/{$task}/assignment", ['assigned_to' => $theirs->id])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'the_person_does_not_reach_this_company');
    }

    /** The address says whose file it is, because it opens on no other company. */
    private function page(): string
    {
        return "/legal/products/files/{$this->file}?company={$this->company->id}&entity={$this->entity->id}";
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
