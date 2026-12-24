<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** An upgrade brings what is new and leaves every permission somebody gave or took as it is. */
final class UpgradeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        Queue::fake();
        // Telling the workers to start again would reach any that run on this machine.
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
    }

    #[Test]
    public function a_second_run_changes_nothing(): void
    {
        $this->artisan('premier:upgrade')->assertSuccessful();
        $before = $this->granted();

        $this->artisan('premier:upgrade')->assertSuccessful();

        self::assertSame($before, $this->granted());
        self::assertFalse(AuditLog::query()->where('action', 'platform_installation.upgraded')->exists());
    }

    #[Test]
    public function a_new_permission_is_brought_in_and_given_to_nobody(): void
    {
        $manager = Role::query()->where('key', Roles::MANAGER)->sole();
        $manager->permissions()->sync(Permission::query()->where('key', Permissions::DASHBOARD_VIEW)->pluck('id')->all());
        Permission::query()->where('key', Permissions::REPORTS_VIEW)->delete();

        $this->artisan('premier:upgrade --dry-run')->expectsOutputToContain(Permissions::REPORTS_VIEW)->assertSuccessful();
        self::assertFalse(Permission::query()->where('key', Permissions::REPORTS_VIEW)->exists());

        $this->artisan('premier:upgrade')->assertSuccessful();

        self::assertTrue(Permission::query()->where('key', Permissions::REPORTS_VIEW)->exists());
        self::assertSame([Permissions::DASHBOARD_VIEW], $manager->permissions()->pluck('key')->all());
        self::assertSame([Permissions::REPORTS_VIEW], AuditLog::query()->where('action', 'platform_installation.upgraded')->sole()->context['permissions']);
    }

    /** The rights on books kept by hand go to who did that work, and the owner is told so before it happens. */
    #[Test]
    public function what_a_role_gets_by_itself_is_said_apart_from_what_waits_for_the_owner(): void
    {
        $this->seedPermissions();
        Permission::query()->whereIn('key', [Permissions::BOOKS_PREPARE, Permissions::BOOKS_REVIEW, Permissions::REPORTS_VIEW])->delete();

        $this->artisan('premier:upgrade --dry-run')
            ->expectsOutputToContain('The role accountant gets here as well: books.prepare, books.review.')
            ->expectsOutputToContain('A new installation gives the role accountant: reports.view. Here nobody gets them until the owner gives them.')
            ->assertSuccessful();
    }

    #[Test]
    public function a_key_that_opens_nothing_here_stops_it_before_anything_is_changed(): void
    {
        $another = new Encrypter(random_bytes(32), (string) config('app.cipher'));
        DB::table('users')->insert([
            'name' => 'Somebody', 'email' => 'somebody@example.com', 'password' => 'x',
            'two_factor_secret' => $another->encryptString('invented'),
        ]);
        Permission::query()->where('key', Permissions::REPORTS_VIEW)->delete();

        $this->artisan('premier:upgrade')->expectsOutputToContain('APP_KEY does not open')->assertExitCode(2);

        self::assertFalse(Permission::query()->where('key', Permissions::REPORTS_VIEW)->exists());
    }

    /** @return list<string> */
    private function granted(): array
    {
        return DB::table('permission_role')->orderBy('role_id')->orderBy('permission_id')->get()
            ->map(static fn (object $row): string => $row->role_id.':'.$row->permission_id)->all();
    }
}
