<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The permissions on books kept by hand came in while people were already working in them. Whoever read
 * them goes on reading and whoever wrote goes on writing, and nobody gets what they did not have.
 */
final class BooksRightsCarriedOverTest extends TestCase
{
    use RefreshDatabase;

    private const READS = [
        Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_VIEW_PROFIT,
        Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
    ];

    #[Test]
    public function whoever_read_or_wrote_the_books_goes_on_and_nobody_else_begins(): void
    {
        $this->seedPermissions();
        $migration = $this->migration();
        $migration->down();

        $writes = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES];
        $people = [
            'reads and writes' => $this->userWith([...$writes, ...self::READS]),
            'reads' => $this->userWith([Permissions::LEGAL_VIEW, ...self::READS]),
            'writes and reads income only' => $this->userWith([...$writes, Permissions::FINANCE_VIEW]),
            'keeps the record and reads no money' => $this->userWith($writes),
            'reads all but the payroll' => $this->userWith([...$writes, ...array_diff(self::READS, [Permissions::FINANCE_VIEW_PAYROLL_EXPENSES])]),
        ];
        $role = Role::query()->create(['key' => 'example_books', 'name' => 'Example', 'name_ar' => 'مثال', 'is_system' => false, 'sort_order' => 950]);
        $role->permissions()->sync(Permission::query()->whereIn('key', [...$writes, ...self::READS])->pluck('id'));
        $people['by their role'] = $this->withRole($role);
        // The role gives it and something was taken from this one person by name.
        $people['by their role, less the bank'] = $this->withRole($role);
        $people['by their role, less the bank']->permissionOverrides()->attach(Permission::query()->where('key', Permissions::FINANCE_VIEW_BANK_BALANCES)->value('id'), ['granted' => false]);

        $migration->up();

        $all = [Permissions::BOOKS_PREPARE, Permissions::BOOKS_RECORD, Permissions::BOOKS_REVIEW, Permissions::BOOKS_VIEW_STATEMENTS];
        $this->assertSame([
            'reads and writes' => $all,
            'reads' => [Permissions::BOOKS_VIEW_STATEMENTS],
            'writes and reads income only' => [Permissions::BOOKS_PREPARE],
            'keeps the record and reads no money' => [],
            'reads all but the payroll' => [Permissions::BOOKS_PREPARE],
            'by their role' => $all,
            'by their role, less the bank' => [Permissions::BOOKS_PREPARE],
        ], array_map(static fn (User $person): array => array_values(array_filter(
            Permissions::givenByEntity(), static fn (string $one): bool => User::query()->findOrFail($person->id)->hasPermission($one),
        )), $people));
    }

    private function withRole(Role $role): User
    {
        $person = $this->userWith([]);
        $person->forceFill(['role_id' => $role->id])->save();

        return $person;
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2027_05_05_090000_writing_books_by_hand_has_permissions_of_its_own.php');
    }
}
